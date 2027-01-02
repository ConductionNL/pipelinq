<?php

/**
 * Pipelinq IsoDateTimes.
 *
 * Puts date-time properties of a payload back into ISO 8601 before a save.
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
use Exception;

/**
 * Reshapes only values that parse as an instant; anything else is left for
 * schema validation, so a genuinely bad value still fails.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait IsoDateTimes {

	/**
	 * The payload with the named date-time properties in ISO 8601.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param array<int, string>   $fields  The date-time properties.
	 *
	 * @return array<string, mixed> The fields with ISO date-times.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private static function isoDateTimes(array $payload, array $fields): array {
		foreach ($fields as $field) {
			$value = ($payload[$field] ?? null);
			if (is_string($value) === false || $value === '') {
				continue;
			}

			try {
				$payload[$field] = (new DateTimeImmutable($value))->format('c');
			} catch (Exception $e) {
				// Not an instant: leave it for schema validation to reject.
				continue;
			}
		}

		return $payload;
	}//end isoDateTimes()
}//end trait
