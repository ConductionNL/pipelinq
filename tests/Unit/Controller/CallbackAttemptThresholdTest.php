<?php

/**
 * Unit tests for logging a callback attempt end to end through the controller
 * and the real CallbackService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use DateTime;
use OCA\Pipelinq\Controller\CallbackController;
use OCA\Pipelinq\Service\CallbackService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\ScheduledTaskService;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The attempt entry's shape and the threshold flag in the API answer.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
 */
class CallbackAttemptThresholdTest extends TestCase {

	/**
	 * Build the controller around the real CallbackService.
	 *
	 * @param array<string, mixed> $task The stored task.
	 *
	 * @return CallbackController
	 */
	private function controller(array $task): CallbackController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('agent-7');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['result', '', 'geen_gehoor'],
				['notes', '', 'Derde poging'],
			]
		);

		$tasks = $this->createMock(originalClassName: ScheduledTaskService::class);
		$tasks->method('getScheduledTask')->willReturn($task);
		$tasks->method('updateScheduledTask')->willReturnArgument(1);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$service = new CallbackService(
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		return new CallbackController(
			request: $request,
			callbackService: $service,
			notificationService: $this->createMock(originalClassName: NotificationService::class),
			scheduledTaskService: $tasks,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $session,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end controller()

	/**
	 * The appended attempt carries an ISO 8601 timestamp, the result, the notes
	 * and the acting agent, and earlier entries are kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
	 */
	public function testAnAttemptIsAppendedWithItsFourKeys(): void {
		$service = new CallbackService(
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $this->controllerSession(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$before = ['subject' => 'Bel terug', 'attempts' => [['result' => 'bereikt']]];

		$after = $service->addAttempt($before, 'niet_bereikbaar', 'Voicemail');

		$this->assertSame(expected: 'Bel terug', actual: $after['subject']);
		$this->assertCount(expectedCount: 2, haystack: $after['attempts']);
		$entry = $after['attempts'][1];
		$this->assertSame(expected: ['timestamp', 'result', 'notes', 'agentUserId'], actual: array_keys($entry));
		$this->assertSame(expected: ['niet_bereikbaar', 'Voicemail', 'agent-7'], actual: [$entry['result'], $entry['notes'], $entry['agentUserId']]);
		$parsed = DateTime::createFromFormat(format: DateTime::ATOM, datetime: $entry['timestamp']);
		$this->assertNotFalse(condition: $parsed);
		$this->assertSame(expected: $entry['timestamp'], actual: $parsed->format(DateTime::ATOM));
	}//end testAnAttemptIsAppendedWithItsFourKeys()

	/**
	 * A third unsuccessful attempt makes the service report the threshold and
	 * the API answer carry suggestClose: true; two do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-callback-service
	 */
	public function testTheThirdUnsuccessfulAttemptSuggestsClosing(): void {
		$twoFailed = [
			'id'             => 't-1',
			'status'         => 'in_progress',
			'assigneeUserId' => 'agent-7',
			'attempts'       => [['result' => 'niet_bereikbaar'], ['result' => 'niet_bereikt']],
		];

		$response = $this->controller(task: $twoFailed)->attempt('t-1');
		$data = $response->getData();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertTrue(condition: $data['suggestClose']);
		$this->assertSame(expected: 3, actual: $data['attemptCount']);
		$this->assertSame(expected: 'geen_gehoor', actual: $data['task']['attempts'][2]['result']);

		$oneFailed = $twoFailed;
		$oneFailed['attempts'] = [['result' => 'niet_bereikbaar'], ['result' => 'bereikt']];
		$this->assertFalse(condition: $this->controller(task: $oneFailed)->attempt('t-1')->getData()['suggestClose']);
	}//end testTheThirdUnsuccessfulAttemptSuggestsClosing()

	/**
	 * A session whose user is agent-7.
	 *
	 * @return IUserSession
	 */
	private function controllerSession(): IUserSession {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('agent-7');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end controllerSession()
}//end class
