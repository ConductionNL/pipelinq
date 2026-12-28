<?php

/**
 * Tests for BrpRequestClosedListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\BrpRequestClosedListener;
use OCA\Pipelinq\Listener\DeferredHandlers;
use OCA\Pipelinq\Service\BrpRequestClosureRetention;
use OCA\Pipelinq\Service\Support\BrpClosureRetention;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/RecordingDeferralService.php';

/**
 * A ticket entering a closed status queues the BRP retention; the deferred
 * work sets the configured retention date on the persons of its lookups.
 */
#[CoversClass(BrpRequestClosedListener::class)]
#[UsesClass(BrpRequestClosureRetention::class)]
#[UsesClass(BrpClosureRetention::class)]
class BrpRequestClosedListenerTest extends TestCase {

	/**
	 * The recording deferral of the last listener built.
	 *
	 * @var RecordingDeferralService
	 */
	private RecordingDeferralService $deferral;

	/**
	 * The saves the object service received, as [uuid, data].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * A listener whose configuration names one ticket schema.
	 *
	 * @param int $days The configured retention days.
	 *
	 * @return BrpRequestClosedListener
	 */
	private function listener(int $days = 7): BrpRequestClosedListener {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				BrpRequestClosedListener::DAYS_KEY => (string)$days,
				'ticket_schema' => 'sch-ticket',
				default => $default,
			}
		);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static function (object $target, array $filters): array {
				$rows = [
					'brpLookupVerzoek' => [['@self' => ['id' => 'look-1'], 'linkedRequest' => 't-1']],
					'brpPersoon'       => [['@self' => ['id' => 'p-1'], 'lookupRequestId' => 'look-1']],
				];

				return array_values(
					array: array_filter(
						array: ($rows[$target->schema] ?? []),
						callback: static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
					)
				);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, object $options) {
				$this->saved[] = [$options->uuid, $object];
				return new ObjectEntity();
			}
		);

		$this->deferral = new RecordingDeferralService();

		return new BrpRequestClosedListener(
			objectService: $objects,
			appConfig: $config,
			deferral: $this->deferral,
			logger: new NullLogger()
		);
	}//end listener()

	/**
	 * A ticket entity.
	 *
	 * @param array<string, mixed> $data   The ticket's data.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function ticket(array $data, string $schema = 'sch-ticket'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end ticket()

	/**
	 * Moving to a closed status queues the ticket with its resolvedAt.
	 *
	 * @return void
	 */
	public function testAClosingTicketIsQueuedWithItsResolvedAt(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent(
			$this->ticket(data: ['status' => 'closed', 'resolvedAt' => '2026-12-03T10:00:00+00:00']),
			$this->ticket(data: ['status' => 'in_progress'])
		));

		$this->assertSame(
			expected: [['handler' => 'brp-request-closed', 'uuid' => 't-1', 'closedAt' => '2026-12-03T10:00:00+00:00']],
			actual: $this->deferral->entries
		);
		$this->assertSame(expected: BrpRequestClosedListener::class, actual: DeferredHandlers::MAP[BrpRequestClosedListener::HANDLER_KEY]);
	}//end testAClosingTicketIsQueuedWithItsResolvedAt()

	/**
	 * A ticket created closed is queued too, closing now when it has no resolvedAt.
	 *
	 * @return void
	 */
	public function testATicketCreatedClosedIsQueuedWithNow(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->ticket(data: ['status' => 'resolved'])));

		$this->assertCount(expectedCount: 1, haystack: $this->deferral->entries);
		$this->assertMatchesRegularExpression(
			pattern: '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/',
			string: $this->deferral->entries[0]['closedAt']
		);
	}//end testATicketCreatedClosedIsQueuedWithNow()

	/**
	 * An open ticket, an already closed one, and other schemas queue nothing.
	 *
	 * @return void
	 */
	public function testNothingIsQueuedUnlessATicketJustClosed(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent($this->ticket(data: ['status' => 'in_progress']), $this->ticket(data: ['status' => 'new'])));
		$listener->handle(new ObjectUpdatedEvent($this->ticket(data: ['status' => 'closed']), $this->ticket(data: ['status' => 'resolved'])));
		$listener->handle(new ObjectUpdatedEvent($this->ticket(data: ['status' => 'closed'], schema: 'sch-contact'), $this->ticket(data: [])));

		$this->assertSame(expected: [], actual: $this->deferral->entries);
	}//end testNothingIsQueuedUnlessATicketJustClosed()

	/**
	 * The deferred work counts the configured days from the closing moment.
	 *
	 * @return void
	 */
	public function testTheDeferredWorkSetsTheConfiguredRetentionDate(): void {
		$this->listener(days: 14)->runDeferredWork(['handler' => 'brp-request-closed', 'uuid' => 't-1', 'closedAt' => '2026-12-03T10:00:00+00:00']);

		$this->assertSame(
			expected: [['p-1', ['lookupRequestId' => 'look-1', 'retentionTo' => '2026-12-17T10:00:00+00:00']]],
			actual: $this->saved
		);
	}//end testTheDeferredWorkSetsTheConfiguredRetentionDate()

	/**
	 * Moving out of a closed status queues a reopen entry, not a close.
	 *
	 * @return void
	 */
	public function testAReopenedTicketIsQueuedAsAReopen(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent(
			$this->ticket(data: ['status' => 'in_progress']),
			$this->ticket(data: ['status' => 'closed', 'resolvedAt' => '2026-12-03T10:00:00+00:00'])
		));

		$this->assertSame(
			expected: [['handler' => 'brp-request-closed', 'uuid' => 't-1', 'reopened' => true]],
			actual: $this->deferral->entries
		);
	}//end testAReopenedTicketIsQueuedAsAReopen()

	/**
	 * A move between closed statuses, a ticket created open and another schema queue no reopen.
	 *
	 * @return void
	 */
	public function testNoReopenIsQueuedUnlessATicketLeftAClosedStatus(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent($this->ticket(data: ['status' => 'resolved']), $this->ticket(data: ['status' => 'closed'])));
		$listener->handle(new ObjectCreatedEvent($this->ticket(data: ['status' => 'new'])));
		$listener->handle(
			new ObjectUpdatedEvent(
				$this->ticket(data: ['status' => 'new'], schema: 'sch-contact'),
				$this->ticket(data: ['status' => 'closed'], schema: 'sch-contact')
			)
		);

		$this->assertSame(expected: [], actual: $this->deferral->entries);
	}//end testNoReopenIsQueuedUnlessATicketLeftAClosedStatus()

	/**
	 * The deferred reopen removes the retention date, so BrpRetentionJob keeps the person.
	 *
	 * @return void
	 */
	public function testTheDeferredReopenClearsTheRetentionDate(): void {
		$this->listener()->runDeferredWork(['handler' => 'brp-request-closed', 'uuid' => 't-1', 'reopened' => true]);

		$this->assertSame(expected: [['p-1', ['lookupRequestId' => 'look-1']]], actual: $this->saved);
	}//end testTheDeferredReopenClearsTheRetentionDate()

	/**
	 * Closing again after a reopen starts a fresh period from the new closing moment.
	 *
	 * @return void
	 */
	public function testClosingAgainAfterAReopenSetsANewRetentionDate(): void {
		$listener = $this->listener(days: 7);
		$listener->runDeferredWork(['handler' => 'brp-request-closed', 'uuid' => 't-1', 'reopened' => true]);
		$listener->runDeferredWork(['handler' => 'brp-request-closed', 'uuid' => 't-1', 'closedAt' => '2026-12-20T09:00:00+00:00']);

		$this->assertSame(
			expected: [['p-1', ['lookupRequestId' => 'look-1']], ['p-1', ['lookupRequestId' => 'look-1', 'retentionTo' => '2026-12-27T09:00:00+00:00']]],
			actual: $this->saved
		);
	}//end testClosingAgainAfterAReopenSetsANewRetentionDate()
}//end class
