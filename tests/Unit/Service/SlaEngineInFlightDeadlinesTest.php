<?php

/**
 * An in-flight request keeps the deadlines captured when it was bound to its
 * SLA policy, after the policy is edited.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Service\BusinessHoursCalculator;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SlaEngineService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Scenario "In-flight requests retain original deadlines".
 */
class SlaEngineInFlightDeadlinesTest extends TestCase {
	/**
	 * The edited policy's shorter resolution does not move a captured dueAt:
	 * evaluation only brings the consumed share and the status up to date.
	 *
	 * @return void
	 */
	public function testAnEditedPolicyDoesNotRecomputeCapturedDeadlines(): void {
		$hours = $this->createMock(BusinessHoursCalculator::class);
		$hours->expects($this->never())->method('addDuration');
		$hours->method('elapsedBusinessMinutes')->willReturnCallback(
			static fn (DateTimeInterface $from, DateTimeInterface $to): int => intdiv($to->getTimestamp() - $from->getTimestamp(), 60)
		);
		$engine = new SlaEngineService(
			$this->createMock(HolidayCalendarService::class),
			$hours,
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(INotificationManager::class),
			$this->createMock(LoggerInterface::class),
			new RegisterResolverService($this->createMock(IAppConfig::class)),
		);

		// Captured at creation from the old P3W resolution target.
		$captured = [
			[
				'type'      => 'resolution',
				'duration'  => 'P3W',
				'calendar'  => '24x7',
				'startedAt' => '2026-03-02T09:00:00+00:00',
				'dueAt'     => '2026-03-23T09:00:00+00:00',
				'status'    => 'on-track',
			],
		];
		// The policy as edited and saved with a justification: P1W.
		$editedPolicy = [
			'targets'       => [['type' => 'resolution', 'duration' => 'P1W', 'calendar' => '24x7']],
			'justification' => 'klant-eis nieuw contract Q3',
		];
		// Two weeks in: past the new P1W window, inside the captured P3W one.
		$now = new DateTimeImmutable('2026-03-16T09:00:00+00:00');

		$result = $engine->evaluateTargets($captured, $editedPolicy, $now);

		$this->assertSame('2026-03-23T09:00:00+00:00', $result[0]['dueAt']);
		$this->assertSame('P3W', $result[0]['duration']);
		$this->assertSame('2026-03-02T09:00:00+00:00', $result[0]['startedAt']);
		$this->assertSame(0.6667, $result[0]['consumedPercentage']);
		$this->assertSame('on-track', $result[0]['status']);
	}//end testAnEditedPolicyDoesNotRecomputeCapturedDeadlines()
}//end class
