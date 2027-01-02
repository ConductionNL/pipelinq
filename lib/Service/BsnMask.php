<?php

/**
 * Pipelinq BsnMask.
 *
 * A BSN masked for display, logs and audit storage.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use SensitiveParameter;

/**
 * Masks a BSN so it can be shown or logged (ADR-005, REQ-BSN-009-01).
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */
final class BsnMask {
	/**
	 * Mask a BSN for safe display / logging.
	 *
	 * Returns `***{middle four digits}*` when input has at least 5 characters, asterisks only for
	 * a shorter input and an empty string for an empty one.
	 *
	 * @param string $bsnInput Raw BSN or any string that should be masked.
	 *
	 * @return string The masked variant safe for logging / UI / audit storage.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
	 */
	public static function of(
		#[SensitiveParameter]
		string $bsnInput,
	): string {
		$length = strlen($bsnInput);
		if ($length === 0) {
			return '';
		}

		if ($length < 5) {
			return str_repeat('*', $length);
		}

		// Reveal characters 3..7 (1-indexed): chars at index 3..6.
		$reveal = substr($bsnInput, 3, 4);
		return '***' . $reveal . '*';
	}//end of()
}//end class
