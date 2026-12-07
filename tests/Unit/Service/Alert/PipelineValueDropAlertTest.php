<?php

/**
 * Unit tests for PipelineValueDropAlert.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Alert
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Alert;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Alert\OpenPipelineValue;
use OCA\Pipelinq\Service\Alert\PipelineValueDropAlert;
use OCA\Pipelinq\Service\NotificationService;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A drop of the threshold or more since yesterday notifies every admin once
 * a day; less, no threshold or no value from yesterday notifies nobody.
 *
 * @covers \OCA\Pipelinq\Service\Alert\PipelineValueDropAlert
 */
class PipelineValueDropAlertTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	/**
	 * Notifications sent: [userId, subject, parameters].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $sent = [];

	/**
	 * The value the reader answers.
	 *
	 * @var float
	 */
	private float $current = 0.0;

	/**
	 * How often the value was read.
	 *
	 * @var int
	 */
	private int $reads = 0;

	/**
	 * Build the alert over an in-memory config, two admins and a fake reader.
	 *
	 * @return PipelineValueDropAlert
	 */
	private function alert(): PipelineValueDropAlert {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$reader = $this->createMock(OpenPipelineValue::class);
		$reader->method('total')->willReturnCallback(
			function (): float {
				$this->reads++;
				return $this->current;
			}
		);

		$notifications = $this->createMock(NotificationService::class);
		$notifications->method('sendNotification')->willReturnCallback(
			function (string $userId, string $subject, array $parameters): void {
				$this->sent[] = [$userId, $subject, $parameters];
			}
		);

		$users = [];
		foreach (['admin', 'beheer'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($users);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn($group);

		return new PipelineValueDropAlert(
			pipelineValue: $reader,
			appConfig: $appConfig,
			notificationService: $notifications,
			groupManager: $groups,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end alert()

	/**
	 * Empty is off; whole numbers from 1 to 100 are thresholds; the rest is refused.
	 *
	 * @return void
	 */
	public function testThresholdValidation(): void {
		foreach (['', ' ', '1', '20', '100'] as $valid) {
			$this->assertTrue(PipelineValueDropAlert::isValidThreshold(value: $valid), $valid);
		}

		foreach (['0', '101', '-5', '2.5', 'twenty'] as $invalid) {
			$this->assertFalse(PipelineValueDropAlert::isValidThreshold(value: $invalid), $invalid);
		}
	}//end testThresholdValidation()

	/**
	 * The drop is rounded to whole percent; a rise or a zero start is no drop.
	 *
	 * @return void
	 */
	public function testDropPercent(): void {
		$this->assertSame(24, PipelineValueDropAlert::dropPercent(previous: 500000, current: 380000));
		$this->assertSame(23, PipelineValueDropAlert::dropPercent(previous: 412000, current: 317000));
		$this->assertSame(0, PipelineValueDropAlert::dropPercent(previous: 100, current: 120));
		$this->assertSame(0, PipelineValueDropAlert::dropPercent(previous: 0, current: 10));
	}//end testDropPercent()

	/**
	 * Spec scenario: threshold 20%, value 500,000 to 380,000: every admin is
	 * told, with the percentage and both values, and today's value is kept.
	 *
	 * @return void
	 */
	public function testADropOverTheThresholdNotifiesEveryAdmin(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$this->current = 380000.0;

		$this->assertTrue($this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));

		$this->assertSame(
			[
				['admin', 'pipeline_value_drop', ['percent' => 24, 'from' => 500000, 'to' => 380000]],
				['beheer', 'pipeline_value_drop', ['percent' => 24, 'from' => 500000, 'to' => 380000]],
			],
			$this->sent
		);
		$this->assertSame('{"date":"2026-12-07","value":380000}', $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);
	}//end testADropOverTheThresholdNotifiesEveryAdmin()

	/**
	 * A smaller drop than the threshold notifies nobody, but keeps today's value.
	 *
	 * @return void
	 */
	public function testASmallerDropNotifiesNobody(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '30';
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$this->current = 380000.0;

		$this->assertFalse($this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame([], $this->sent);
		$this->assertSame('{"date":"2026-12-07","value":380000}', $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);
	}//end testASmallerDropNotifiesNobody()

	/**
	 * Without a threshold nothing is read, kept or sent.
	 *
	 * @return void
	 */
	public function testNoThresholdDoesNothing(): void {
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$this->current = 1.0;

		$this->assertFalse($this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame(0, $this->reads);
		$this->assertSame([], $this->sent);
	}//end testNoThresholdDoesNothing()

	/**
	 * The check acts once a day: a second run the same day reads nothing.
	 *
	 * @return void
	 */
	public function testASecondRunTheSameDayDoesNothing(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$this->current = 380000.0;
		$alert = $this->alert();

		$alert->check(today: new DateTimeImmutable('2026-12-07 07:00'));
		$this->assertFalse($alert->check(today: new DateTimeImmutable('2026-12-07 08:00')));
		$this->assertSame(1, $this->reads);
		$this->assertCount(2, $this->sent);
	}//end testASecondRunTheSameDayDoesNothing()

	/**
	 * The first day (no value kept) and a value older than yesterday only keep today's value.
	 *
	 * @return void
	 */
	public function testWithoutYesterdaysValueOnlyTodayIsKept(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->current = 100.0;

		$this->assertFalse($this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame('{"date":"2026-12-07","value":100}', $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);

		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-01","value":500000}';
		$this->assertFalse($this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame([], $this->sent);
	}//end testWithoutYesterdaysValueOnlyTodayIsKept()

	/**
	 * When the value cannot be read, nothing is kept and nobody is told.
	 *
	 * @return void
	 */
	public function testAnUnreadableValueKeepsNothing(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$reader = $this->createMock(OpenPipelineValue::class);
		$reader->method('total')->willThrowException(new \RuntimeException('OpenRegister down'));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->expects($this->never())->method('setValueString');
		$notifications = $this->createMock(NotificationService::class);
		$notifications->expects($this->never())->method('sendNotification');

		$alert = new PipelineValueDropAlert(
			pipelineValue: $reader,
			appConfig: $appConfig,
			notificationService: $notifications,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertFalse($alert->check(today: new DateTimeImmutable('2026-12-07 07:00')));
	}//end testAnUnreadableValueKeepsNothing()
}//end class
