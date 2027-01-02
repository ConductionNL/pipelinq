<?php

/**
 * Coverage tests for SlaEngineService: policy-loading failure, pause-adjusted
 * deadlines, idempotent pause, target-met skipping, customer-contact lookup
 * failures and the small identity / duration helpers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Service\BusinessHoursCalculator;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\Sla\SlaEscalation;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use OCA\Pipelinq\Service\SlaEngineService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Branch coverage for SlaEngineService.
 */
#[CoversClass(\OCA\Pipelinq\Service\SlaEngineService::class)]
#[UsesClass(\OCA\Pipelinq\Service\HolidayCalendarService::class)]
#[UsesClass(\OCA\Pipelinq\Service\BusinessHoursCalculator::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaEscalation::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaTrackedObject::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class SlaEngineServiceCoverageTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private HolidayCalendarService $holidays;

	/**
	 * Build an engine.
	 *
	 * @param array<string, string> $config   App-config values.
	 * @param array<string, mixed>  $services Container entries (a Throwable is thrown).
	 * @param bool                  $configThrows Whether getValueString throws.
	 *
	 * @return SlaEngineService
	 */
	private function engine(array $config = [], array $services = [], bool $configThrows = false): SlaEngineService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config, $configThrows): string {
				if ($configThrows === true && str_starts_with($key, 'sla_') === true) {
					throw new \RuntimeException('config store down');
				}

				return ($config[$key] ?? $default);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): mixed {
				$entry = ($services[$id] ?? new \RuntimeException('not registered: ' . $id));
				if ($entry instanceof \Throwable) {
					throw $entry;
				}

				return $entry;
			}
		);

		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->holidays = new HolidayCalendarService($appConfig, $this->logger);

		return new SlaEngineService(
			$this->holidays,
			new BusinessHoursCalculator($this->holidays, $appConfig, $this->logger),
			$container,
			$appConfig,
			$this->createMock(INotificationManager::class),
			$this->logger,
			new RegisterResolverService($appConfig),
		);
	}

	/**
	 * Run the private escalation dispatcher for a `customer` SMS step.
	 *
	 * @param SlaEngineService $engine The engine.
	 * @param string           $type   The tracked object type.
	 *
	 * @return array<int, string>
	 */
	private function dispatchCustomerSms(SlaEngineService $engine, string $type): array {
		$method = new ReflectionMethod(SlaEngineService::class, 'dispatchNotification');
		return $method->invokeArgs(
			$engine,
			[
				new SlaEscalation(
					policy: ['name' => 'P'],
					object: new SlaTrackedObject(type: $type, id: 'req-1'),
					step: ['channel' => 'sms', 'notify' => 'customer'],
					level: 1,
				),
			]
		);
	}

	public function testGetHolidayServiceReturnsTheInjectedCalendar(): void {
		$engine = $this->engine();
		$this->assertSame($this->holidays, $engine->getHolidayService());
	}

	public function testResolvePolicyReturnsNullAndLogsWhenPoliciesCannotLoad(): void {
		$engine = $this->engine(configThrows: true);
		$this->logger->expects($this->once())->method('error')->with(
			'SlaEngineService: failed to load active policies',
			['error' => 'config store down']
		);

		$this->assertNull($engine->resolvePolicyForObject('request', 'req-1', []));
	}

	public function testComputeDeadlinesShiftsTheStartByWholePausedMinutes(): void {
		$policy = [
			'holidayCalendar' => 'none',
			'targets'         => [['kind' => 'resolution', 'duration' => 'PT4H', 'calendar' => '24x7']],
		];
		$start  = new DateTimeImmutable('2026-05-15T09:00:00+00:00');

		$paused = $this->engine()->computeDeadlines($policy, $start, ['totalPausedMs' => 90 * 60000 + 59999]);
		$this->assertSame('2026-05-15T07:30:00+00:00', $paused[0]['startedAt']);
		$this->assertSame('2026-05-15T11:30:00+00:00', $paused[0]['dueAt']);

		$tiny = $this->engine()->computeDeadlines($policy, $start, ['totalPausedMs' => 59999]);
		$this->assertSame('2026-05-15T09:00:00+00:00', $tiny[0]['startedAt']);
	}

	public function testPauseTimerIsIdempotentWhileAlreadyPaused(): void {
		$status = ['pausedAt' => '2026-05-15T10:00:00+00:00', 'targets' => []];
		$this->assertSame($status, $this->engine()->pauseTimer($status, new DateTimeImmutable('2026-05-15T11:00:00Z')));
	}

	public function testMarkTargetMetSkipsOtherKindsAndBreachedTargets(): void {
		$status = [
			'targets' => [
				['kind' => 'acknowledgement', 'status' => SlaEngineService::STATUS_ON_TRACK],
				['kind' => 'resolution', 'status' => SlaEngineService::STATUS_BREACHED],
				['kind' => 'resolution', 'status' => SlaEngineService::STATUS_AT_RISK],
			],
		];

		$out = $this->engine()->markTargetMet($status, 'resolution', new DateTimeImmutable('2026-05-15T12:00:00+00:00'));

		$this->assertSame(SlaEngineService::STATUS_ON_TRACK, $out['targets'][0]['status']);
		$this->assertArrayNotHasKey('withAt', $out['targets'][0]);
		$this->assertSame(SlaEngineService::STATUS_BREACHED, $out['targets'][1]['status']);
		$this->assertArrayNotHasKey('withAt', $out['targets'][1]);
		$this->assertSame(SlaEngineService::STATUS_MET, $out['targets'][2]['status']);
		$this->assertSame('2026-05-15T12:00:00+00:00', $out['targets'][2]['withAt']);
		$this->assertSame('2026-05-15T12:00:00+00:00', $out['lastEvaluatedAt']);
	}

	public function testCustomerContactIsUnresolvedWithoutATargetSchema(): void {
		$engine = $this->engine(['register' => 'pipelinq']);
		$this->assertSame(['unresolved:customer'], $this->dispatchCustomerSms($engine, ''));
	}

	public function testCustomerContactIsUnresolvedWhenTheObjectServiceIsMissing(): void {
		$engine = $this->engine(['register' => 'pipelinq']);
		$this->assertSame(['unresolved:customer'], $this->dispatchCustomerSms($engine, 'request'));
	}

	public function testCustomerContactIsUnresolvedAndLoggedWhenTheLookupThrows(): void {
		$store = new class {
			public function find(string $id, mixed $options = null): ?array {
				throw new \RuntimeException('db gone');
			}
		};
		$engine = $this->engine(['register' => 'pipelinq'], ['OCA\OpenRegister\Service\ObjectService' => $store]);
		$this->logger->expects($this->once())->method('warning')->with(
			'SlaEngineService: target object load failed',
			['schema' => 'request', 'id' => 'req-1', 'error' => 'db gone']
		);

		$this->assertSame(['unresolved:customer'], $this->dispatchCustomerSms($engine, 'request'));
	}

	public function testPolicyIdentityPrefersIdThenUuidThenSlug(): void {
		$engine = $this->engine();
		$this->assertSame('p-1', $engine->policyIdentity(['id' => 'p-1', 'uuid' => 'u-1']));
		$this->assertSame('u-1', $engine->policyIdentity(['id' => '', 'uuid' => 'u-1']));
		$this->assertSame('self-slug', $engine->policyIdentity(['uuid' => '', '@self' => ['slug' => 'self-slug'], 'slug' => 's']));
		$this->assertSame('s', $engine->policyIdentity(['slug' => 's']));
		$this->assertSame('', $engine->policyIdentity([]));
	}

	public function testParseDurationOfAnEmptyStringIsZero(): void {
		$interval = $this->engine()->parseDuration('');
		$this->assertSame(0, $interval->h + $interval->i + $interval->s + $interval->d);
	}
}
