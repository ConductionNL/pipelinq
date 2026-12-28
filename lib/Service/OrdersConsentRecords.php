<?php

/**
 * Pipelinq OrdersConsentRecords.
 *
 * Puts consent records in time order, newest first, by comparing the instants
 * they were recorded at.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use Throwable;

/**
 * Orders consent records by when they were recorded.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
trait OrdersConsentRecords {

	/**
	 * Records ordered newest first by `recordedAt`.
	 *
	 * @param array<int, array<string, mixed>> $matching The rows.
	 *
	 * @return array<int, array<string, mixed>> The rows, newest first.
	 */
	private function newestFirst(array $matching): array {
		// Compare INSTANTS, not strings. A strcmp cannot order a record written
		// at second resolution ('…T12:00:00Z') against one written at
		// microsecond resolution in the same second ('…T12:00:00.123456Z'):
		// 'Z' sorts after '.', so the older record would win. Parsing gives the
		// right answer for either format, and for a mix of the two.
		usort(
			$matching,
			static function (array $a, array $b): int {
				$rawA = (string)($a['recordedAt'] ?? '');
				$rawB = (string)($b['recordedAt'] ?? '');
				$left = null;
				$right = null;
				try {
					$left = new DateTimeImmutable($rawA);
					$right = new DateTimeImmutable($rawB);
				} catch (Throwable $e) {
					unset($e);
				}

				// Strtotime() would truncate to whole seconds and re-create the
				// tie this fix exists to remove, so compare with microseconds.
				if ($left !== null && $right !== null) {
					$cmp = ($right->format('U.u') <=> $left->format('U.u'));
					if ($cmp !== 0) {
						return $cmp;
					}
				}

				// Unparseable, or genuinely simultaneous to the microsecond:
				// the string at least makes the order deterministic.
				return strcmp($rawB, $rawA);
			}
		);

		return $matching;
	}//end newestFirst()
}//end trait
