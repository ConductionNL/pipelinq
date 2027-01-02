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

	/**
	 * Record a policy change with actor + timestamp + diff.
	 *
	 * Implementation detail: writes a `slaBreachEvent`-style audit row?
	 * — no, we use the engine's existing logging channel (PSR logger) to
	 * keep the audit visible without introducing a second schema.
	 *
	 * @param SlaPolicyChange $change   The change: operation, submitted payload and justification.
	 * @param mixed           $existing Previous object (or null).
	 *
	 * @return void
	 */
	private function auditLog(SlaPolicyChange $change, $existing): void {
		$actor = $this->userSession->getUser();
		$actorId = 'system';
		if ($actor !== null) {
			$actorId = (string)$actor->getUID();
		}

		$context = $change->auditContext(actorId: $actorId, before: $this->policyData(existing: $existing));
		$this->logger->info('SlaPolicyController: policy audited', $context);
	}//end auditLog()

	/**
	 * The policy to store: the submitted one with its history plus one entry
	 * for this save, by the signed-in user (or `system`).
	 *
	 * @param SlaPolicyChange      $change The change.
	 * @param array<string, mixed> $before The stored policy, or [] for a new one.
	 *
	 * @return array<string, mixed> The policy to save.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
	 */
	private function withHistory(SlaPolicyChange $change, array $before): array {
		$actor = $this->userSession->getUser();
		if ($actor === null) {
			return $change->withHistory(before: $before, actorId: 'system', actorName: 'system');
		}

		// IUser declares no return types before Nextcloud 35.
		return $change->withHistory(before: $before, actorId: (string)$actor->getUID(), actorName: (string)$actor->getDisplayName());
	}//end withHistory()

	/**
	 * Normalise an OR result to an array for JSON serialisation.
	 *
	 * @param mixed $saved Raw OR result.
	 *
	 * @return array<string, mixed> Serialised object.
	 */
	private function serialise($saved): array {
		if (is_array($saved) === true) {
			return $saved;
		}

		if (is_object($saved) === false) {
			return [];
		}

		if (method_exists($saved, 'jsonSerialize') === true) {
			$json = $saved->jsonSerialize();
			if (is_array($json) === true) {
				return $json;
			}

			return [];
		}

		if (method_exists($saved, 'getObject') === true) {
			return $this->serialiseEntity(saved: $saved);
		}

		return [];
	}//end serialise()

	/**
	 * Serialise an entity that exposes getObject(), filling the id from its uuid.
	 *
	 * @param object $saved The saved entity
	 *
	 * @return array<string, mixed> Serialised object.
	 */
	private function serialiseEntity(object $saved): array {
		$data = $saved->getObject();
		if (method_exists($saved, 'getUuid') === true) {
			$data['id'] = $data['id'] ?? (string)$saved->getUuid();
		}

		return $data;
	}//end serialiseEntity()

	/**
	 * The stored policy's data, or null when there is none.
	 *
	 * @param mixed $existing The stored policy object (or null).
	 *
	 * @return array<string, mixed>|null The policy data.
	 */
	private function policyData($existing): array|null {
		if ($existing === null) {
			return null;
		}

		$before = (array)$existing;
		if (method_exists($existing, 'getObject') === true) {
			$before = (array)$existing->getObject();
		}

		return $before;
	}//end policyData()
}//end trait
