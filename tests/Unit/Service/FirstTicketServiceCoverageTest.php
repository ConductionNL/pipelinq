<?php

/**
 * Tests for FirstTicketService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md
 */
declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\FirstTicketService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The first ticket's client name and its creation time from the record.
 *
 * @covers \OCA\Pipelinq\Service\FirstTicketService
 * @uses   \OCA\Pipelinq\Util\SerialisedToArray
 * @uses   \OCA\Pipelinq\Util\SerialisedPayload
 * @uses \OCA\Pipelinq\Util\PayloadToArray
 * @uses \OCA\Pipelinq\Util\CastingPayloadToArray
 * @uses \OCA\Pipelinq\Util\OptionalPayloadToArray
 * @uses \OCA\Pipelinq\Util\AnyPayloadToArray
 * @uses \OCA\Pipelinq\Util\EntityPayload
 * @uses \OCA\Pipelinq\Util\NullablePayloadToArray
 */
class FirstTicketServiceCoverageTest extends TestCase {

	/**
	 * The first ticket of a user holding one request ticket.
	 *
	 * @param array<string,mixed> $ticket The ticket.
	 *
	 * @return array<string,mixed>|null
	 */
	private function first(array $ticket): ?array {
		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('findByType')->willReturnCallback(
			static fn (string $type): array => ($type === TicketService::TYPE_REQUEST ? [$ticket] : [])
		);

		$client = $this->createMock(ObjectEntityInterface::class);
		$client->method('jsonSerialize')->willReturn(['name' => 'Bakkerij De Vries']);
		$client->method('getObject')->willReturn(['name' => 'Bakkerij De Vries']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id) use ($client): ?ObjectEntityInterface {
				if ($id === 'c-err') {
					throw new RuntimeException('not allowed');
				}

				return $id === 'c-1' ? $client : null;
			}
		);

		$service = new FirstTicketService($ticketService, $objects, $this->createConfiguredMock(originalClassName: IAppConfig::class, configuration: ['getValueString' => 'configured']), $this->createMock(LoggerInterface::class), new RegisterResolverService($this->createConfiguredMock(originalClassName: IAppConfig::class, configuration: ['getValueString' => 'configured'])));
		return $service->firstFor(userId: 'pieter', now: new DateTimeImmutable('2026-10-21T12:00:00+00:00'));
	}//end first()

	/**
	 * A readable client gives its name; an unparseable occurredAt falls back to the record's creation.
	 *
	 * @return void
	 */
	public function testClientNameAndRecordCreation(): void {
		$first = $this->first(
			['id' => 'a', 'status' => 'new', 'client' => 'c-1', 'occurredAt' => 'vorige week', '@self' => ['created' => '2026-10-11T12:00:00+00:00']]
		);

		self::assertSame('Bakkerij De Vries', $first['clientName']);
		self::assertSame(10, $first['waitingDays']);
	}//end testClientNameAndRecordCreation()

	/**
	 * A client that cannot be read leaves the name empty.
	 *
	 * @return void
	 */
	public function testUnreadableClientHasNoName(): void {
		$first = $this->first(['id' => 'b', 'status' => 'new', 'client' => 'c-err']);

		self::assertSame('', $first['clientName']);
		self::assertSame(0, $first['waitingDays']);
	}//end testUnreadableClientHasNoName()

	/**
	 * A client that is not found leaves the name empty.
	 *
	 * @return void
	 */
	public function testMissingClientHasNoName(): void {
		self::assertSame('', $this->first(['id' => 'c', 'status' => 'new', 'client' => 'c-gone'])['clientName']);
	}//end testMissingClientHasNoName()
}//end class
