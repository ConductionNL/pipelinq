<?php

/**
 * Pipelinq PipelineValueDropAlert.
 *
 * Tells the administrators when the open pipeline value fell more than the
 * configured percentage since yesterday.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Alert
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

namespace OCA\Pipelinq\Service\Alert;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\NoticedObject;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\Support\AdminNotice;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Once a day: read the open pipeline value, compare it with yesterday's and
 * notify every administrator when it fell by the threshold or more.
 *
 * The threshold is the app-config key `alert_pipeline_drop_percent`, a whole
 * percentage from 1 to 100; empty switches the alert off. The value of the
 * day is kept in `alert_pipeline_value_snapshot` ({"date", "value"}), so the
 * next day has something to compare with.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */
class PipelineValueDropAlert {
	use AdminNotice;

	/**
	 * App-config key of the drop threshold in percent (empty = off).
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'alert_pipeline_drop_percent';

	/**
	 * App-config key of the last day's value, as JSON {"date", "value"}.
	 *
	 * @var string
	 */
	public const SNAPSHOT_KEY = 'alert_pipeline_value_snapshot';

	/**
	 * The notification subject.
	 *
	 * @var string
	 */
	public const SUBJECT = 'pipeline_value_drop';

	/**
	 * Constructor.
	 *
	 * @param OpenPipelineValue   $pipelineValue       Reads the open pipeline value.
	 * @param IAppConfig          $appConfig           The app config.
	 * @param NotificationService $notificationService The notification service.
	 * @param IGroupManager       $groupManager        The group manager (admin resolution).
	 * @param LoggerInterface     $logger              The logger.
	 */
	public function __construct(
		private readonly OpenPipelineValue $pipelineValue,
		private readonly IAppConfig $appConfig,
		private readonly NotificationService $notificationService,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a threshold may be stored: empty (off) or a whole number from 1 to 100.
	 *
	 * @param string $value The submitted threshold.
	 *
	 * @return bool True when it may be stored.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public static function isValidThreshold(string $value): bool {
		$value = trim($value);
		if ($value === '') {
			return true;
		}

		if (preg_match('/^[0-9]+$/', $value) !== 1) {
			return false;
		}

		return (int) $value >= 1 && (int) $value <= 100;
	}//end isValidThreshold()

	/**
	 * The drop from one value to the next in whole percent, 0 when it did not fall.
	 *
	 * @param float $previous The earlier value.
	 * @param float $current  The later value.
	 *
	 * @return int The drop in percent, rounded.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public static function dropPercent(float $previous, float $current): int {
		if ($previous <= 0.0 || $current >= $previous) {
			return 0;
		}

		return (int) round(($previous - $current) / $previous * 100);
	}//end dropPercent()

	/**
	 * Compare today's open pipeline value with yesterday's, once a day.
	 *
	 * Does nothing while the threshold is empty, or when today was already
	 * checked. Without a value from yesterday (first day, or a day skipped)
	 * it only keeps today's value.
	 *
	 * @param DateTimeImmutable $today The current time in the instance's timezone.
	 *
	 * @return bool True when the administrators were notified.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public function check(DateTimeImmutable $today): bool {
		$threshold = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, ''));
		if ($threshold === '' || self::isValidThreshold(value: $threshold) === false) {
			return false;
		}

		$date = $today->format('Y-m-d');
		$snapshot = $this->snapshot();
		if (($snapshot['date'] ?? '') === $date) {
			return false;
		}

		try {
			$current = $this->pipelineValue->total();
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: the open pipeline value could not be read for the drop alert', ['exception' => $e->getMessage()]);
			return false;
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::SNAPSHOT_KEY,
			json_encode(['date' => $date, 'value' => $current], JSON_THROW_ON_ERROR)
		);

		$yesterday = $today->modify('-1 day')->format('Y-m-d');
		if (($snapshot['date'] ?? '') !== $yesterday) {
			return false;
		}

		$previous = (float) ($snapshot['value'] ?? 0);
		$drop = self::dropPercent(previous: $previous, current: $current);
		if ($drop === 0 || $drop < (int) $threshold) {
			return false;
		}

		$this->notifyAdmins(
			subject: self::SUBJECT,
			parameters: ['percent' => $drop, 'from' => (int) round($previous), 'to' => (int) round($current)],
			about: new NoticedObject(objectType: 'pipeline', objectId: $date)
		);

		return true;
	}//end check()

	/**
	 * The last stored day's value, or [] when none (or unreadable) is stored.
	 *
	 * @return array{date?: string, value?: float|int}
	 */
	private function snapshot(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, self::SNAPSHOT_KEY, '');
		if ($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || is_string($decoded['date'] ?? null) === false || is_numeric($decoded['value'] ?? null) === false) {
			return [];
		}

		return $decoded;
	}//end snapshot()
}//end class
