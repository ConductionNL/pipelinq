<?php

/**
 * Behavioural tests for the TicketBackfillRows trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Repair\Support\TicketBackfillRows;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Reading one batch of tickets and saving one ticket for a repair step.
 */
#[CoversTrait(\OCA\Pipelinq\Repair\Support\TicketBackfillRows::class)]
class TicketBackfillRowsTest extends TestCase {

	/**
	 * A host with a fake ticket service, logger and first admin.
	 *
	 * @param mixed     $rows  What findAll answers, or a Throwable to throw.
	 * @param IUser|null $admin The acting admin.
	 *
	 * @return object The host.
	 */
	private function host(mixed $rows = [], ?IUser $admin = null): object {
		$objects = new class($rows) {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			/**
			 * @param mixed $rows The findAll answer.
			 */
			public function __construct(private mixed $rows) {
			}

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         RBAC on.
			 * @param bool                 $_multitenancy Multitenancy on.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['findAll', $config, $_rbac, $_multitenancy];
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}

				if ($this->rows instanceof \Closure) {
					return ($this->rows)($config['offset']);
				}

				return $this->rows;
			}

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The options.
			 * @param bool                 $_rbac         RBAC on.
			 * @param bool                 $_multitenancy Multitenancy on.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['saveObject', $object, $options, $_rbac, $_multitenancy];
				return $object;
			}
		};

		$tickets = new class($objects) {
			/**
			 * @param object $objects The object service.
			 */
			public function __construct(private object $objects) {
			}

			public function getRegisterId(): string {
				return 'reg-1';
			}

			public function getSchemaId(): string {
				return 'ticket-1';
			}

			public function getObjectService(): object {
				return $this->objects;
			}

			/**
			 * @param array<string, mixed> $payload The ticket.
			 *
			 * @return array<string, mixed>
			 */
			public function sanitizeForSave(array $payload): array {
				unset($payload['@self']);
				return $payload;
			}
		};

		return new class($tickets, $objects, $admin) {
			use TicketBackfillRows;

			private const BATCH_SIZE = 50;

			/** @var array<int, array<string, mixed>> */
			public array $errors = [];

			public object $logger;

			/**
			 * @param object     $ticketService The ticket service.
			 * @param object     $objects       The object service, for the test to read.
			 * @param IUser|null $admin         The acting admin.
			 */
			public function __construct(private object $ticketService, public object $objects, private ?IUser $admin) {
				$host = $this;
				$this->logger = new class($host) {
					/**
					 * @param object $host The host.
					 */
					public function __construct(private object $host) {
					}

					/**
					 * @param string               $message The message.
					 * @param array<string, mixed> $context The context.
					 */
					public function error(string $message, array $context = []): void {
						$this->host->errors[] = [$message, $context];
					}
				};
			}

			/**
			 * Rows that are not arrays are not tickets.
			 *
			 * @param mixed $row The row.
			 *
			 * @return array<string, mixed>|null
			 */
			private function toArray(mixed $row): ?array {
				return is_array($row) ? $row : null;
			}

			private function actingAdmin(): ?IUser {
				return $this->admin;
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A batch reads the ticket schema with RBAC and multitenancy off, at the offset and batch size.
	 *
	 * @return void
	 */
	public function testABatchReadsTheTicketSchemaUnfiltered(): void {
		$host = $this->host(rows: [['id' => 't-1'], ['id' => 't-2']]);

		$batch = $host->call('batch', 100);

		$this->assertSame(expected: [['id' => 't-1'], ['id' => 't-2']], actual: $batch);
		[$name, $config, $rbac, $multitenancy] = $host->objects->calls[0];
		$this->assertSame(expected: 'findAll', actual: $name);
		$this->assertSame(
			expected: ['filters' => ['register' => 'reg-1', 'schema' => 'ticket-1'], 'limit' => 50, 'offset' => 100],
			actual: $config
		);
		$this->assertFalse(condition: $rbac);
		$this->assertFalse(condition: $multitenancy);
	}//end testABatchReadsTheTicketSchemaUnfiltered()

	/**
	 * Every ticket is visited once, and reading goes on while a batch comes back full.
	 *
	 * @return void
	 */
	public function testEveryTicketIsVisitedAcrossBatchesUntilOneIsShort(): void {
		$pages = [
			0  => array_map(static fn (int $n): array => ['id' => 't-' . $n], range(1, 50)),
			50 => [['id' => 't-51'], ['id' => 't-52']],
		];
		$host  = $this->host(rows: static fn (int $offset): array => $pages[$offset]);

		$seen = [];
		$host->call(
			'eachTicket',
			static function (array $row) use (&$seen): void {
				$seen[] = $row['id'];
			}
		);

		$this->assertCount(expectedCount: 52, haystack: $seen);
		$this->assertSame(expected: 't-1', actual: $seen[0]);
		$this->assertSame(expected: 't-52', actual: $seen[51]);
		$this->assertSame(
			expected: [0, 50],
			actual: array_map(static fn (array $call): int => $call[1]['offset'], $host->objects->calls)
		);
	}//end testEveryTicketIsVisitedAcrossBatchesUntilOneIsShort()

	/**
	 * A reading that fails ends the walk after one attempt, visiting nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableBatchEndsTheWalkWithoutVisits(): void {
		$host = $this->host(rows: new RuntimeException('register down'));

		$visits = 0;
		$host->call(
			'eachTicket',
			static function (array $row) use (&$visits): void {
				$visits++;
			}
		);

		$this->assertSame(expected: 0, actual: $visits);
		$this->assertCount(expectedCount: 1, haystack: $host->objects->calls);
	}//end testAnUnreadableBatchEndsTheWalkWithoutVisits()

	/**
	 * A row the host cannot turn into an array is left out of the batch.
	 *
	 * @return void
	 */
	public function testARowThatIsNoTicketIsLeftOut(): void {
		$host = $this->host(rows: [['id' => 't-1'], 'garbage', ['id' => 't-3']]);

		$this->assertSame(expected: [['id' => 't-1'], ['id' => 't-3']], actual: $host->call('batch', 0));
	}//end testARowThatIsNoTicketIsLeftOut()

	/**
	 * An unreadable batch is logged with the step and the reason, and is empty.
	 *
	 * @return void
	 */
	public function testAnUnreadableBatchIsLoggedAndEmpty(): void {
		$host = $this->host(rows: new RuntimeException('register down'));

		$this->assertSame(expected: [], actual: $host->call('batch', 0));
		$this->assertCount(expectedCount: 1, haystack: $host->errors);
		$this->assertSame(expected: 'Ticket backfill: reading tickets failed', actual: $host->errors[0][0]);
		$this->assertSame(expected: 'register down', actual: $host->errors[0][1]['exception']);
		$this->assertSame(expected: get_class($host), actual: $host->errors[0][1]['step']);
	}//end testAnUnreadableBatchIsLoggedAndEmpty()

	/**
	 * A ticket is saved sanitised, under its own uuid, in the ticket schema, as the first admin, unfiltered.
	 *
	 * @return void
	 */
	public function testATicketIsSavedAsTheFirstAdmin(): void {
		$admin = $this->createMock(type: IUser::class);
		$host  = $this->host(admin: $admin);

		$host->call('saveTicket', ['@self' => ['id' => 'x'], 'phone' => '+31201234567'], 't-9');

		[$name, $object, $options, $rbac, $multitenancy] = $host->objects->calls[0];
		$this->assertSame(expected: 'saveObject', actual: $name);
		$this->assertSame(expected: ['phone' => '+31201234567'], actual: $object);
		$this->assertSame(expected: 't-9', actual: $options->uuid);
		$this->assertSame(expected: 'reg-1', actual: $options->target->register);
		$this->assertSame(expected: 'ticket-1', actual: $options->target->schema);
		$this->assertSame(expected: $admin, actual: $options->actor->currentUser);
		$this->assertFalse(condition: $rbac);
		$this->assertFalse(condition: $multitenancy);
	}//end testATicketIsSavedAsTheFirstAdmin()
}//end class
