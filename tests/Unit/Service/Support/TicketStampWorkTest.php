<?php

/**
 * Unit tests for the TicketSatisfactionWork and TicketFirstResponseWork traits: which entries are built and when a stamp is already set.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support traits of the ticket listeners, the ticket specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\TicketFirstResponseWork;
use OCA\Pipelinq\Service\Support\TicketSatisfactionWork;
use PHPUnit\Framework\TestCase;

/**
 * Parent that supplies the method the traits override.
 */
abstract class TicketStampWorkBase {

	public function runDeferredWork(array $entry): void {
	}
}

/**
 * The pure decisions inside the two stamping traits.
 */
class TicketStampWorkTest extends TestCase {

	/**
	 * A satisfaction host whose configured-schema read returns the given data.
	 *
	 * @param array|null $data What the configured schema read yields.
	 *
	 * @return object The host.
	 */
	private function satisfaction(?array $data): object {
		return new class ($data) extends TicketStampWorkBase {
			use TicketSatisfactionWork {
				alreadyStamped as private traitStamped;
				entryFor as private traitEntry;
			}

			private const HANDLER_KEY = 'satisfaction';

			public function __construct(private ?array $data) {
			}

			private function dataOfConfiguredSchema(mixed $entity, string $schemaKey): ?array {
				return $this->data;
			}

			public function stamped(array $stamp): bool {
				return $this->traitStamped(stamp: $stamp);
			}

			public function entry(): ?array {
				return $this->traitEntry(entity: new \stdClass());
			}
		};
	}

	/**
	 * A first-response host whose configured-schema read returns the given data.
	 *
	 * @param array|null $data What the configured schema read yields.
	 *
	 * @return object The host.
	 */
	private function firstResponse(?array $data): object {
		$time = new class () {
			public function getDateTime(): \DateTimeImmutable {
				return new \DateTimeImmutable('2026-12-26T10:00:00+00:00');
			}
		};

		return new class ($data, $time) extends TicketStampWorkBase {
			use TicketFirstResponseWork {
				alreadyStamped as private traitStamped;
				entryFor as private traitEntry;
			}

			private const HANDLER_KEY = 'first-response';

			public function __construct(private ?array $data, private object $time) {
			}

			private function dataOfConfiguredSchema(mixed $entity, string $schemaKey): ?array {
				return $this->data;
			}

			public function stamped(array $stamp): bool {
				return $this->traitStamped(stamp: $stamp);
			}

			public function entry(): ?array {
				$entity = new class () {
					public function getSchema(): int {
						return 7;
					}
				};

				return $this->traitEntry(entity: $entity);
			}
		};
	}

	public function testRatingBetweenOneAndFiveBuildsAnEntry(): void {
		$entry = $this->satisfaction(['linkedEntityId' => ' t-1 ', 'averageRating' => '4.5'])->entry();
		$this->assertSame(['handler' => 'satisfaction', 'uuid' => 't-1', 'rating' => 4.5], $entry);
	}

	public function testRatingOutsideTheScaleBuildsNothing(): void {
		$this->assertNull($this->satisfaction(['linkedEntityId' => 't-1', 'averageRating' => 0.9])->entry());
		$this->assertNull($this->satisfaction(['linkedEntityId' => 't-1', 'averageRating' => 5.1])->entry());
		$this->assertNull($this->satisfaction(['linkedEntityId' => 't-1', 'averageRating' => 'n/a'])->entry());
		$this->assertSame(1.0, $this->satisfaction(['linkedEntityId' => 't-1', 'averageRating' => 1])->entry()['rating']);
		$this->assertSame(5.0, $this->satisfaction(['linkedEntityId' => 't-1', 'averageRating' => 5])->entry()['rating']);
	}

	public function testResponseWithoutALinkedRecordOrSchemaBuildsNothing(): void {
		$this->assertNull($this->satisfaction(['linkedEntityId' => '  ', 'averageRating' => 3])->entry());
		$this->assertNull($this->satisfaction(['averageRating' => 3])->entry());
		$this->assertNull($this->satisfaction(null)->entry());
	}

	public function testRatingStampIsOnlyAlreadySetWhenItEqualsTheValue(): void {
		$host = $this->satisfaction(null);
		$this->assertTrue($host->stamped(['current' => 4.5, 'value' => 4.5]));
		$this->assertFalse($host->stamped(['current' => 4.0, 'value' => 4.5]));
		$this->assertFalse($host->stamped(['current' => null, 'value' => 4.5]));
	}

	public function testPortalAnswerBuildsAnEntryOnTheParentTicket(): void {
		$reply = ['parentTicket' => ' p-1 ', 'ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'outbound'];
		$this->assertSame(
			['handler' => 'first-response', 'uuid' => 'p-1', 'schema' => '7', 'at' => '2026-12-26T10:00:00+00:00'],
			$this->firstResponse($reply)->entry()
		);
	}

	public function testOtherRepliesBuildNothing(): void {
		$base = ['parentTicket' => 'p-1', 'ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'outbound'];
		$this->assertNull($this->firstResponse(array_merge($base, ['direction' => 'inbound']))->entry());
		$this->assertNull($this->firstResponse(array_merge($base, ['channel' => 'email']))->entry());
		$this->assertNull($this->firstResponse(array_merge($base, ['ticketType' => 'case']))->entry());
		$this->assertNull($this->firstResponse(array_merge($base, ['parentTicket' => ' ']))->entry());
		$this->assertNull($this->firstResponse(null)->entry());
	}

	public function testFirstAnswerStampIsAlreadySetWhenItHoldsText(): void {
		$host = $this->firstResponse(null);
		$this->assertTrue($host->stamped(['current' => '2026-12-26T09:00:00+00:00']));
		$this->assertFalse($host->stamped(['current' => '  ']));
		$this->assertFalse($host->stamped(['current' => null]));
	}
}
