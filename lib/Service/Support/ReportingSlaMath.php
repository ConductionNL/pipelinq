<?php

/**
 * Pipelinq ReportingSlaMath.
 *
 * The SLA target table and the pure SLA arithmetic of the reporting service.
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

/**
 * Default SLA targets and the pure helpers over them (percentage, status, threshold).
 *
 * @spec exclude shared plumbing of ReportingService, no spec surface of its own.
 */
trait ReportingSlaMath {

	/**
	 * Default SLA targets.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const DEFAULT_SLA_TARGETS = [
		'telefoon' => ['wait_seconds' => 30, 'target_percent' => 90, 'handle_minutes' => 5],
		'email' => ['response_hours' => 8, 'target_percent' => 90, 'resolution_hours' => 24],
		'balie' => ['wait_minutes' => 5, 'target_percent' => 90, 'handle_minutes' => 10],
		'chat' => ['response_seconds' => 30, 'target_percent' => 90, 'handle_minutes' => 10],
	];

	/**
	 * A part of a total as a percentage with one decimal; 0.0 for no total.
	 *
	 * @param int $part  The part.
	 * @param int $total The total.
	 *
	 * @return float The percentage.
	 */
	private static function percentOf(int $part, int $total): float {
		if ($total > 0) {
			return round(((float)$part / (float)$total) * 100.0, 1);
		}

		return 0.0;
	}//end percentOf()

	/**
	 * The traffic-light status of a compliance against its target.
	 *
	 * @param float $compliance The compliance percentage.
	 * @param float $target The target percentage.
	 *
	 * @return string green, orange (below target) or red (more than 5 below).
	 */
	private static function slaStatus(float $compliance, float $target): string {
		if ($compliance < $target - 5.0) {
			return 'red';
		}

		if ($compliance < $target) {
			return 'orange';
		}

		return 'green';
	}//end slaStatus()

	/**
	 * Whether a channel and metric are in the DEFAULT_SLA_TARGETS allowlist.
	 *
	 * @param string $channel The channel type.
	 * @param string $metric The metric name.
	 *
	 * @return bool
	 */
	private static function isKnownTarget(string $channel, string $metric): bool {
		// Validate channel against the allowlist.
		if (isset(self::DEFAULT_SLA_TARGETS[$channel]) === false) {
			return false;
		}

		// Validate metric against the allowed metrics for this channel.
		return array_key_exists($metric, self::DEFAULT_SLA_TARGETS[$channel]);
	}//end isKnownTarget()

	/**
	 * The channel's SLA threshold in seconds; 0 for a channel without a target.
	 *
	 * @param string $channel The channel.
	 *
	 * @return int
	 */
	private function slaThreshold(string $channel): int {
		$targets = self::DEFAULT_SLA_TARGETS[$channel] ?? [];
		return match ($channel) {
			'telefoon' => (int)($targets['wait_seconds'] ?? 30),
			'balie' => (int)($targets['wait_minutes'] ?? 5) * 60,
			'chat' => (int)($targets['response_seconds'] ?? 30),
			'email' => (int)($targets['response_hours'] ?? 8) * 3600,
			default => 0,
		};
	}//end slaThreshold()

}//end trait
