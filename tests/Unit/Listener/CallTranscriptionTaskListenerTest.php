<?php

/**
 * Unit tests for CallTranscriptionTaskListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/contact-moments-call-review/specs/call-review/spec.md#requirement-a-recorded-call-is-transcribed-and-summarised-req-crv-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\CallTranscriptionTaskListener;
use OCA\Pipelinq\Service\CallTranscriptionService;
use OCP\EventDispatcher\Event;
use OCP\TaskProcessing\Events\TaskFailedEvent;
use OCP\TaskProcessing\Events\TaskSuccessfulEvent;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\AudioToText;
use PHPUnit\Framework\TestCase;

/**
 * Finished tasks reach the service; other events do not.
 */
class CallTranscriptionTaskListenerTest extends TestCase {

	/**
	 * Both outcomes are handed over.
	 *
	 * @return void
	 */
	public function testSuccessfulAndFailedTasksReachTheService(): void {
		$task    = new Task(AudioToText::ID, ['input' => 42], 'pipelinq', 'pieter', 'pipelinq-call-transcript:cm-1:42');
		$service = $this->createMock(CallTranscriptionService::class);
		$service->expects($this->exactly(2))->method('complete')->with($task);

		$listener = new CallTranscriptionTaskListener($service);
		$listener->handle(new TaskSuccessfulEvent($task));
		$listener->handle(new TaskFailedEvent($task, 'provider crashed'));
	}//end testSuccessfulAndFailedTasksReachTheService()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$service = $this->createMock(CallTranscriptionService::class);
		$service->expects($this->never())->method('complete');

		(new CallTranscriptionTaskListener($service))->handle(new Event());
	}//end testOtherEventsAreIgnored()
}//end class
