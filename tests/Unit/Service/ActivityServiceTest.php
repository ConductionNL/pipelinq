<?php

/**
 * Unit tests for ActivityService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\ObjectEventTarget;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ActivityService.
 */
class ActivityServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var ActivityService
	 */
	private ActivityService $service;

	/**
	 * Mock activity manager.
	 *
	 * @var IManager
	 */
	private IManager $activityManager;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->activityManager = $this->createMock(type: IManager::class);
		$this->userSession = $this->createMock(type: IUserSession::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);

		$this->service = new ActivityService(
			activityManager: $this->activityManager,
			userSession: $this->userSession,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Helper to set up user and event mocks.
	 *
	 * @return IEvent The mock event.
	 */
	private function setupEventExpectation(): IEvent {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);

		$event = $this->createMock(type: IEvent::class);
		$event->method('setApp')->willReturnSelf();
		$event->method('setType')->willReturnSelf();
		$event->method('setAuthor')->willReturnSelf();
		$event->method('setTimestamp')->willReturnSelf();
		$event->method('setSubject')->willReturnSelf();
		$event->method('setObject')->willReturnSelf();
		$event->method('setAffectedUser')->willReturnSelf();

		$this->activityManager->method('generateEvent')->willReturn($event);

		return $event;
	}//end setupEventExpectation()

	/**
	 * Test publishCreated for lead publishes lead_created event.
	 *
	 * @return void
	 */
	public function testPublishCreatedForLead(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('lead_created', $this->anything());
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishCreated(new ObjectEventTarget(title: 'Test Lead', objectId: '123', assignee: '', entityType: 'lead'));
	}//end testPublishCreatedForLead()

	/**
	 * A new ticket publishes ticket_created.
	 *
	 * @return void
	 */
	public function testPublishCreatedForTicket(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('ticket_created', $this->anything());

		$this->service->publishCreated(new ObjectEventTarget(title: 'Test Ticket', objectId: '456', assignee: '', entityType: 'ticket'));
	}//end testPublishCreatedForTicket()

	/**
	 * Test publishAssigned publishes lead_assigned for lead entity type.
	 *
	 * @return void
	 */
	public function testPublishAssignedForLead(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('lead_assigned', $this->anything());
		$event->expects($this->once())->method('setAffectedUser')
			->with('user2');

		$this->service->publishAssigned(new ObjectEventTarget(title: 'Deal', objectId: '789', assignee: 'user2', entityType: 'lead'));
	}//end testPublishAssignedForLead()

	/**
	 * Test publishStageChanged publishes the correct event.
	 *
	 * @return void
	 */
	public function testPublishStageChanged(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with(
				'lead_stage_changed',
				$this->callback(
					callback: function ($params) {
						return $params['title'] === 'Deal' && $params['stage'] === 'Won';
					}
				)
			);

		$this->service->publishStageChanged(new ObjectEventTarget(title: 'Deal', objectId: '123', assignee: ''), 'Won');
	}//end testPublishStageChanged()

	/**
	 * A status change publishes ticket_status_changed about the ticket.
	 *
	 * @return void
	 */
	public function testPublishStatusChanged(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with(
				'ticket_status_changed',
				$this->callback(
					callback: function ($params) {
						return $params['status'] === 'completed';
					}
				)
			);

		$event->expects($this->once())->method('setObject')->with('ticket', 456)->willReturnSelf();

		$this->service->publishStatusChanged(new ObjectEventTarget(title: 'Ticket', objectId: '456', assignee: ''), 'completed');
	}//end testPublishStatusChanged()

	/**
	 * Test publishNoteAdded publishes note_added event.
	 *
	 * @return void
	 */
	public function testPublishNoteAdded(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('note_added', $this->anything());

		$this->service->publishNoteAdded(new ObjectEventTarget(title: 'Deal', objectId: '123', assignee: '', entityType: 'lead'));
	}//end testPublishNoteAdded()

	/**
	 * Test publishDealLost publishes lead_lost event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reverse-2026-05-26-be-activity-notify/tasks.md#task-1
	 */
	public function testPublishDealLost(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with(
				'lead_lost',
				$this->callback(
					callback: function ($params) {
						return $params['title'] === 'Lost Deal';
					}
				)
			);
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishDealLost(title: 'Lost Deal', objectId: '42');
	}//end testPublishDealLost()

	/**
	 * Test publish handles exception gracefully.
	 *
	 * @return void
	 */
	public function testPublishHandlesException(): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);

		$this->activityManager->method('generateEvent')
			->willThrowException(new \RuntimeException('Test error'));

		$this->logger->expects($this->once())->method('error');

		// Should not throw.
		$this->service->publishCreated(new ObjectEventTarget(title: 'Test', objectId: '123', assignee: '', entityType: 'lead'));
	}//end testPublishHandlesException()

	/**
	 * A contact has no pipelinq created activity: it used to publish
	 * `lead_created` with an empty name (round-5 cloud check, item 1).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-each-object-type-publishes-its-own-created-activity
	 */
	public function testPublishCreatedForContactPublishesNothing(): void {
		$this->activityManager->expects($this->never())->method('generateEvent');
		$this->activityManager->expects($this->never())->method('publish');

		$this->service->publishCreated(new ObjectEventTarget(title: 'Jan Jansen', objectId: '789', assignee: '', entityType: 'contact'));
	}//end testPublishCreatedForContactPublishesNothing()
	/**
	 * Assigning a ticket publishes ticket_assigned, addressed to the new assignee.
	 *
	 * @return void
	 */
	public function testPublishAssignedForTicket(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('ticket_assigned', ['title' => 'Vraag', 'entityType' => 'ticket', 'assignee' => 'user3']);
		$event->expects($this->once())->method('setAffectedUser')->with('user3');
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishAssigned(new ObjectEventTarget(title: 'Vraag', objectId: '790', assignee: 'user3', entityType: 'ticket'));
	}//end testPublishAssignedForTicket()

	/**
	 * A won deal publishes lead_won with its title and value.
	 *
	 * @return void
	 */
	public function testPublishDealWon(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')
			->with('lead_won', ['title' => 'Won Deal', 'value' => '1200']);
		$event->expects($this->once())->method('setAffectedUser')->with('sales-1');
		$this->activityManager->expects($this->once())->method('publish');

		$this->service->publishDealWon(target: new ObjectEventTarget(title: 'Won Deal', objectId: '43', assignee: 'sales-1'), value: '1200');
	}//end testPublishDealWon()

	/**
	 * Each lifecycle event is filed under its own activity category and
	 * names the acting user as its author.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-crm-activity-stream-v1
	 *
	 * @return void
	 */
	public function testLifecycleEventsUseTheirCategoryAndAuthor(): void {
		$cases = [
			['lead_created', 'pipelinq_assignment', fn () => $this->service->publishCreated(new ObjectEventTarget(title: 'Tender', objectId: '1', assignee: '', entityType: 'lead'))],
			['ticket_created', 'pipelinq_assignment', fn () => $this->service->publishCreated(new ObjectEventTarget(title: 'Permit', objectId: '2', assignee: '', entityType: 'ticket'))],
			['lead_assigned', 'pipelinq_assignment', fn () => $this->service->publishAssigned(new ObjectEventTarget(title: 'Tender', objectId: '1', assignee: 'user2', entityType: 'lead'))],
			['lead_stage_changed', 'pipelinq_stage_status', fn () => $this->service->publishStageChanged(new ObjectEventTarget(title: 'Tender', objectId: '1', assignee: ''), 'Won')],
			['ticket_status_changed', 'pipelinq_stage_status', fn () => $this->service->publishStatusChanged(new ObjectEventTarget(title: 'Permit', objectId: '2', assignee: ''), 'completed')],
			['note_added', 'pipelinq_notes', fn () => $this->service->publishNoteAdded(new ObjectEventTarget(title: 'Tender', objectId: '1', assignee: '', entityType: 'lead'))],
		];

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);

		$seen  = [];
		$event = $this->createMock(type: IEvent::class);
		$event->method('setApp')->willReturnSelf();
		$event->method('setTimestamp')->willReturnSelf();
		$event->method('setObject')->willReturnSelf();
		$event->method('setAffectedUser')->willReturnSelf();
		$event->method('setType')->willReturnCallback(
			function (string $type) use (&$seen, $event) {
				$seen[] = ['type' => $type];
				return $event;
			}
		);
		$event->method('setAuthor')->willReturnCallback(
			function (string $author) use (&$seen, $event) {
				$seen[(count($seen) - 1)]['author'] = $author;
				return $event;
			}
		);
		$event->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use (&$seen, $event) {
				$seen[(count($seen) - 1)]['subject'] = $subject;
				$seen[(count($seen) - 1)]['title']   = $parameters['title'] ?? null;
				return $event;
			}
		);
		$this->activityManager->method('generateEvent')->willReturn($event);
		$this->activityManager->expects($this->exactly(count: count($cases)))->method('publish');

		foreach ($cases as [, , $publish]) {
			$publish();
		}

		$expected = [];
		foreach ($cases as [$subject, $type]) {
			$title = 'Tender';
			if (str_starts_with($subject, 'ticket_') === true) {
				$title = 'Permit';
			}

			$expected[] = ['type' => $type, 'author' => 'admin', 'subject' => $subject, 'title' => $title];
		}

		$this->assertSame(expected: $expected, actual: $seen);
	}//end testLifecycleEventsUseTheirCategoryAndAuthor()

	/**
	 * A quote change is published in the Quotes category with its number and lead, for the named user.
	 *
	 * @return void
	 */
	public function testPublishQuoteChangeCarriesTheQuoteAndTheLeadForTheNamedUser(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setType')->with('pipelinq_quotes');
		$event->expects($this->once())->method('setSubject')
			->with('quote_accepted', ['title' => 'Q-2026-0007', 'leadTitle' => 'Afvalpas deal']);
		$event->expects($this->once())->method('setObject')->with('quote', 77, 'Q-2026-0007');
		$event->expects($this->once())->method('setAffectedUser')->with('anna');
		$this->activityManager->expects($this->once())->method('publish')->with($event);

		$this->service->publishQuoteChange(['subject' => 'quote_accepted', 'params' => ['title' => 'Q-2026-0007', 'leadTitle' => 'Afvalpas deal', 'ignored' => 'x'], 'quoteId' => '77'], 'anna');
	}//end testPublishQuoteChangeCarriesTheQuoteAndTheLeadForTheNamedUser()

	/**
	 * Missing quote texts are empty strings, so the activity text never shows a gap that breaks it.
	 *
	 * @return void
	 */
	public function testPublishQuoteChangeFillsMissingTextsWithEmptyStrings(): void {
		$event = $this->setupEventExpectation();
		$event->expects($this->once())->method('setSubject')->with('quote_sent', ['title' => '', 'leadTitle' => '']);

		$this->service->publishQuoteChange(['subject' => 'quote_sent', 'params' => [], 'quoteId' => '5']);
	}//end testPublishQuoteChangeFillsMissingTextsWithEmptyStrings()
}//end class
