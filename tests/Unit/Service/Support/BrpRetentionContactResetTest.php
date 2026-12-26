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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\BackgroundJob\BrpRetentionSweep;
use OCA\Pipelinq\Service\Support\BrpRetentionContactReset;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A contact that still points at a deleted BRP person loses its verified flag, and nothing else.
 *
 * @covers \OCA\Pipelinq\Service\Support\BrpRetentionContactReset
 */
class BrpRetentionContactResetTest extends TestCase {

	/**
	 * An in-memory object service that records finds and saves.
	 *
	 * @param array<string, mixed>|null $contact The contact `find` returns.
	 * @param string|null $saveError A message `saveObject` throws, or null.
	 *
	 * @return object The service.
	 */
	private function objects(?array $contact, ?string $saveError = null): object {
		return new class($contact, $saveError) {
			/** @var array<int, array<string, mixed>> */
			public array $finds = [];

			/** @var array<int, array{object: array<string, mixed>, options: ObjectSaveOptions}> */
			public array $saves = [];

			/**
			 * @param array<string, mixed>|null $contact The contact.
			 * @param string|null $saveError The save error.
			 */
			public function __construct(
				private ?array $contact,
				private ?string $saveError,
			) {
			}

			public function find(string $id, object $options): ?array {
				$this->finds[] = ['id' => $id, 'options' => $options];
				return $this->contact;
			}

			public function saveObject(array $object, ObjectSaveOptions $options): array {
				if ($this->saveError !== null) {
					throw new RuntimeException($this->saveError);
				}

				$this->saves[] = ['object' => $object, 'options' => $options];
				return $object;
			}
		};
	}//end objects()

	/**
	 * A host that uses the trait, with a recording logger.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class() {
			use BrpRetentionContactReset;

			public object $logger;

			public function __construct() {
				$this->logger = new class() {
					/** @var array<int, array{message: string, context: array<string, mixed>}> */
					public array $warnings = [];

					public function warning(string $message, array $context = []): void {
						$this->warnings[] = ['message' => $message, 'context' => $context];
					}
				};
			}

			/**
			 * @param mixed $rec The record.
			 * @return array<string, mixed>
			 */
			private function recordToArray(mixed $rec): array {
				return is_array($rec) === true ? $rec : [];
			}

			/**
			 * @param BrpRetentionSweep $sweep The sweep.
			 * @param array<string, string> $link The link.
			 * @return void
			 */
			public function reset(BrpRetentionSweep $sweep, array $link): void {
				$this->resetContact(sweep: $sweep, link: $link);
			}
		};
	}//end host()

	/**
	 * A sweep over the given service.
	 *
	 * @param object $objects The object service.
	 *
	 * @return BrpRetentionSweep The sweep.
	 */
	private function sweep(object $objects): BrpRetentionSweep {
		return new BrpRetentionSweep(
			objects: $objects,
			register: 'reg',
			personSchema: 'person',
			contactSchema: 'contact',
			now: new DateTimeImmutable('2026-12-26T00:00:00Z')
		);
	}//end sweep()

	/**
	 * The contact is saved unverified, keeps its person pointer and is saved under its own id and schema.
	 *
	 * @return void
	 */
	public function testAContactPointingAtTheDeletedPersonIsUnverified(): void {
		$objects = $this->objects(['name' => 'Jan', 'brpPersonId' => 'p-1', 'verifiedBSN' => true]);
		$host = $this->host();

		$host->reset($this->sweep($objects), ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame('c-1', $objects->finds[0]['id']);
		$this->assertSame('reg', $objects->finds[0]['options']->register);
		$this->assertSame('contact', $objects->finds[0]['options']->schema);
		$this->assertCount(1, $objects->saves);
		$this->assertSame(['name' => 'Jan', 'brpPersonId' => 'p-1', 'verifiedBSN' => false], $objects->saves[0]['object']);
		$this->assertSame('c-1', $objects->saves[0]['options']->uuid);
		$this->assertSame('reg', $objects->saves[0]['options']->target->register);
		$this->assertSame('contact', $objects->saves[0]['options']->target->schema);
		$this->assertSame([], $host->logger->warnings);
	}//end testAContactPointingAtTheDeletedPersonIsUnverified()

	/**
	 * A contact that points at another person is left alone.
	 *
	 * @return void
	 */
	public function testAContactPointingElsewhereIsNotSaved(): void {
		$objects = $this->objects(['brpPersonId' => 'p-2', 'verifiedBSN' => true]);

		$this->host()->reset($this->sweep($objects), ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame([], $objects->saves);
	}//end testAContactPointingElsewhereIsNotSaved()

	/**
	 * A contact that is gone, or has no person pointer, is left alone.
	 *
	 * @return void
	 */
	public function testAMissingContactOrOneWithoutPointerIsNotSaved(): void {
		$gone = $this->objects(null);
		$noPointer = $this->objects(['name' => 'Jan']);

		$this->host()->reset($this->sweep($gone), ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);
		$this->host()->reset($this->sweep($noPointer), ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame([], $gone->saves);
		$this->assertSame([], $noPointer->saves);
	}//end testAMissingContactOrOneWithoutPointerIsNotSaved()

	/**
	 * A failing save is logged as a warning with the contact and the error, and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndSwallowed(): void {
		$objects = $this->objects(['brpPersonId' => 'p-1'], 'database gone');
		$host = $this->host();

		$host->reset($this->sweep($objects), ['contactId' => 'c-1', 'persoonUuid' => 'p-1']);

		$this->assertSame(
			[['message' => 'BRP retention: contact reset failed', 'context' => ['contactId' => 'c-1', 'error' => 'database gone']]],
			$host->logger->warnings
		);
	}//end testAFailingSaveIsLoggedAndSwallowed()
}//end class
