<?php

/**
 * Pipelinq BsnErasure.
 *
 * Carries out the BSN side of an AVG art. 17 erasure: the citizen's BRP person
 * rows and opt-out flags are deleted, and every audit record of that BSN is
 * pseudonymised so the audit chain stays traceable by actor, time and purpose.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use SensitiveParameter;

/**
 * Erases what is stored about one BSN and pseudonymises its audit trail.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
 */
class BsnErasure {

	/**
	 * Constructor.
	 *
	 * @param BrpCacheServiceInterface $persons BRP person rows.
	 * @param OptOutServiceInterface   $optOuts Opt-out flags.
	 * @param BsnAuditServiceInterface $audit   BSN audit records.
	 */
	public function __construct(
		private readonly BrpCacheServiceInterface $persons,
		private readonly OptOutServiceInterface $optOuts,
		private readonly BsnAuditServiceInterface $audit,
	) {
	}//end __construct()

	/**
	 * Delete the person and opt-out rows of a BSN, then pseudonymise its audit records.
	 *
	 * The audit step runs last, and a failed delete throws before it, so a person
	 * row is never left whose audit trail can no longer be traced. A missing
	 * pseudonym secret refuses the erasure before any row is deleted, and a
	 * failed pseudonymisation throws, so an erasure is never reported as done
	 * while the audit records can still be traced back to the BSN.
	 *
	 * @param string $rawBsn Raw BSN of the citizen whose erasure request was granted.
	 *
	 * @return array{persons: int, optOuts: int, auditRecords: int} Rows touched per kind.
	 *
	 * @throws \Throwable When the pseudonym secret is missing (nothing is deleted), a delete fails
	 *                    (nothing is pseudonymised) or the pseudonymisation fails.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	public function erase(
		#[SensitiveParameter]
		string $rawBsn,
	): array {
		// A BSN whose audit trail cannot be pseudonymised is not erased at all.
		$this->audit->assertPseudonymisable();

		$persons = $this->persons->erase(rawBsn: $rawBsn);
		$optOuts = $this->optOuts->erase(rawBsn: $rawBsn);
		$audit   = $this->audit->pseudonymise(rawBsn: $rawBsn);

		return [
			'persons'      => $persons,
			'optOuts'      => $optOuts,
			'auditRecords' => $audit,
		];
	}//end erase()
}//end class
