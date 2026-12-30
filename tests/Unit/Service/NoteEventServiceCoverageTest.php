<?php

/**
 * NoteEventService: a failure while triggering note events is logged, not thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Service\NoteEventService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\NoteEventService::class)]
class NoteEventServiceCoverageTest extends TestCase {

	/**
	 * Settings that cannot be read stop the trigger with a warning, and nothing is published.
	 *
	 * @return void
	 */
	public function testFailureIsLoggedAndSwallowed(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getSettings')->willThrowException(new RuntimeException('settings broken'));
		$activity = $this->createMock(ActivityService::class);
		$activity->expects($this->never())->method('publishNoteAdded');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Failed to trigger note events',
			['objectType' => 'pipelinq_lead', 'objectId' => 'lead-1', 'exception' => 'settings broken']
		);

		$service = new NoteEventService(
			$this->createMock(NotificationService::class),
			$activity,
			$settings,
			$this->createMock(IUserSession::class),
			$this->createMock(ContainerInterface::class),
			$logger,
		);
		$service->triggerNoteEvents(objectType: 'pipelinq_lead', objectId: 'lead-1');
	}//end testFailureIsLoggedAndSwallowed()
}//end class
