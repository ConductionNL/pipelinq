<?php

/**
 * Pipelinq BsnHash.
 *
 * A BSN hashed for persistent storage.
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
 * Hashes a BSN for storage and lookup without keeping the raw number (REQ-BSN-009-01).
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
 */
final class BsnHash {
	/**
	 * Hash a BSN with SHA-256 for persistent storage.
	 *
	 * The hash is deterministic (same BSN gives the same hash) so it can be used as an index key,
	 * but irreversible (one-way) so a database leak does not expose raw BSNs.
	 *
	 * Callers comparing two hashes MUST use {@see hash_equals()} to prevent timing attacks.
	 *
	 * @param string $bsnInput Raw BSN.
	 *
	 * @return string 64-character hex SHA-256 digest.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-009-01
	 */
	public static function of(
		#[SensitiveParameter]
		string $bsnInput,
	): string {
		return hash('sha256', $bsnInput);
	}//end of()
}//end class
