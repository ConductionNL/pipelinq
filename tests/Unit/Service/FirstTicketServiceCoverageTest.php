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
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The first ticket's client name and its creation time from the record.
 */
#[CoversClass(\OCA\Pipelinq\Service\FirstTicketService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\OptionalPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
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

		$service = new FirstTicketService($ticketService, $objects, $this->createConfiguredMock(type: IAppConfig::class, configuration: ['getValueString' => 'configured']), $this->createMock(LoggerInterface::class));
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
