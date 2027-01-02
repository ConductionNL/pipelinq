<?php

/**
 * Pipelinq LoyaltyExpiryForecast.
 *
 * The points a programme's inactivity policy is about to expire. The report
 * engine counts the accounts and sums their points; this class turns the
 * programme's expiry policy and the window into the cutoff day the template asks for.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Loyalty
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
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Loyalty;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;

/**
 * Answers the expiry forecast of a programme from the report engine's render of the `loyalty` template.
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */
class LoyaltyExpiryForecast {
	private const DEFAULT_MONTHS = 12;

	/**
	 * Constructor.
	 *
	 * @param LoyaltyKpiReader $reader Reads the engine's render of the loyalty template.
	 * @param LoyaltyProgrammeService $programmes Reads the programme's expiry policy.
	 */
	public function __construct(
		private readonly LoyaltyKpiReader $reader,
		private readonly LoyaltyProgrammeService $programmes,
	) {
	}//end __construct()

	/**
	 * How many points, on how many accounts, expire within the next `$days` days.
	 *
	 * Only an `inactivityMonths` policy expires points; any other policy forecasts nothing.
	 * The cutoff is a whole day, so an account last active on the cutoff day itself is not counted.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param int $days The window in days.
	 *
	 * @return array{points: int, accounts: int, until: string}
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
	 */
	public function forecast(string $programmeId, int $days = 30): array {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$until = $now->modify("+{$days} days")->format('c');
		$policy = ($this->programmes->getProgramme(programmeId: $programmeId)['expiryPolicy'] ?? []);
		if (is_array($policy) === false || (string)($policy['type'] ?? 'none') !== 'inactivityMonths') {
			return ['points' => 0, 'accounts' => 0, 'until' => $until];
		}

		$months = (int)($policy['value'] ?? self::DEFAULT_MONTHS);
		$cutoff = $now->modify('-' . max(0, ($months - (int)round($days / 30))) . ' months')->format('Y-m-d');

		return $this->reader->expiring(programmeId: $programmeId, cutoff: $cutoff) + ['until' => $until];
	}//end forecast()
}//end class
