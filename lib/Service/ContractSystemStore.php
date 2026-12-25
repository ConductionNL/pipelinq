<?php

/**
 * Pipelinq ContractSystemStore.
 *
 * Contract reads and writes that run as the system, not as the session user:
 * the renewal engine runs from cron, where there is no user and OpenRegister
 * refuses every write as 'Anonymous', and the successor draft is the
 * consequence of a renew move OpenRegister has already authorised.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * System-level contract storage for the renewal engine and the successor draft.
 *
 * Only these two callers use it; a colleague's own edits keep going through
 * ContractService::save() under their own rights.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */
class ContractSystemStore {
	/**
	 * Constructor.
	 *
	 * @param ContractService    $contractService The configured register and contract schema.
	 * @param ContainerInterface $container       The DI container (ObjectService lookup).
	 * @param LoggerInterface    $logger          The logger.
	 */
	public function __construct(
		private ContractService $contractService,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save a contract as the system.
	 *
	 * @param array<string,mixed> $data The contract payload.
	 * @param string|null         $uuid The existing UUID, or null to create.
	 *
	 * @return array<string,mixed>|null The saved contract, or null on failure (logged).
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	public function save(array $data, ?string $uuid = null): ?array {
		[$registerId, $schemaId] = $this->contractService->getRegisterAndSchema();
		if ($registerId === '' || $schemaId === '') {
			return null;
		}

		if (isset($data['valuePerInterval']) === true) {
			$data['value'] = $data['valuePerInterval'];
		}

		$objects = $this->objectService();
		if ($objects === null) {
			$this->logger->warning('ContractSystemStore: OpenRegister is not installed, contract not saved');
			return null;
		}

		return $this->saveAsSystem(
			objects: $objects,
			data: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schemaId), uuid: $uuid)
		);
	}//end save()

	/**
	 * Write a contract with RBAC and multitenancy off; a failing write is logged and answers null.
	 *
	 * @param object              $objects OpenRegister's ObjectService.
	 * @param array<string,mixed> $data    The contract payload.
	 * @param ObjectSaveOptions   $options The register, schema and uuid.
	 *
	 * @return array<string,mixed>|null The saved contract, or null on failure.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	private function saveAsSystem(object $objects, array $data, ObjectSaveOptions $options): ?array {
		try {
			$saved = $objects->saveObject($data, $options, _rbac: false, _multitenancy: false);
			return $this->asArray(row: $saved);
		} catch (Throwable $e) {
			$this->logger->error('ContractSystemStore: save failed', ['error' => $e->getMessage()]);
			return null;
		}
	}//end saveAsSystem()

	/**
	 * Whether any contract names this one as its predecessor, across every owner.
	 *
	 * @param string $predecessorId The contract's id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	public function hasSuccessor(string $predecessorId): bool {
		$objects = $this->objectService();
		if ($objects === null) {
			// Nothing can be read, and save() writes nothing either, so no duplicate follows.
			return false;
		}

		[$registerId, $schemaId] = $this->contractService->getRegisterAndSchema();
		$rows = $objects->findAll(
			[
				'filters' => ['register' => $registerId, 'schema' => $schemaId, 'predecessorContractRef' => $predecessorId],
				'limit' => 10,
			],
			_rbac: false,
			_multitenancy: false
		);
		foreach ($rows as $row) {
			if ((string)($this->asArray(row: $row)['predecessorContractRef'] ?? '') === $predecessorId) {
				return true;
			}
		}

		return false;
	}//end hasSuccessor()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not installed.
	 *
	 * The renewal engine runs from cron; without OpenRegister it has nothing to
	 * save or read, so the store answers 'nothing' instead of failing the job.
	 *
	 * @return object|null
	 */
	private function objectService(): ?object {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			return null;
		}

		return $this->container->get('OCA\OpenRegister\Service\ObjectService');
	}//end objectService()

	/**
	 * An object entity or array as an array.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>
	 */
	private function asArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return (array)$row;
	}//end asArray()
}//end class
