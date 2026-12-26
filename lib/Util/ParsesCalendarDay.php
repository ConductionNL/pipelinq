<?php

/**
 * Pipelinq ParsesCalendarDay.
 *
 * Reads a `YYYY-MM-DD` request value as UTC midnight of that calendar day.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A malformed string or an impossible date (2026-02-30) gives null, so the
 * caller falls back to its default window instead of a day PHP rolled over.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ParsesCalendarDay {

	/**
	 * Parse a `YYYY-MM-DD` string, or null.
	 *
	 * @param string|null $value The string.
	 *
	 * @return DateTimeImmutable|null UTC midnight, or null.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private static function calendarDay(?string $value): ?DateTimeImmutable {
		if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $matches) !== 1) {
			return null;
		}

		if (checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) === false) {
			return null;
		}

		return new DateTimeImmutable((trim($value).'T00:00:00'), new DateTimeZone('UTC'));
	}//end calendarDay()
}//end trait
