<?php

/**
 * Pipelinq BsnHashRows.
 *
 * The rows of the host's schema for a raw BSN, looked up by its hash.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\Pipelinq\Service\BsnValidationService;
use Override;
use RuntimeException;
use SensitiveParameter;

/**
 * Hashes the BSN in-process and queries the [register, schema] the host's
 * config() resolves by that hash. The host class provides config() and
 * getObjectService() steps.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BsnHashRows {

	/**
	 * The rows for a raw BSN, looked up by its hash.
	 *
	 * @param string $rawBsn Raw BSN — hashed in-process only.
	 *
	 * @return mixed The findAll answer.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash is a pure stateless helper.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function rowsForBsn(#[SensitiveParameter] string $rawBsn): mixed {
		[$register, $schema] = $this->config();
		$hash = BsnValidationService::hash($rawBsn);
		return $this->getObjectService()->findAll(
			config: [
				'filters' => [
					'bsnHash' => $hash,
					'register' => $register,
					'schema' => $schema,
				],
			]
		);
	}//end rowsForBsn()

	/**
	 * Delete every row stored for a raw BSN, found by its hash.
	 *
	 * @param string $rawBsn Raw BSN, hashed in-process only.
	 *
	 * @return int Number of rows deleted; 0 when none exist.
	 *
	 * @throws \Throwable When the rows cannot be read or a delete fails; the caller must not treat that as nothing stored.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	#[Override]
	public function erase(#[SensitiveParameter] string $rawBsn): int {
		$target = $this->config();
		$erased = 0;
		foreach (($this->rowsForBsn(rawBsn: $rawBsn) ?? []) as $row) {
			$erased += $this->deleteRow(row: $this->toArray(value: $row), target: $target);
		}

		return $erased;
	}//end erase()

	/**
	 * Delete one stored row.
	 *
	 * @param array<string, mixed> $row    The row as an array.
	 * @param array{0: string, 1: string} $target The register and schema it is stored in.
	 *
	 * @return int 1 when the row was deleted, 0 when it has no uuid.
	 *
	 * @throws RuntimeException When the object service reports the delete as refused.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	private function deleteRow(array $row, array $target): int {
		$uuid = $this->rowUuid(row: $row);
		if ($uuid === '') {
			return 0;
		}

		$deleted = $this->getObjectService()->deleteObject(
			new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $target[0], schema: $target[1]))
		);
		if ($deleted === false) {
			// A refused delete must stop the erasure, or the audit trail is pseudonymised while the row stays.
			throw new RuntimeException('A stored BSN row could not be deleted.');
		}

		return 1;
	}//end deleteRow()

	/**
	 * The uuid of a stored row, or an empty string when it has none.
	 *
	 * @param array<string, mixed> $row The row as an array.
	 *
	 * @return string The uuid.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function rowUuid(array $row): string {
		return (string)($row['@self']['id'] ?? $row['id'] ?? '');
	}//end rowUuid()
}//end trait
