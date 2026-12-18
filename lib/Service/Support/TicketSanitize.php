<?php

/**
 * Pipelinq TicketSanitize.
 *
 * Repairs OpenRegister's read-side date-time artefacts before a ticket write.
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

use DateTimeImmutable;
use Exception;

/**
 * Repairs OpenRegister's read-side date-time artefacts before a ticket write.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketSanitize {

	/**
	 * Repair OpenRegister's read-side artefacts before a write.
	 *
	 * A read-modify-write against OpenRegister re-validates the WHOLE object,
	 * but its read side hands back `format: date-time` fields as `Y-m-d H:i:s`
	 * (space, no `T`) — which then fails that same format on the way back in
	 * ("Property 'occurredAt' should match format 'date-time'"). Every ticket
	 * write therefore funnels through here.
	 *
	 * Only reshapes values that already parse as an instant; anything that does
	 * not is passed through untouched so genuinely invalid input still fails
	 * validation instead of being silently masked.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 *
	 * @return array<string, mixed> The payload with date-times in ISO-8601.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function sanitizeForSave(array $payload): array {
		foreach (self::DATE_TIME_FIELDS as $field) {
			$value = ($payload[$field] ?? null);
			if (is_string($value) === false || $value === '') {
				continue;
			}

			try {
				$payload[$field] = (new DateTimeImmutable($value))->format('c');
			} catch (Exception $e) {
				// Not an instant — leave it for schema validation to reject.
				continue;
			}
		}

		return $payload;
	}//end sanitizeForSave()
}//end trait
