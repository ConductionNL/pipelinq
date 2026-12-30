<?php

/**
 * Tests for StampsTicketOnce: the ticket is read and written where the
 * target says, once, and a failure is logged with the host's line.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\StampsTicketOnce;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The shared write of the deferred ticket stamps (satisfaction, first response).
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\StampsTicketOnce::class)]
class StampsTicketOnceTest extends TestCase {
	/**
	 * A host of the trait that stamps `stamp` unless it is already 'kept'.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param LoggerInterface        $logger        The logger.
	 *
	 * @return object
	 */
	private static function host(ObjectServiceInterface $objectService, LoggerInterface $logger): object {
		return new class($objectService, $logger) {
			use StampsTicketOnce;

			private const FIELD = 'stamp';

			public function __construct(private readonly ObjectServiceInterface $objectService, private readonly LoggerInterface $logger) {
			}

			public function run(array $target, mixed $value): void {
				$this->stampTicket(target: $target, value: $value);
			}

			private function alreadyStamped(array $stamp): bool {
				return $stamp['current'] === 'kept';
			}
		};
	}//end host()

	/**
	 * A stored ticket with this data.
	 *
	 * @param array<string, mixed> $data The ticket's data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function ticket(array $data): ObjectEntityInterface {
		$ticket = $this->createMock(ObjectEntityInterface::class);
		$ticket->method('getObject')->willReturn($data);
		return $ticket;
	}//end ticket()

	/**
	 * The target of every test.
	 *
	 * @return array{uuid: string, register: string, schema: string, failure: string}
	 */
	private static function target(): array {
		return ['uuid' => 't-1', 'register' => 'reg-1', 'schema' => 'sch-ticket', 'failure' => 'Host: the stamp could not be written'];
	}//end target()

	/**
	 * The ticket is read and saved in the target's register and schema, under its own uuid.
	 *
	 * @return void
	 */
	public function testTheTicketIsWrittenWhereTheTargetSays(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')
			->with('t-1', $this->callback(static fn (ObjectFindOptions $o): bool => $o->register === 'reg-1' && $o->schema === 'sch-ticket'))
			->willReturn($this->ticket(data: ['title' => 'Lekkage']));
		$objects->expects($this->once())->method('saveObject')
			->with(
				['title' => 'Lekkage', 'stamp' => 4.5],
				$this->callback(
					static fn (ObjectSaveOptions $o): bool => $o->uuid === 't-1' && $o->target->register === 'reg-1' && $o->target->schema === 'sch-ticket'
				)
			);

		self::host(objectService: $objects, logger: $this->createMock(LoggerInterface::class))->run(target: self::target(), value: 4.5);
	}//end testTheTicketIsWrittenWhereTheTargetSays()

	/**
	 * A ticket that already carries the stamp, or no ticket at all, is not written.
	 *
	 * @return void
	 */
	public function testAStampedOrMissingTicketIsNotWritten(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnOnConsecutiveCalls(
			$this->ticket(data: ['stamp' => 'kept']),
			null
		);
		$objects->expects($this->never())->method('saveObject');

		$host = self::host(objectService: $objects, logger: $this->createMock(LoggerInterface::class));
		$host->run(target: self::target(), value: 'new');
		$host->run(target: self::target(), value: 'new');
	}//end testAStampedOrMissingTicketIsNotWritten()

	/**
	 * A failing read is logged as a warning with the host's line, never thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedNotThrown(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('database down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Host: the stamp could not be written', ['uuid' => 't-1', 'exception' => 'database down']);

		self::host(objectService: $objects, logger: $logger)->run(target: self::target(), value: 'new');
	}//end testAFailureIsLoggedNotThrown()
}//end class
