<?php

/**
 * Pipelinq LeadListConfig.
 *
 * The app config values the Leads index page reads through `@config.<key>`
 * tokens: how many days without a change make a lead out of date, and the
 * lead pipeline the list opens on (REQ-RAF-021). The page
 * is declared in the manifest, so these values reach it through the `config`
 * initial state instead of a host component.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Reads the Leads list's app config values.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
 */
class LeadListConfig {

	/**
	 * The app config key of the out-of-date threshold, in days.
	 */
	public const STALE_THRESHOLD_KEY = 'lead_stale_threshold_days';

	/**
	 * The threshold when none is set or the stored one is not a positive number (REQ-LM-002).
	 */
	public const DEFAULT_STALE_THRESHOLD_DAYS = 14;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig          $appConfig        The app config.
	 * @param LeadPipelineDefault $pipelineDefaults Finds the lead pipeline the list opens on.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LeadPipelineDefault $pipelineDefaults,
	) {
	}//end __construct()

	/**
	 * Whether a request path is a page of this app, where the Leads list can
	 * read the values. An unknown path ('') counts as one, so a page never
	 * loses its values on a failed guess.
	 *
	 * @param string $path The request path.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
	 */
	public function servesPath(string $path): bool {
		$base = '/apps/'.AppIdentity::APP_ID;

		return $path === '' || str_contains($path, $base.'/') === true || str_ends_with($path, $base) === true;
	}//end servesPath()

	/**
	 * The values for a request path: the full set on this app's pages, none
	 * elsewhere, so Files and Talk do not pay for the pipeline reads.
	 *
	 * @param string $path The request path.
	 *
	 * @return array<string, int|string>
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
	 */
	public function valuesForPath(string $path): array {
		if ($this->servesPath(path: $path) === false) {
			return [];
		}

		return $this->values();
	}//end valuesForPath()

	/**
	 * The values to merge into the `config` initial state.
	 *
	 * The pipeline is left out when there is none, so `@config.defaultPipeline?`
	 * drops its filter.
	 *
	 * @return array{lead_stale_threshold_days: int, defaultPipeline?: string}
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
	 */
	public function values(): array {
		$values  = [self::STALE_THRESHOLD_KEY => $this->staleThresholdDays()];
		$opening = $this->pipelineDefaults->openingPipelineId();
		if ($opening !== '') {
			$values['defaultPipeline'] = $opening;
		}

		return $values;
	}//end values()

	/**
	 * The out-of-date threshold in days: the stored value when it is a
	 * positive whole number, else the default.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/lead-management/spec.md#requirement-stale-lead-detection-v1
	 */
	public function staleThresholdDays(): int {
		$stored = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::STALE_THRESHOLD_KEY, ''));
		if (ctype_digit($stored) === false || (int)$stored < 1) {
			return self::DEFAULT_STALE_THRESHOLD_DAYS;
		}

		return (int)$stored;
	}//end staleThresholdDays()
}//end class
