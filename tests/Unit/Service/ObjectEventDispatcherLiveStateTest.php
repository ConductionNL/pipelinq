<?php

/**
 * Domain event dispatch runs its documented operations and follows its input.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ObjectEventDispatcher;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios "Documented operations are available for domain event dispatch" and
 * "Results reflect live state for domain event dispatch".
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
class ObjectEventDispatcherLiveStateTest extends TestCase {
	/**
	 * Mock notification service.
	 *
	 * @var NotificationService
	 */
	private NotificationService $notifyService;

	/**
	 * Mock activity service.
	 *
	 * @var ActivityService
	 */
	private ActivityService $activityService;

	/**
	 * The dispatcher under test.
	 *
	 * @var ObjectEventDispatcher
	 */
	private ObjectEventDispatcher $dispatcher;

	/**
	 * Build the dispatcher with a signed-in user.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->notifyService   = $this->createMock(NotificationService::class);
		$this->activityService = $this->createMock(ActivityService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->dispatcher = new ObjectEventDispatcher($this->notifyService, $this->activityService, $session);
	}//end setUp()

	/**
	 * Every documented operation runs and reaches the activity service.
	 *
	 * @return void
	 */
	public function testEveryDocumentedOperationExecutes(): void {
		$this->activityService->expects($this->once())->method('publishCreated');
		$this->activityService->expects($this->once())->method('publishAssigned');
		$this->activityService->expects($this->once())->method('publishDealWon');
		$this->activityService->expects($this->once())->method('publishDealLost');

		$this->dispatcher->dispatchCreated('lead', 'Deal', '1', 'jeroen');
		$this->dispatcher->dispatchAssigneeChange('lead', 'Deal', '1', 'jeroen');
		$this->dispatcher->dispatchDealWon('Deal', '500', '1', 'jeroen');
		$this->dispatcher->dispatchDealLost('Deal', '1', 'jeroen');
	}//end testEveryDocumentedOperationExecutes()

	/**
	 * A reassignment tells the new assignee, by the data it was given.
	 *
	 * @return void
	 */
	public function testAssigneeChangeFollowsTheGivenAssigneeAndObject(): void {
		$told = [];
		$this->notifyService->method('notifyAssignment')->willReturnCallback(
			function (string $entityType, string $title, string $assigneeUserId, string $objectId, string $author) use (&$told): void {
				$told[] = [$entityType, $title, $assigneeUserId, $objectId, $author];
			}
		);

		$this->dispatcher->dispatchAssigneeChange('lead', 'Renewal', '11', 'jeroen');
		$this->dispatcher->dispatchAssigneeChange('request', 'Printer', '12', 'mila');

		$this->assertSame(
			[
				['lead', 'Renewal', 'jeroen', '11', 'sanne'],
				['request', 'Printer', 'mila', '12', 'sanne'],
			],
			$told
		);
	}//end testAssigneeChangeFollowsTheGivenAssigneeAndObject()

	/**
	 * A won deal's notification carries the deal's own title and value.
	 *
	 * @return void
	 */
	public function testDealWonNotificationCarriesTheDealData(): void {
		$calls = [];
		$this->notifyService->method('sendNotification')->willReturnCallback(
			function (string $userId, string $subject, array $parameters, string $objectType, string $objectId) use (&$calls): void {
				$calls[] = [$userId, $subject, $parameters, $objectId];
			}
		);

		$this->dispatcher->dispatchDealWon('Big deal', '1200', '5', 'jeroen');
		$this->dispatcher->dispatchDealWon('Small deal', '30', '6', 'mila');

		$this->assertSame(['jeroen', 'lead_won', ['title' => 'Big deal', 'value' => '1200', 'author' => 'sanne'], '5'], $calls[0]);
		$this->assertSame(['mila', 'lead_won', ['title' => 'Small deal', 'value' => '30', 'author' => 'sanne'], '6'], $calls[1]);
	}//end testDealWonNotificationCarriesTheDealData()

	/**
	 * A lost deal notifies its assignee only, and nobody when it has none.
	 *
	 * @return void
	 */
	public function testDealLostNotifiesOnlyWhenThereIsAnAssignee(): void {
		$subjects = [];
		$this->notifyService->method('sendNotification')->willReturnCallback(
			function (string $userId, string $subject) use (&$subjects): void {
				$subjects[] = [$userId, $subject];
			}
		);

		$this->dispatcher->dispatchDealLost('Deal', '7', 'jeroen');
		$this->dispatcher->dispatchDealLost('Deal', '8', '');

		$this->assertSame([['jeroen', 'lead_lost']], $subjects);
	}//end testDealLostNotifiesOnlyWhenThereIsAnAssignee()
}//end class
