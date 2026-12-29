<?php

/**
 * Pipelinq ObjectEventListenerTicketTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\ObjectEventListener;
use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use OCA\Pipelinq\Service\ObjectUpdateDiffService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCP\Activity\IEvent;
use OCP\Activity\IManager as IActivityManager;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A ticket event runs through the listener, the handler, the dispatcher and the
 * notification and activity services, and comes out as ticket notices.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
class ObjectEventListenerTicketTest extends TestCase {
	/**
	 * The notifications sent, as [user, objectType, objectId, subject].
	 *
	 * @var list<array{0: string, 1: string, 2: string, 3: string}>
	 */
	private array $notices = [];

	/**
	 * The activities published, as [subject, objectType, objectId].
	 *
	 * @var list<array{0: string, 1: string, 2: int}>
	 */
	private array $activities = [];

	/**
	 * The listener over the real handler, dispatcher, notification and activity services.
	 *
	 * @param string $entityType The entity type the schema resolves to.
	 *
	 * @return ObjectEventListener
	 */
	private function listener(string $entityType = 'ticket'): ObjectEventListener {
		$schemas = $this->createMock(originalClassName: SchemaMapService::class);
		$schemas->method('resolveEntityType')->willReturn($entityType);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturn('true');

		$dispatcher = new ObjectEventDispatcher(
			notifyService: new NotificationService(
				notificationManager: $this->notificationManager(),
				config: $config,
				logger: new NullLogger()
			),
			activityService: new ActivityService(activityManager: $this->activityManager(), userSession: $session, logger: new NullLogger()),
			userSession: $session
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(ObjectEventDispatcher::class)->willReturn($dispatcher);

		return new ObjectEventListener(
			handlerService: new ObjectEventHandlerService(
				schemaMapService: $schemas,
				container: $container,
				diffService: new ObjectUpdateDiffService()
			)
		);
	}//end listener()

	/**
	 * A notification manager that records every notification it is handed.
	 *
	 * @return INotificationManager
	 */
	private function notificationManager(): INotificationManager {
		$manager = $this->createMock(originalClassName: INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(function (): INotification {
			$sent         = ['', '', '', ''];
			$notification = $this->createMock(originalClassName: INotification::class);
			$notification->method('setApp')->willReturnSelf();
			$notification->method('setDateTime')->willReturnSelf();
			$notification->method('setUser')->willReturnCallback(function (string $user) use (&$sent, $notification) {
				$sent[0] = $user;
				return $notification;
			});
			$notification->method('setObject')->willReturnCallback(function (string $type, string $id) use (&$sent, $notification) {
				[$sent[1], $sent[2]] = [$type, $id];
				return $notification;
			});
			$notification->method('setSubject')->willReturnCallback(function (string $subject) use (&$sent, $notification) {
				$sent[3]         = $subject;
				$this->notices[] = &$sent;
				return $notification;
			});
			return $notification;
		});

		return $manager;
	}//end notificationManager()

	/**
	 * An activity manager that records every event it publishes.
	 *
	 * @return IActivityManager
	 */
	private function activityManager(): IActivityManager {
		$manager = $this->createMock(originalClassName: IActivityManager::class);
		$manager->method('generateEvent')->willReturnCallback(function (): IEvent {
			$seen  = ['', '', 0];
			$event = $this->createMock(originalClassName: IEvent::class);
			foreach (['setApp', 'setType', 'setAuthor', 'setTimestamp', 'setAffectedUser'] as $method) {
				$event->method($method)->willReturnSelf();
			}

			$event->method('setSubject')->willReturnCallback(function (string $subject) use (&$seen, $event) {
				$seen[0] = $subject;
				return $event;
			});
			$event->method('setObject')->willReturnCallback(function (string $type, int $id) use (&$seen, $event) {
				[$seen[1], $seen[2]] = [$type, $id];
				$this->activities[]  = &$seen;
				return $event;
			});
			return $event;
		});

		return $manager;
	}//end activityManager()

	/**
	 * A ticket object.
	 *
	 * @param array<string, mixed> $data The ticket's data.
	 *
	 * @return ObjectEntity
	 */
	private function ticket(array $data): ObjectEntity {
		$ticket = new ObjectEntity();
		$ticket->setId(42);
		$ticket->setSchema('7');
		$ticket->setObject($data);

		return $ticket;
	}//end ticket()

	/**
	 * A new ticket with an assignee tells the assignee about the ticket and records its creation.
	 *
	 * @return void
	 */
	public function testANewTicketNotifiesItsAssignee(): void {
		$this->listener()->handle(event: new ObjectCreatedEvent(object: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna'])));

		$this->assertSame(expected: [['anna', 'ticket', '42', 'ticket_assigned']], actual: $this->notices);
		$this->assertSame(expected: [['ticket_created', 'ticket', 42]], actual: $this->activities);
	}//end testANewTicketNotifiesItsAssignee()

	/**
	 * A reassigned ticket tells the new assignee and records the assignment.
	 *
	 * @return void
	 */
	public function testAReassignedTicketNotifiesTheNewAssignee(): void {
		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				newObject: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'bob', 'status' => 'new']),
				oldObject: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna', 'status' => 'new'])
			)
		);

		$this->assertSame(expected: [['bob', 'ticket', '42', 'ticket_assigned']], actual: $this->notices);
		$this->assertSame(expected: [['ticket_assigned', 'ticket', 42]], actual: $this->activities);
	}//end testAReassignedTicketNotifiesTheNewAssignee()

	/**
	 * A status change tells the assignee and records the change, both about the ticket.
	 *
	 * @return void
	 */
	public function testAStatusChangeNotifiesTheAssignee(): void {
		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				newObject: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna', 'status' => 'in_progress']),
				oldObject: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna', 'status' => 'new'])
			)
		);

		$this->assertSame(expected: [['anna', 'ticket', '42', 'ticket_status_changed']], actual: $this->notices);
		$this->assertSame(expected: [['ticket_status_changed', 'ticket', 42]], actual: $this->activities);
	}//end testAStatusChangeNotifiesTheAssignee()

	/**
	 * A ticket written by a quiet run tells nobody and records nothing.
	 *
	 * @return void
	 */
	public function testAQuietTicketWriteTellsNobody(): void {
		$listener = $this->listener();
		$ticket   = $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna', 'status' => 'new']);

		$listener->handle(
			event: new class($ticket) extends ObjectCreatedEvent {
				/**
				 * The write ran quietly.
				 *
				 * @return bool
				 */
				public function isQuiet(): bool {
					return true;
				}//end isQuiet()
			}
		);

		$this->assertSame(expected: [], actual: $this->notices);
		$this->assertSame(expected: [], actual: $this->activities);
	}//end testAQuietTicketWriteTellsNobody()

	/**
	 * The retired `request` type is no longer a type the handler acts on.
	 *
	 * @return void
	 */
	public function testTheRetiredRequestTypeTellsNobody(): void {
		$this->listener(entityType: 'request')->handle(
			event: new ObjectCreatedEvent(object: $this->ticket(data: ['title' => 'Lekkage', 'assignee' => 'anna']))
		);

		$this->assertSame(expected: [], actual: $this->notices);
		$this->assertSame(expected: [], actual: $this->activities);
	}//end testTheRetiredRequestTypeTellsNobody()
}//end class
