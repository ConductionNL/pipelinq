<?php

/**
 * Pipelinq ForecastSettingsFields.
 *
 * The plain forecast settings: the config key, cast and bounds of each field
 * the admin settings save, and the reads of the schedule and accuracy values.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ForecastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\QuotaServiceInterface;
use OCP\IAppConfig;

/**
 * The plain fields of the forecast settings, in save order, and their reads.
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-003-05
 */
final class ForecastSettingsFields {
	/**
	 * The plain forecast fields update() saves first, in save order: the
	 * config key, the cast and, for integers, the accepted bounds and the
	 * error for a value outside them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public const FIELDS = [
		'commit_threshold' => [
			'type' => 'int',
			'key' => ForecastDealServiceInterface::COMMIT_THRESHOLD_KEY,
			'min' => 0,
			'max' => PHP_INT_MAX,
			'error' => 'commit_threshold must be non-negative.',
		],
		'pipeline_target' => [
			'type' => 'int',
			'key' => ForecastServiceInterface::PIPELINE_TARGET_KEY,
			'min' => 0,
			'max' => PHP_INT_MAX,
			'error' => 'pipeline_target must be non-negative.',
		],
		'generation_timezone' => ['type' => 'string', 'key' => 'forecast_generation_timezone'],
		'generation_day' => [
			'type' => 'int',
			'key' => 'forecast_generation_day',
			'min' => 1,
			'max' => 7,
			'error' => 'generation_day must be 1-7.',
		],
		'generation_hour' => [
			'type' => 'int',
			'key' => 'forecast_generation_hour',
			'min' => 0,
			'max' => 23,
			'error' => 'generation_hour must be 0-23.',
		],
		'accuracy_green' => ['type' => 'float', 'key' => ForecastServiceInterface::ACCURACY_GREEN_KEY],
		'accuracy_amber' => ['type' => 'float', 'key' => ForecastServiceInterface::ACCURACY_AMBER_KEY],
		'at_risk_percent' => [
			'type' => 'int',
			'key' => QuotaServiceInterface::AT_RISK_PERCENT_KEY,
			'min' => PHP_INT_MIN,
			'max' => PHP_INT_MAX,
			'error' => '',
		],
		'at_risk_days' => [
			'type' => 'int',
			'key' => QuotaServiceInterface::AT_RISK_DAYS_KEY,
			'min' => PHP_INT_MIN,
			'max' => PHP_INT_MAX,
			'error' => '',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 */
	public function __construct(private IAppConfig $appConfig)
	{
	}//end __construct()

	/**
	 * The commit threshold, pipeline target and when snapshots are generated.
	 *
	 * @return array<string, int|string>
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-003-05
	 */
	public function schedule(): array {
		$app = AppIdentity::APP_ID;
		$thresholdKey = ForecastDealServiceInterface::COMMIT_THRESHOLD_KEY;

		return [
			'commit_threshold' => $this->appConfig->getValueInt($app, $thresholdKey, ForecastDealServiceInterface::COMMIT_THRESHOLD_DEFAULT),
			'pipeline_target' => $this->appConfig->getValueInt($app, ForecastServiceInterface::PIPELINE_TARGET_KEY, 0),
			'generation_timezone' => $this->appConfig->getValueString($app, 'forecast_generation_timezone', 'UTC'),
			'generation_day' => $this->appConfig->getValueInt($app, 'forecast_generation_day', 1),
			'generation_hour' => $this->appConfig->getValueInt($app, 'forecast_generation_hour', 6),
		];
	}//end schedule()

	/**
	 * The accuracy bands and when a quota counts as at risk.
	 *
	 * @return array<string, int|string>
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-003-05
	 */
	public function accuracy(): array {
		$app = AppIdentity::APP_ID;
		$greenDefault = (string)ForecastServiceInterface::ACCURACY_GREEN_DEFAULT;
		$amberDefault = (string)ForecastServiceInterface::ACCURACY_AMBER_DEFAULT;
		$atRiskPctKey = QuotaServiceInterface::AT_RISK_PERCENT_KEY;
		$atRiskDaysKey = QuotaServiceInterface::AT_RISK_DAYS_KEY;

		return [
			'accuracy_green' => $this->appConfig->getValueString($app, ForecastServiceInterface::ACCURACY_GREEN_KEY, $greenDefault),
			'accuracy_amber' => $this->appConfig->getValueString($app, ForecastServiceInterface::ACCURACY_AMBER_KEY, $amberDefault),
			'at_risk_percent' => $this->appConfig->getValueInt($app, $atRiskPctKey, QuotaServiceInterface::AT_RISK_PERCENT_DEFAULT),
			'at_risk_days' => $this->appConfig->getValueInt($app, $atRiskDaysKey, QuotaServiceInterface::AT_RISK_DAYS_DEFAULT),
		];
	}//end accuracy()
}//end class
