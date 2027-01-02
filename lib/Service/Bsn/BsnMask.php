<?php

/**
 * Pipelinq BsnMask.
 *
 * The masked form of a BSN that logs, the UI and the audit trail show.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Bsn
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

namespace OCA\Pipelinq\Service\Bsn;

use SensitiveParameter;

/**
 * Masks a BSN for logging, display and audit storage.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */
final class BsnMask {
	/**
	 * Mask a BSN: `***` and characters 4 to 7, then `*`.
	 *
	 * An empty input gives an empty string; an input shorter than 5 characters
	 * gives one `*` per character.
	 *
	 * @param string $bsnInput Raw BSN or any string that should be masked.
	 *
	 * @return string The masked variant safe for logging, UI and audit storage.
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

		return '***' . substr($bsnInput, 3, 4) . '*';
	}//end of()
}//end class
