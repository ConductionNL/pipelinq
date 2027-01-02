<?php

/**
 * Behavioural tests for the BrpRetentionContactReset trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\Pipelinq\BackgroundJob\BrpRetentionSweep;
use OCA\Pipelinq\Service\Support\BrpRetentionContactReset;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Clearing the verified flag of a contact whose BRP person expired.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\BrpRetentionContactReset::class)]
#[UsesClass(\OCA\Pipelinq\BackgroundJob\BrpRetentionSweep::class)]
class BrpRetentionContactResetTest extends TestCase {

	/**
	 * Build a host with a logger and the record helper.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class() {
			use BrpRetentionContactReset;

			/** @var array<int, string> */
			public array $warnings = [];

			public object $logger;

			/** @var array<int, string> */
			public array $erasedRelated = [];

			public function __construct() {
				$self = $this;
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function warning(string $message, array $context = []): void {
						$this->host->warnings[] = $message . ':' . ($context['error'] ?? '');
					}
				};
			}

			/**
			 * @param string $contactId The contact whose records are erased.
			 * @return void
			 */
			protected function eraseRelatedRecords(string $contactId): void {
				$this->erasedRelated[] = $contactId;
			}

			/**
			 * @param mixed $rec The record.
			 * @return array<string, mixed>
			 */
			private function recordToArray(mixed $rec): array {
				return is_array($rec) ? $rec : [];
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * Build a sweep over a fake object service holding one contact.
	 *
	 * @param mixed $contact The record find answers.
	 * @param bool  $failing Whether saving throws.
	 *
	 * @return BrpRetentionSweep
	 */
	private function sweep(mixed $contact, bool $failing = false): BrpRetentionSweep {
		$objects = new class($contact, $failing) {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			public function __construct(private mixed $contact, private bool $failing) {
			}

			public function find(string $id, mixed $options): mixed {
				return $this->contact;
			}

			public function saveObject(array $object, mixed $options): array {
				if ($this->failing === true) {
					throw new \RuntimeException('write failed');
				}

				$this->saved[] = ['object' => $object, 'uuid' => $options->uuid];
				return $object;
			}
		};

		return new BrpRetentionSweep($objects, 'reg', 'person', 'contact', new DateTimeImmutable('2026-12-26'));
	}//end sweep()

	/**
	 * A contact that points at the deleted person is saved unverified and keeps its pointer.
	 *
	 * @return void
	 */
	public function testAContactPointingAtTheDeletedPersonIsUnverified(): void {
		$sweep = $this->sweep(['verifiedBSN' => true, 'brpPersonId' => 'p-1', 'name' => 'Jan']);

		$this->host()->call('resetContact', $sweep, ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertCount(1, $sweep->objects->saved);
		$this->assertSame('c-1', $sweep->objects->saved[0]['uuid']);
		$this->assertFalse($sweep->objects->saved[0]['object']['verifiedBSN']);
		$this->assertSame('p-1', $sweep->objects->saved[0]['object']['brpPersonId']);
		$this->assertSame('Jan', $sweep->objects->saved[0]['object']['name']);
	}//end testAContactPointingAtTheDeletedPersonIsUnverified()

	/**
	 * A contact that points at another person is left alone.
	 *
	 * @return void
	 */
	public function testAContactPointingElsewhereIsLeftAlone(): void {
		$sweep = $this->sweep(['verifiedBSN' => true, 'brpPersonId' => 'other']);
		$host = $this->host();

		$this->assertNull($host->call('contactPointingAt', $sweep, ['contactId' => 'c-1', 'persoonUuid' => 'p-1']));
		$host->call('resetContact', $sweep, ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame([], $sweep->objects->saved);
	}//end testAContactPointingElsewhereIsLeftAlone()

	/**
	 * A contact that is gone is left alone.
	 *
	 * @return void
	 */
	public function testAMissingContactIsLeftAlone(): void {
		$sweep = $this->sweep(null);

		$this->host()->call('resetContact', $sweep, ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame([], $sweep->objects->saved);
	}//end testAMissingContactIsLeftAlone()

	/**
	 * A failing save is logged as a warning and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLogged(): void {
		$sweep = $this->sweep(['brpPersonId' => 'p-1'], true);
		$host = $this->host();

		$host->call('resetContact', $sweep, ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame(['BRP retention: contact reset failed:write failed'], $host->warnings);
	}//end testAFailingSaveIsLogged()
}//end class
