<?php

/**
 * Pipelinq SlaPolicyStore.
 *
 * Saves an SLA policy and finds the one it replaces.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\Sla\SlaPolicyChange;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Saves an SLA policy and finds the one it replaces.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait SlaPolicyStore {

	/**
	 * Save the policy under its id, audit the change and answer with the saved policy.
	 *
	 * @param SlaPolicyChange $change The update, with its policy id.
	 *
	 * @return JSONResponse The saved policy, or a saveFailed error.
	 */
	private function savePolicy(SlaPolicyChange $change): JSONResponse {
		try {
			$objectService = $this->container->get(ObjectService::class);
			$existing = $this->findExistingPolicy(objectService: $objectService, change: $change);

			$saved = $objectService->saveObject(
				object: $this->withHistory(change: $change, before: ($this->policyData(existing: $existing) ?? [])),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $change->register, schema: $change->schema), uuid: $change->id)
			);
			$this->auditLog(change: $change, existing: $existing);
			return new JSONResponse($this->serialise(saved: $saved));
		} catch (Throwable $e) {
			$this->logger->error(
				'SlaPolicyController: update failed',
				['error' => $e->getMessage(), 'id' => $change->id]
			);
			return new JSONResponse(['error' => 'saveFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end savePolicy()

	/**
	 * The existing policy, or null (logged at debug) when it does not exist yet.
	 *
	 * @param ObjectService   $objectService The OpenRegister ObjectService.
	 * @param SlaPolicyChange $change        The update, with its policy id.
	 *
	 * @return mixed The existing policy, or null.
	 */
	private function findExistingPolicy(ObjectService $objectService, SlaPolicyChange $change) {
		$existing = null;
		try {
			$existing = $objectService->find(
				id: $change->id,
				options: new ObjectFindOptions(register: $change->register, schema: $change->schema)
			);
		} catch (Throwable $e) {
			$this->logger->debug(
				'SlaPolicyController: existing policy not found, treating as create',
				['id' => $change->id]
			);
		}

		return $existing;
	}//end findExistingPolicy()

	/**
	 * Create a new SLA policy, with its history entry and audit line.
	 *
	 * @param array<string, mixed> $payload  The request fields.
	 * @param string               $register The SLA register id.
	 * @param string               $schema   The SLA policy schema id.
	 *
	 * @return JSONResponse The saved policy, or a 500 when the save fails.
	 */
	private function createPolicy(array $payload, string $register, string $schema): JSONResponse {
		try {
			$change = new SlaPolicyChange(payload: $payload, register: $register, schema: $schema);
			$objectService = $this->container->get(ObjectService::class);
			$saved = $objectService->saveObject(
				object: $this->withHistory(change: $change, before: []),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			$this->auditLog(change: $change, existing: null);
			return new JSONResponse($this->serialise(saved: $saved));
		} catch (Throwable $e) {
			$this->logger->error(
				'SlaPolicyController: create failed',
				['error' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'saveFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end createPolicy()
}//end trait
