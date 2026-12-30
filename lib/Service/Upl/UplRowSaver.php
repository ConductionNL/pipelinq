<?php

/**
 * Pipelinq UplRowSaver.
 *
 * Saves one parsed UPL row to OpenRegister.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Upl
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
 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Upl;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves with RBAC and multitenancy off, because the import runs from occ.
 *
 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md
 */
class UplRowSaver {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                        $logger The logger.
	 * @param array{0: object, 1: string, 2: string} $target The ObjectService, register and schema.
	 *
	 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly array $target,
	) {
	}//end __construct()

	/**
	 * Save one row, logging a failed save.
	 *
	 * @param array<string, mixed>      $row      The parsed row.
	 * @param array<string, mixed>|null $existing The stored entry with the same URI, or null.
	 *
	 * @return bool Whether the save landed.
	 *
	 * @spec openspec/changes/archive/2026-11-28-product-service-catalogue-public/tasks.md
	 */
	public function save(array $row, array|null $existing): bool {
		try {
			$this->write(row: $row, uuid: $existing['id'] ?? null);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('UplListImporter: could not save ' . $row['uri'], ['exception' => $e->getMessage()]);
			return false;
		}
	}//end save()

	/**
	 * Save one row through the ObjectService, as the stored entry with this UUID or as a new one.
	 *
	 * @param array<string, mixed> $row  The parsed row.
	 * @param string|null          $uuid The UUID of the stored entry, or null for a new one.
	 *
	 * @return void
	 *
	 * @throws Throwable When the ObjectService refuses the save.
	 */
	private function write(array $row, string|null $uuid): void {
		[$objectService, $register, $schema] = $this->target;
		$objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end write()
}//end class
