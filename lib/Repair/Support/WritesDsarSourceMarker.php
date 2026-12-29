<?php

/**
 * Pipelinq AVG to DSAR source marker.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\Pipelinq\Repair\DsarMigrationSource;

/**
 * Writes the case uuid back onto the source verzoek, best-effort. The host class
 * provides the LoggerInterface `$logger` property and `resolveActingUser()`.
 *
 * @spec exclude shared plumbing of the repair step that uses it, no spec surface of its own.
 */
trait WritesDsarSourceMarker {

	/**
	 * Write the case uuid back onto the source object, best-effort.
	 *
	 * @param DsarMigrationSource  $source  Where the avgVerzoek objects live.
	 * @param array<string, mixed> $request The source object, carrying `migratedTo`.
	 *
	 * @return void
	 */
	private function writeMarker(DsarMigrationSource $source, array $request): void {
		// The case now EXISTS, and it records the source uuid in its notes — so a
		// re-run will skip this verzoek via alreadyMigrated() whether or not the
		// marker below ever lands. Writing the marker back is a nicety (it makes
		// the link visible from the source side too) and is therefore best-effort:
		// an avgVerzoek is owned by `__system__` and carries a folder no acting
		// user can reach, and OpenRegister's folder guard is a documented
		// default-deny, so this write CANNOT succeed from a repair step today.
		try {
			$this->saveMarker(source: $source, request: $request);
		} catch (\Throwable $e) {
			// Not a failure: the case exists and carries the source uuid, so the
			// migration is complete and a re-run will not duplicate it. Only the
			// back-reference on the source is missing.
			$this->logMarkerUnwritten(request: $request, error: $e);
		}
	}//end writeMarker()

	/**
	 * Log that the back-reference on the source could not be written.
	 *
	 * @param array<string, mixed> $request The verzoek, carrying `migratedTo`.
	 * @param \Throwable           $error   Why the save failed.
	 *
	 * @return void
	 */
	private function logMarkerUnwritten(array $request, \Throwable $error): void {
		$this->logger->info(
			'Pipelinq AVG→DSAR migration: case created; back-reference on the source could not be written'
			. ' (the verzoek is system-owned and its folder is unreachable from a repair step). The case'
			. ' records the source uuid, so this is not a failure and will not duplicate on a re-run.',
			[
				'verzoek' => (string)($request['id'] ?? ''),
				'case' => $request['migratedTo'],
				'exception' => $error->getMessage(),
			]
		);
	}//end logMarkerUnwritten()

	/**
	 * Save the source verzoek back with its marker.
	 *
	 * @param DsarMigrationSource  $source  The source register and its services.
	 * @param array<string, mixed> $request The verzoek, carrying `migratedTo`.
	 *
	 * @return void
	 */
	private function saveMarker(DsarMigrationSource $source, array $request): void {
		// Drop nulls before writing the source back. An object read out of
		// OpenRegister carries its unset properties as null, and the schema
		// types them (`uitkomst` is a string) — so saving the row back
		// unchanged fails validation on a field we never touched, leaving the
		// marker unwritten and the case duplicated on every re-run.
		$source->objectService->saveObject(
			array_filter($request, static fn ($value): bool => $value !== null),
			new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->registerId, schema: $source->requestSchema),
				uuid: (string)($request['id'] ?? ($request['uuid'] ?? '')),
				actor: new SaveActor(currentUser: $this->resolveActingUser())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveMarker()
}//end trait
