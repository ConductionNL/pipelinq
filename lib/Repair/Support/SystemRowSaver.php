<?php

/**
 * Pipelinq SystemRowSaver.
 *
 * A writer that saves one row as the acting admin with RBAC and multitenancy off.
 *
 * @category Util
 * @package  OCA\Pipelinq\Repair\Support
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

namespace OCA\Pipelinq\Repair\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\IUser;

/**
 * Builds the writer a repair step uses to save rows it already owns: RBAC and
 * multitenancy are off and the save runs as the given admin.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait SystemRowSaver {

	/**
	 * Build the writer that saves one row as the acting admin.
	 *
	 * @param ObjectServiceInterface                                            $objectService The OR object service.
	 * @param array{register: string, schema: string, actingAdmin: IUser|null} $target        The register id, the schema id and the
	 *        admin to act as (null when none exists).
	 *
	 * @return callable(array<string, mixed>): mixed
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function rowSaver(ObjectServiceInterface $objectService, array $target): callable {
		['register' => $register, 'schema' => $schema, 'actingAdmin' => $actingAdmin] = $target;

		// Bypass RBAC here — and ONLY here: this is a system context
		// reshaping data it already owns. TicketService::save() keeps
		// RBAC on, because controllers call it.
		return static fn (array $data): mixed => $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $schema),
				uuid: (string)($data['id'] ?? ''),
				actor: new SaveActor(currentUser: $actingAdmin)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end rowSaver()
}//end trait
