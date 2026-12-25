<?php

/**
 * Pipelinq BerichtenboxShred.
 *
 * Crypto-shreds Berichtenbox rows.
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
use OCA\Pipelinq\Kernel\AppIdentity;

/**
 * Crypto-shreds Berichtenbox rows.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BerichtenboxShred {

	/**
	 * Crypto-shred the rows of one schema that carry a BSN hash.
	 *
	 * @param string $schemaKey App config key of the schema.
	 * @param string $bsnHash   The BSN hash to match.
	 * @param string $shredBlob The opaque blob written over the BSN.
	 *
	 * @return int Number of rows shredded.
	 */
	private function shredSchema(string $schemaKey, string $bsnHash, string $shredBlob): int {
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		$registerId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($schemaId === '' || $registerId === '') {
			return 0;
		}

		$target = ['register' => $registerId, 'schema' => $schemaId, 'schemaKey' => $schemaKey];
		$rows = $this->findShredRows(target: $target, bsnHash: $bsnHash);

		$total = 0;
		foreach ($rows as $row) {
			if ($this->shredRow(row: $row, target: $target, shredBlob: $shredBlob) === true) {
				$total++;
			}
		}

		return $total;
	}//end shredSchema()

	/**
	 * Find the rows of a schema that carry a BSN hash ([] when the lookup fails).
	 *
	 * @param array{register: string, schema: string, schemaKey: string} $target  The register, schema and its config key.
	 * @param string                                                     $bsnHash The BSN hash to match.
	 *
	 * @return iterable<mixed>
	 */
	private function findShredRows(array $target, string $bsnHash): iterable {
		try {
			return $this->getObjectService()->findAll(
				config: ['filters' => ['register' => $target['register'], 'schema' => $target['schema'], 'bsnHash' => $bsnHash]]
			);
		} catch (\Throwable $e) {
			$this->logger->warning('cryptoShred lookup failed.', ['exception' => $e->getMessage(), 'schemaKey' => $target['schemaKey']]);
			return [];
		}
	}//end findShredRows()

	/**
	 * Overwrite one row's BSN with the shred blob and save it.
	 *
	 * @param mixed                                                      $row       The row.
	 * @param array{register: string, schema: string, schemaKey: string} $target    The register, schema and its config key.
	 * @param string                                                     $shredBlob The opaque blob written over the BSN.
	 *
	 * @return bool True when the row was shredded.
	 */
	private function shredRow(mixed $row, array $target, string $shredBlob): bool {
		$data = $this->toArray(object: $row);
		if ($data === null) {
			return false;
		}

		$data['bsn'] = $shredBlob;
		try {
			$this->getObjectService()->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
					uuid: $data['uuid'] ?? null
				)
			);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning('cryptoShred save failed.', ['exception' => $e->getMessage(), 'schemaKey' => $target['schemaKey']]);
			return false;
		}
	}//end shredRow()
}//end trait
