<?php

/**
 * Unit tests for SlaEngineService.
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-policy-resolution-at-object-creation
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-holiday-aware-deadline-calculation
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateInterval;
use DateTimeImmutable;
use OCA\Pipelinq\Service\BusinessHoursCalculator;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use OCA\Pipelinq\Service\Sla\SlaEscalationRun;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SlaEngineService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Coverage for policy resolution, deadline math, pause/resume and
 * escalation chain logic.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SlaEngineServiceTest extends TestCase {
	private SlaEngineService $engine;

	private BusinessHoursCalculator $businessHours;

	/**
	 * Build the engine with real BusinessHoursCalculator and
	 * HolidayCalendarService (the latter is filesystem-backed and
	 * deterministic).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				return $default;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$notifications = $this->createMock(INotificationManager::class);
		$logger = $this->createMock(LoggerInterface::class);

		$holidays = new HolidayCalendarService($appConfig, $logger);
		$this->businessHours = new BusinessHoursCalculator($holidays, $appConfig, $logger);

		$this->engine = new SlaEngineService($holidays,
			$this->businessHours,
			$container,
			$appConfig,
			$notifications,
			$logger,
			new RegisterResolverService($appConfig),
		);
	}//end setUp()

	/**
	 * Engine returns a parsed DateInterval for ISO 8601 durations.
	 *
	 * @return void
	 */
	public function testParseDurationIso(): void {
		$interval = $this->engine->parseDuration('PT4H');
		$this->assertEquals(4, $interval->h);
	}//end testParseDurationIso()

	/**
	 * Engine falls back to PT0S on invalid duration strings.
	 *
	 * @return void
	 */
	public function testParseDurationFallback(): void {
		$interval = $this->engine->parseDuration('not-iso');
		$this->assertEquals(0, $interval->h);
		$this->assertEquals(0, $interval->d);
	}//end testParseDurationFallback()

	/**
	 * Initial deadlines are computed and stored on slaStatus.
	 *
	 * @return void
	 */
	public function testInitialiseStatusAddsTargets(): void {
		$policy = [
			'id' => 'p1',
			'name' => 'Test policy',
			'targets' => [
				['kind' => 'acknowledgement', 'duration' => 'PT2H', 'calendar' => '24x7'],
				['kind' => 'resolution',      'duration' => 'P1D',  'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
		];

		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-05-15T09:00:00Z'));
		$this->assertSame('p1', $status['policyId']);
		$this->assertCount(2, $status['targets']);
		$this->assertSame(SlaEngineService::STATUS_ON_TRACK, $status['targets'][0]['status']);
		$this->assertSame(0, $status['currentEscalationLevel']);
	}//end testInitialiseStatusAddsTargets()

	/**
	 * Pause sets pausedAt and resume clears it.
	 *
	 * @return void
	 */
	public function testPauseResumeRoundtrip(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [
				['kind' => 'resolution', 'duration' => 'PT4H', 'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
		];

		$start = new DateTimeImmutable('2026-05-15T09:00:00Z');
		$status = $this->engine->initialiseStatus($policy, $start);

		$paused = $this->engine->pauseTimer($status, new DateTimeImmutable('2026-05-15T10:00:00Z'));
		$this->assertNotNull($paused['pausedAt']);

		$resumed = $this->engine->resumeTimer($paused, $policy, new DateTimeImmutable('2026-05-15T11:00:00Z'));
		$this->assertNull($resumed['pausedAt']);
		// 1 hour pause should have shifted dueAt by +1h.
		$original = new DateTimeImmutable($status['targets'][0]['dueAt']);
		$shifted = new DateTimeImmutable($resumed['targets'][0]['dueAt']);
		$this->assertSame(3600, ($shifted->getTimestamp() - $original->getTimestamp()));
	}//end testPauseResumeRoundtrip()

	/**
	 * Entering a pause status stamps pausedAt and lastEvaluatedAt with the current time
	 * and leaves every target's dueAt alone.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-timer-paused-on-entering-pause-condition-status
	 *
	 * @return void
	 */
	public function testPausingStampsTheTimeAndKeepsTheDeadlines(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [['kind' => 'resolution', 'duration' => 'PT4H', 'calendar' => '24x7']],
			'holidayCalendar' => 'none',
		];
		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-05-15T09:00:00Z'));

		$paused = $this->engine->pauseTimer($status, new DateTimeImmutable('2026-05-15T12:00:00Z'));

		$this->assertSame('2026-05-15 12:00', (new DateTimeImmutable($paused['pausedAt']))->format('Y-m-d H:i'));
		$this->assertSame($paused['pausedAt'], $paused['lastEvaluatedAt']);
		$this->assertSame($status['targets'][0]['dueAt'], $paused['targets'][0]['dueAt']);
	}//end testPausingStampsTheTimeAndKeepsTheDeadlines()

	/**
	 * Resuming after two hours clears pausedAt, adds 7200000 ms to totalPausedMs and
	 * moves each deadline out by the two hours.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-timer-resumed-and-deadline-extended
	 *
	 * @return void
	 */
	public function testResumingAfterTwoHoursExtendsTheDeadlineByTwoHours(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [['kind' => 'resolution', 'duration' => 'PT8H', 'calendar' => '24x7']],
			'holidayCalendar' => 'none',
		];
		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-05-15T09:00:00Z'));
		$paused = $this->engine->pauseTimer($status, new DateTimeImmutable('2026-05-15T12:00:00Z'));

		$resumed = $this->engine->resumeTimer($paused, $policy, new DateTimeImmutable('2026-05-15T14:00:00Z'));

		$this->assertNull($resumed['pausedAt']);
		$this->assertSame(7200000, (int)$resumed['totalPausedMs']);
		$this->assertSame('2026-05-15 19:00', (new DateTimeImmutable($resumed['targets'][0]['dueAt']))->format('Y-m-d H:i'));
	}//end testResumingAfterTwoHoursExtendsTheDeadlineByTwoHours()

	/**
	 * A business-hours pause from 12:00 to 14:00 adds two hours to the paused
	 * total and moves a 4-business-hour acknowledgement from 13:00 to 15:00.
	 *
	 * 2026-11-09 is a Monday (not a holiday); the window is 09:00-17:00.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function testABusinessHoursPauseExtendsTheDeadlineByThePausedHours(): void {
		$policy = [
			'id'              => 'p-ack',
			'targets'         => [
				['kind' => 'acknowledgement', 'duration' => 'PT4H', 'calendar' => 'business-hours'],
			],
			'holidayCalendar' => 'nl-feestdagen-rijksoverheid',
		];

		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-11-09T09:00:00Z'));
		$this->assertSame('2026-11-09 13:00', (new DateTimeImmutable($status['targets'][0]['dueAt']))->format('Y-m-d H:i'));

		$paused = $this->engine->pauseTimer($status, new DateTimeImmutable('2026-11-09T12:00:00Z'));
		$this->assertSame('2026-11-09 12:00', (new DateTimeImmutable($paused['pausedAt']))->format('Y-m-d H:i'));

		$resumed = $this->engine->resumeTimer($paused, $policy, new DateTimeImmutable('2026-11-09T14:00:00Z'));
		$this->assertNull($resumed['pausedAt']);
		$this->assertSame(2 * 3600 * 1000, (int)$resumed['totalPausedMs']);
		$this->assertSame('2026-11-09 15:00', (new DateTimeImmutable($resumed['targets'][0]['dueAt']))->format('Y-m-d H:i'));
	}//end testABusinessHoursPauseExtendsTheDeadlineByThePausedHours()

	/**
	 * evaluateTargets flips status from on-track to at-risk (>=80%) and
	 * breached (>=100%).
	 *
	 * @return void
	 */
	public function testEvaluateTargetsFlipsStatus(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [
				['kind' => 'resolution', 'duration' => 'PT10H', 'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
		];

		$start = new DateTimeImmutable('2026-05-15T00:00:00Z');
		$status = $this->engine->initialiseStatus($policy, $start);

		$atRisk = $this->engine->evaluateTargets($status['targets'], $policy, new DateTimeImmutable('2026-05-15T08:30:00Z'));
		$this->assertSame(SlaEngineService::STATUS_AT_RISK, $atRisk[0]['status']);

		$breached = $this->engine->evaluateTargets($status['targets'], $policy, new DateTimeImmutable('2026-05-15T11:00:00Z'));
		$this->assertSame(SlaEngineService::STATUS_BREACHED, $breached[0]['status']);

		$onTrack = $this->engine->evaluateTargets($status['targets'], $policy, new DateTimeImmutable('2026-05-15T01:00:00Z'));
		$this->assertSame(SlaEngineService::STATUS_ON_TRACK, $onTrack[0]['status']);
	}//end testEvaluateTargetsFlipsStatus()

	/**
	 * A request keeps the deadline it was given when its policy is later edited to a shorter target.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-in-flight-requests-retain-original-deadlines
	 */
	public function testAnInFlightRequestKeepsItsOriginalDeadlineWhenThePolicyIsEdited(): void {
		$start = new DateTimeImmutable('2026-05-04T00:00:00Z');
		$original = ['id' => 'p1', 'targets' => [['kind' => 'resolution', 'duration' => 'P3W', 'calendar' => '24x7']], 'holidayCalendar' => 'none'];
		$edited = ['id' => 'p1', 'targets' => [['kind' => 'resolution', 'duration' => 'P1W', 'calendar' => '24x7']], 'holidayCalendar' => 'none'];

		$status = $this->engine->initialiseStatus($original, $start);
		$dueAt = $status['targets'][0]['dueAt'];
		$this->assertSame('2026-05-25', substr($dueAt, 0, 10), 'the deadline is three weeks out');

		$later = $this->engine->evaluateTargets($status['targets'], $edited, new DateTimeImmutable('2026-05-06T00:00:00Z'));

		$this->assertSame($dueAt, $later[0]['dueAt'], 'evaluating against the edited policy does not recompute the deadline');
		$this->assertSame('P3W', $later[0]['duration']);
		$newRequest = $this->engine->initialiseStatus($edited, $start);
		$this->assertSame('2026-05-11', substr($newRequest['targets'][0]['dueAt'], 0, 10), 'a new request gets the shorter deadline');
	}//end testAnInFlightRequestKeepsItsOriginalDeadlineWhenThePolicyIsEdited()

	/**
	 * markTargetMet flips matching kinds to STATUS_MET (unless breached).
	 *
	 * @return void
	 */
	public function testMarkTargetMet(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [
				['kind' => 'resolution', 'duration' => 'PT4H', 'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
		];

		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-05-15T09:00:00Z'));
		$after = $this->engine->markTargetMet($status, 'resolution', new DateTimeImmutable('2026-05-15T10:00:00Z'));
		$this->assertSame(SlaEngineService::STATUS_MET, $after['targets'][0]['status']);
		$this->assertNotEmpty($after['targets'][0]['withAt']);
	}//end testMarkTargetMet()

	/**
	 * Escalation idempotency: re-running with the same alreadyFired
	 * level returns no new event IDs.
	 *
	 * @return void
	 */
	public function testEscalationIdempotent(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [
				['kind' => 'resolution', 'duration' => 'PT2H', 'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
			'escalationChain' => [
				['triggerAt' => 0.8, 'notify' => 'assignee', 'channel' => 'nextcloud-notification'],
			],
		];

		$start = new DateTimeImmutable('2026-05-15T09:00:00Z');
		$status = $this->engine->initialiseStatus($policy, $start);

		// Force consumption past 80% to trigger.
		$status['targets'] = $this->engine->evaluateTargets($status['targets'],
			$policy,
			new DateTimeImmutable('2026-05-15T10:45:00Z')
		);

		$result = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $status['targets'], alreadyFired: 0));
		// Level advances from 0 to 1; whether the audit write returns a UUID
		// depends on OR being available (not in unit tests). Level must change.
		$this->assertSame(1, $result['level']);

		// Re-fire with alreadyFired = 1 → no advance.
		$second = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $status['targets'], alreadyFired: 1));
		$this->assertSame(1, $second['level']);
		$this->assertSame([], $second['eventIds']);
	}//end testEscalationIdempotent()

	/**
	 * Two steps fire in order: step 1 at 80% moves the level to 1, step 2 at 100% moves it to 2,
	 * and the earlier step does not fire again.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-multiple-escalation-steps-fire-in-order
	 *
	 * @return void
	 */
	public function testTwoEscalationStepsFireInOrderAndOnlyOnce(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [['kind' => 'resolution', 'duration' => 'PT10H', 'calendar' => '24x7']],
			'holidayCalendar' => 'none',
			'escalationChain' => [
				['triggerAt' => 0.8, 'notify' => 'team-lead', 'channel' => 'nextcloud-notification'],
				['triggerAt' => 1.0, 'notify' => 'manager', 'channel' => 'nextcloud-notification'],
			],
		];
		$status = $this->engine->initialiseStatus($policy, new DateTimeImmutable('2026-05-15T00:00:00Z'));

		// 85% of ten hours: only step 1 is due.
		$atEighty = $this->engine->evaluateTargets($status['targets'], $policy, new DateTimeImmutable('2026-05-15T08:30:00Z'));
		$first = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $atEighty, alreadyFired: 0));
		$this->assertSame(1, $first['level']);

		// Re-sweeping at the same point does not fire step 1 again.
		$again = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $atEighty, alreadyFired: 1));
		$this->assertSame(1, $again['level']);
		$this->assertSame([], $again['eventIds']);

		// Past 100%: step 2 is due, and the level moves on to 2.
		$atHundred = $this->engine->evaluateTargets($status['targets'], $policy, new DateTimeImmutable('2026-05-15T10:30:00Z'));
		$second = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $atHundred, alreadyFired: 1));
		$this->assertSame(2, $second['level']);
	}//end testTwoEscalationStepsFireInOrderAndOnlyOnce()

	/**
	 * No escalation fires when consumption is below the first trigger.
	 *
	 * @return void
	 */
	public function testNoEscalationBelowTrigger(): void {
		$policy = [
			'id' => 'p1',
			'targets' => [
				['kind' => 'resolution', 'duration' => 'PT4H', 'calendar' => '24x7'],
			],
			'holidayCalendar' => 'none',
			'escalationChain' => [
				['triggerAt' => 0.8, 'notify' => 'assignee', 'channel' => 'nextcloud-notification'],
			],
		];

		$start = new DateTimeImmutable('2026-05-15T09:00:00Z');
		$status = $this->engine->initialiseStatus($policy, $start);

		// Only 1 hour elapsed of a 4-hour target = 25% consumption.
		$status['targets'] = $this->engine->evaluateTargets($status['targets'],
			$policy,
			new DateTimeImmutable('2026-05-15T10:00:00Z')
		);

		$result = $this->engine->executeEscalations($policy, new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'object-1'), targets: $status['targets'], alreadyFired: 0));
		$this->assertSame(0, $result['level']);
		$this->assertSame([], $result['eventIds']);
	}//end testNoEscalationBelowTrigger()

	/**
	 * policyIdentity prefers `id`, falls back to slug.
	 *
	 * @return void
	 */
	public function testPolicyIdentityFallback(): void {
		$this->assertSame('uuid-1', $this->engine->policyIdentity(['id' => 'uuid-1']));
		$this->assertSame('slug-1', $this->engine->policyIdentity(['@self' => ['slug' => 'slug-1']]));
		$this->assertSame('', $this->engine->policyIdentity([]));
	}//end testPolicyIdentityFallback()
}//end class
