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
use OCA\Pipelinq\Service\Alert\PipelineValueDropNotice;
use OCA\Pipelinq\Service\NotificationService;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A drop of the threshold or more since yesterday notifies every admin once
 * a day; less, no threshold or no value from yesterday notifies nobody.
 */
#[CoversClass(\OCA\Pipelinq\Service\Alert\PipelineValueDropAlert::class)]
#[CoversClass(\OCA\Pipelinq\Service\Alert\PipelineValueDropNotice::class)]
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
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			callback: function (string $app, string $key, string $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$reader = $this->createMock(originalClassName: OpenPipelineValue::class);
		$reader->method('total')->willReturnCallback(
			callback: function (): float {
				$this->reads++;
				return $this->current;
			}
		);

		$notifications = $this->createMock(originalClassName: NotificationService::class);
		$notifications->method('sendNotification')->willReturnCallback(
			callback: function (string $userId, string $subject, array $parameters): void {
				$this->sent[] = [$userId, $subject, $parameters];
			}
		);

		$users = [];
		foreach (['admin', 'beheer'] as $uid) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[] = $user;
		}

		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getUsers')->willReturn($users);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn($group);

		return new PipelineValueDropAlert(
			pipelineValue: $reader,
			appConfig: $appConfig,
			notice: new PipelineValueDropNotice(notificationService: $notifications, groupManager: $groups),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end alert()

	/**
	 * Empty is off; whole numbers from 1 to 100 are thresholds; the rest is refused.
	 *
	 * @return void
	 */
	public function testThresholdValidation(): void {
		foreach (['', ' ', '1', '20', '100'] as $valid) {
			$this->assertTrue(condition: PipelineValueDropAlert::isValidThreshold(value: $valid), message: $valid);
		}

		foreach (['0', '101', '-5', '2.5', 'twenty'] as $invalid) {
			$this->assertFalse(condition: PipelineValueDropAlert::isValidThreshold(value: $invalid), message: $invalid);
		}
	}//end testThresholdValidation()

	/**
	 * The drop is rounded to whole percent; a rise or a zero start is no drop.
	 *
	 * @return void
	 */
	public function testDropPercent(): void {
		$this->assertSame(expected: 24, actual: PipelineValueDropAlert::dropPercent(previous: 500000, current: 380000));
		$this->assertSame(expected: 23, actual: PipelineValueDropAlert::dropPercent(previous: 412000, current: 317000));
		$this->assertSame(expected: 0, actual: PipelineValueDropAlert::dropPercent(previous: 100, current: 120));
		$this->assertSame(expected: 0, actual: PipelineValueDropAlert::dropPercent(previous: 0, current: 10));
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

		$this->assertTrue(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));

		$this->assertSame(
			expected: [
				['admin', 'pipeline_value_drop', ['percent' => 24, 'from' => 500000, 'to' => 380000]],
				['beheer', 'pipeline_value_drop', ['percent' => 24, 'from' => 500000, 'to' => 380000]],
			],
			actual: $this->sent
		);
		$this->assertSame(expected: '{"date":"2026-12-07","value":380000}', actual: $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);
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

		$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame(expected: [], actual: $this->sent);
		$this->assertSame(expected: '{"date":"2026-12-07","value":380000}', actual: $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);
	}//end testASmallerDropNotifiesNobody()

	/**
	 * A stored threshold that is no valid threshold (0, or not a number) counts as none.
	 *
	 * @return void
	 */
	public function testAnInvalidStoredThresholdDoesNothing(): void {
		foreach (['0', 'abc'] as $threshold) {
			$this->store[PipelineValueDropAlert::CONFIG_KEY] = $threshold;
			$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
			$this->current = 1.0;

			$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')), message: $threshold);
			$this->assertSame(expected: 0, actual: $this->reads, message: $threshold);
			$this->assertSame(expected: [], actual: $this->sent, message: $threshold);
		}
	}//end testAnInvalidStoredThresholdDoesNothing()

	/**
	 * Without a threshold nothing is read, kept or sent.
	 *
	 * @return void
	 */
	public function testNoThresholdDoesNothing(): void {
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$this->current = 1.0;

		$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame(expected: 0, actual: $this->reads);
		$this->assertSame(expected: [], actual: $this->sent);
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
		$this->assertFalse(condition: $alert->check(today: new DateTimeImmutable('2026-12-07 08:00')));
		$this->assertSame(expected: 1, actual: $this->reads);
		$this->assertCount(expectedCount: 2, haystack: $this->sent);
	}//end testASecondRunTheSameDayDoesNothing()

	/**
	 * The first day (no value kept) and a value older than yesterday only keep today's value.
	 *
	 * @return void
	 */
	public function testWithoutYesterdaysValueOnlyTodayIsKept(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->current = 100.0;

		$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame(expected: '{"date":"2026-12-07","value":100}', actual: $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);

		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-01","value":500000}';
		$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testWithoutYesterdaysValueOnlyTodayIsKept()

	/**
	 * A kept value that cannot be read counts as none: nobody is told and today's value replaces it.
	 *
	 * @return void
	 */
	public function testAnUnreadableKeptValueCountsAsNone(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->current = 100.0;

		foreach (['not json', '{"date":"2026-12-06","value":"lots"}', '{"date":20261206,"value":500000}'] as $kept) {
			$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = $kept;
			$this->assertFalse(condition: $this->alert()->check(today: new DateTimeImmutable('2026-12-07 07:00')));
			$this->assertSame(expected: '{"date":"2026-12-07","value":100}', actual: $this->store[PipelineValueDropAlert::SNAPSHOT_KEY]);
		}

		$this->assertSame(expected: [], actual: $this->sent);
	}//end testAnUnreadableKeptValueCountsAsNone()

	/**
	 * When the value cannot be read, nothing is kept and nobody is told.
	 *
	 * @return void
	 */
	public function testAnUnreadableValueKeepsNothing(): void {
		$this->store[PipelineValueDropAlert::CONFIG_KEY] = '20';
		$this->store[PipelineValueDropAlert::SNAPSHOT_KEY] = '{"date":"2026-12-06","value":500000}';
		$reader = $this->createMock(originalClassName: OpenPipelineValue::class);
		$reader->method('total')->willThrowException(new \RuntimeException('OpenRegister down'));
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->expects($this->never())->method('setValueString');
		$notifications = $this->createMock(originalClassName: NotificationService::class);
		$notifications->expects($this->never())->method('sendNotification');

		$alert = new PipelineValueDropAlert(
			pipelineValue: $reader,
			appConfig: $appConfig,
			notice: new PipelineValueDropNotice(notificationService: $notifications, groupManager: $this->createMock(originalClassName: IGroupManager::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertFalse(condition: $alert->check(today: new DateTimeImmutable('2026-12-07 07:00')));
	}//end testAnUnreadableValueKeepsNothing()

	/**
	 * Without an admin group the notice reaches nobody.
	 *
	 * @return void
	 */
	public function testWithoutAnAdminGroupNobodyIsNotified(): void {
		$notifications = $this->createMock(originalClassName: NotificationService::class);
		$notifications->expects($this->never())->method('sendNotification');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->willReturn(null);

		$notice = new PipelineValueDropNotice(notificationService: $notifications, groupManager: $groups);
		$this->assertSame(expected: 0, actual: $notice->send(percent: 30, from: 100.0, to: 70.0, date: '2026-12-07'));
	}//end testWithoutAnAdminGroupNobodyIsNotified()
}//end class
