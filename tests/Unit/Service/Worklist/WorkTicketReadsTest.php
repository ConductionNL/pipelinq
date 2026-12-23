<?php

/**
 * Unit tests for the Pipelinq WorkTicketReads.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\TicketService;
use OCA\Pipelinq\Service\Worklist\WorkTicketReads;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Several ticket subtypes from one read, answered as one read per subtype would.
 */
class WorkTicketReadsTest extends TestCase {

	/**
	 * The findAll() queries the object service received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * The subtypes findByType() was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $perType = [];

	/**
	 * The extra filters each findByType() call received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $perTypeFilters = [];

	/**
	 * Reads over a ticket service whose object service answers with $answer.
	 *
	 * @param callable(array<string, mixed>): array<int, mixed> $answer     The findAll answer per query.
	 * @param bool                                               $configured Whether the ticket schema is set up.
	 *
	 * @return WorkTicketReads The reads.
	 */
	private function reads(callable $answer, bool $configured=true): WorkTicketReads {
		$this->queries = [];
		$this->perType        = [];
		$this->perTypeFilters = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($answer): array {
				$this->queries[] = $config;
				return $answer($config);
			}
		);

		$tickets = $this->createMock(originalClassName: TicketService::class);
		$tickets->method('isConfigured')->willReturn($configured);
		$tickets->method('getRegisterId')->willReturn('reg-1');
		$tickets->method('getSchemaId')->willReturn('sch-ticket');
		$tickets->method('getObjectService')->willReturn($objects);
		$tickets->method('findByType')->willReturnCallback(
			function (string $ticketType, array $extraFilters=[], int $limit=10000): array {
				$this->perType[]        = $ticketType;
				$this->perTypeFilters[] = $extraFilters;
				return [['id' => $ticketType . '-1', 'ticketType' => $ticketType, 'limit' => $limit]];
			}
		);

		return new WorkTicketReads(tickets: $tickets, logger: new NullLogger());
	}//end reads()

	/**
	 * The ids per subtype of a grouped answer.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $grouped The answer.
	 *
	 * @return array<string, array<int, string>> The ids.
	 */
	private static function ids(array $grouped): array {
		return array_map(static fn (array $rows): array => array_column($rows, 'id'), $grouped);
	}//end ids()

	/**
	 * Every subtype comes from ONE query on the list of subtypes, capped at the
	 * limit times their number; the answer is per subtype in the order asked,
	 * each in the store's order and at most the limit.
	 *
	 * @return void
	 */
	public function testEverySubtypeComesFromOneQuery(): void {
		$reads = $this->reads(
			static fn (array $config): array => [
				['id' => 'c1', 'ticketType' => TicketService::TYPE_COMPLAINT],
				['id' => 'r1', 'ticketType' => TicketService::TYPE_REQUEST],
				['id' => 'r2', 'ticketType' => TicketService::TYPE_REQUEST],
				['id' => 'r3', 'ticketType' => TicketService::TYPE_REQUEST],
				['id' => 'x1', 'ticketType' => 'other'],
			]
		);

		$grouped = $reads->byTypes(
			ticketTypes: [TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT, TicketService::TYPE_MELDING],
			extraFilters: ['assignee' => 'agent-1'],
			limit: 2,
		);

		self::assertCount(expectedCount: 1, haystack: $this->queries);
		self::assertSame(expected: 6, actual: $this->queries[0]['limit']);
		self::assertSame(
			expected: [
				'register'   => 'reg-1',
				'schema'     => 'sch-ticket',
				'ticketType' => [TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT, TicketService::TYPE_MELDING],
				'assignee'   => 'agent-1',
			],
			actual: $this->queries[0]['filters']
		);
		self::assertSame(
			expected: [TicketService::TYPE_REQUEST => ['r1', 'r2'], TicketService::TYPE_COMPLAINT => ['c1'], TicketService::TYPE_MELDING => []],
			actual: self::ids(grouped: $grouped)
		);
		self::assertSame(expected: [], actual: $this->perType);
	}//end testEverySubtypeComesFromOneQuery()

	/**
	 * A row that is an entity is grouped by the ticketType it serializes.
	 *
	 * @return void
	 */
	public function testAnEntityRowIsGroupedByItsTicketType(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'r9', 'ticketType' => TicketService::TYPE_REQUEST];
			}
		};
		$reads = $this->reads(static fn (array $config): array => [$entity]);

		$grouped = $reads->byTypes(ticketTypes: [TicketService::TYPE_REQUEST], extraFilters: [], limit: 5);

		self::assertSame(expected: [$entity], actual: $grouped[TicketService::TYPE_REQUEST]);
	}//end testAnEntityRowIsGroupedByItsTicketType()

	/**
	 * A read that fills its whole cap may have left a subtype out, so each
	 * subtype is then read on its own, with the per-subtype limit.
	 *
	 * @return void
	 */
	public function testAFullReadFallsBackToOneReadPerSubtype(): void {
		$reads = $this->reads(
			static fn (array $config): array => [
				['id' => 'r1', 'ticketType' => TicketService::TYPE_REQUEST],
				['id' => 'r2', 'ticketType' => TicketService::TYPE_REQUEST],
			]
		);

		$grouped = $reads->byTypes(ticketTypes: [TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT], extraFilters: ['assignee' => 'anna'], limit: 1);

		self::assertSame(expected: [TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT], actual: $this->perType);
		self::assertSame(expected: [['assignee' => 'anna'], ['assignee' => 'anna']], actual: $this->perTypeFilters);
		self::assertSame(
			expected: [TicketService::TYPE_REQUEST => ['request-1'], TicketService::TYPE_COMPLAINT => ['complaint-1']],
			actual: self::ids(grouped: $grouped)
		);
		self::assertSame(expected: 1, actual: $grouped[TicketService::TYPE_COMPLAINT][0]['limit']);
	}//end testAFullReadFallsBackToOneReadPerSubtype()

	/**
	 * Without a configured ticket schema nothing is read and every subtype is empty.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaReadsNothing(): void {
		$reads = $this->reads(static fn (array $config): array => [['id' => 'r1', 'ticketType' => TicketService::TYPE_REQUEST]], configured: false);

		$grouped = $reads->byTypes(ticketTypes: [TicketService::TYPE_REQUEST], extraFilters: [], limit: 5);

		self::assertSame(expected: [TicketService::TYPE_REQUEST => []], actual: $grouped);
		self::assertSame(expected: [], actual: $this->queries);
	}//end testAnUnconfiguredSchemaReadsNothing()

	/**
	 * An OpenRegister failure answers every subtype with no rows, as findByType() does.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswersNoRows(): void {
		$reads = $this->reads(
			static function (array $config): array {
				throw new RuntimeException('boom');
			}
		);

		$grouped = $reads->byTypes(ticketTypes: [TicketService::TYPE_REQUEST, TicketService::TYPE_COMPLAINT], extraFilters: [], limit: 5);

		self::assertSame(expected: [TicketService::TYPE_REQUEST => [], TicketService::TYPE_COMPLAINT => []], actual: $grouped);
	}//end testAFailedReadAnswersNoRows()


	/**
	 * A row that is neither an array nor an entity has no ticket type and joins no group.
	 *
	 * @return void
	 */
	public function testAnUnreadableRowJoinsNoGroup(): void {
		$reads = $this->reads(static fn (array $config): array => [42, ['id' => 'r1', 'ticketType' => TicketService::TYPE_REQUEST]]);

		$grouped = $reads->byTypes(ticketTypes: [TicketService::TYPE_REQUEST], extraFilters: [], limit: 5);

		self::assertSame(expected: [TicketService::TYPE_REQUEST => ['r1']], actual: self::ids(grouped: $grouped));
	}//end testAnUnreadableRowJoinsNoGroup()
}//end class
