<?php

/**
 * Pipelinq LeadBackfillSave.
 *
 * Saves a backfilled lead as the acting user.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use Throwable;

/**
 * Saves a backfilled lead as the acting user.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait LeadBackfillSave {

	/**
	 * Save a backfilled lead as the acting admin.
	 *
	 * @param array<string,mixed> $lead   The lead with its patch applied.
	 * @param string              $uuid   The lead uuid.
	 * @param SchemaWriteTarget   $target Register and schema ids, and the user to save as.
	 *
	 * @return string 'fixed', or 'stuck' when the save fails.
	 */
	private function saveBackfilledLead(array $lead, string $uuid, SchemaWriteTarget $target): string {
		$context = ['register' => $target->register, 'schema' => $target->schema];
		$actingAdmin = $target->actingAdmin;
		try {
			$this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->saveObject(
				object: $lead,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $context['register'], schema: $context['schema']),
					uuid: $uuid,
					actor: new SaveActor(currentUser: $actingAdmin)
				),
				_rbac: false,
				_multitenancy: false
			);

			return 'fixed';
		} catch (Throwable $e) {
			$this->logger->error('BackfillLeadRelations: failed to save lead', ['uuid' => $uuid, 'error' => $e->getMessage()]);

			return 'stuck';
		}//end try
	}//end saveBackfilledLead()
}//end trait
