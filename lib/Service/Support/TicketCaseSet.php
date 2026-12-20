<?php

/**
 * Pipelinq TicketCaseSet.
 *
 * The case-set checks of a ticket write: no duplicate reference, the primary inside the set.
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

use InvalidArgumentException;

/**
 * The case-set checks of a ticket write: no duplicate reference, the primary inside the set.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketCaseSet {

	/**
	 * Refuse a case set that is not a set, or a primary outside it.
	 *
	 * Checked on EVERY write rather than only in the filing acts, because an
	 * import, an API call and a flow write through here too, and a duplicate
	 * that lands silently is a set that has stopped being one.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the set holds a duplicate, or the
	 *   primary is not a member of it.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-one-reference-is-the-primary-one-and-it-is-named-req-cms-002
	 */
	private function assertCaseSet(array $payload): void {
		$set = ($payload['caseReferences'] ?? null);
		if (is_array($set) === false || $set === []) {
			return;
		}

		$seen = $this->distinctCaseReferences(set: $set);
		$this->assertPrimaryInCaseSet(payload: $payload, seen: $seen);
	}//end assertCaseSet()

	/**
	 * The non-empty references of a case set, refusing a duplicate.
	 *
	 * @param array<mixed> $set The `caseReferences` set.
	 *
	 * @return array<int, string> The trimmed references.
	 *
	 * @throws InvalidArgumentException When the set holds a duplicate.
	 */
	private function distinctCaseReferences(array $set): array {
		$seen = [];
		foreach ($set as $reference) {
			$reference = trim((string)$reference);
			if ($reference === '') {
				continue;
			}

			if (in_array($reference, $seen, true) === true) {
				throw new InvalidArgumentException("caseReferences already holds {$reference}; a contact moment is filed on a case once.");
			}

			$seen[] = $reference;
		}

		return $seen;
	}//end distinctCaseReferences()

	/**
	 * Refuse a primary case reference that is not a member of the set.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 * @param array<int, string>   $seen    The trimmed references of the set.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the primary is not a member of the set.
	 */
	private function assertPrimaryInCaseSet(array $payload, array $seen): void {
		$primary = trim((string)($payload['primaryCaseReference'] ?? ''));
		if ($primary !== '' && in_array($primary, $seen, true) === false) {
			throw new InvalidArgumentException(
				"primaryCaseReference {$primary} is not one of the cases this contact moment is filed on."
			);
		}
	}//end assertPrimaryInCaseSet()
}//end trait
