<?php

/**
 * Pipelinq ChannelPatchSaver.
 *
 * Saves one backfilled client or contact record as the acting admin.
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
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-existing-records-backfill-channel-arrays-on-upgrade
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves one record with RBAC and multitenancy off and says how it went.
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-existing-records-backfill-channel-arrays-on-upgrade
 */
class ChannelPatchSaver {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-existing-records-backfill-channel-arrays-on-upgrade
	 */
	public function __construct(private readonly LoggerInterface $logger) {
	}//end __construct()

	/**
	 * Save the patched row, translating the outcome into the run() tally.
	 *
	 * @param SchemaWriteTarget   $target Where to save, and as whom.
	 * @param array<string,mixed> $record The stored row with the patch merged onto it.
	 *
	 * @return string 'fixed' on success, 'stuck' on failure.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-existing-records-backfill-channel-arrays-on-upgrade
	 */
	public function save(SchemaWriteTarget $target, array $record): string {
		$uuid = (string)$record['id'];
		try {
			$target->objectService->saveObject(
				object: $record,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target->register, schema: $target->schema),
					uuid: $uuid,
					actor: new SaveActor(currentUser: $target->actingAdmin)
				),
				_rbac: false,
				_multitenancy: false
			);

			return 'fixed';
		} catch (Throwable $e) {
			$this->logger->warning(
				'BackfillContactChannelArrays: failed to save record',
				['uuid' => $uuid, 'schema' => $target->schema, 'error' => $e->getMessage()]
			);

			return 'stuck';
		}
	}//end save()
}//end class
