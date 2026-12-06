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

		try {
			$saved = $this->objectService()->saveObject(
				$data,
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schemaId), uuid: $uuid),
				_rbac: false,
				_multitenancy: false
			);

			return $this->asArray(row: $saved);
		} catch (Throwable $e) {
			$this->logger->error('ContractSystemStore: save failed', ['error' => $e->getMessage()]);
			return null;
		}//end try
	}//end save()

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
		[$registerId, $schemaId] = $this->contractService->getRegisterAndSchema();
		$rows = $this->objectService()->findAll(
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
	 * OpenRegister's object service.
	 *
	 * @return mixed
	 */
	private function objectService(): mixed {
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
