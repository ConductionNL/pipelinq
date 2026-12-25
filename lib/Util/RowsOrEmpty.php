<?php

/**
 * Pipelinq RowsOrEmpty.
 *
 * Reads OpenRegister rows as arrays; a failed read is logged and gives no rows.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared read helper of the portal and master-data repositories, which have no owning requirement
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use Psr\Log\LoggerInterface;

/**
 * Row reader for repositories that own a `$logger` and a `toArray()`.
 *
 * @property LoggerInterface $logger The logger.
 *
 * @spec exclude shared read helper of the portal and master-data repositories, which have no owning requirement
 */
trait RowsOrEmpty {

	/**
	 * The rows a read returns as arrays, or [] when the read throws (logged as a warning).
	 *
	 * @param callable             $fetch   Runs the read.
	 * @param string               $failure The log line when the read fails.
	 * @param array<string, mixed> $context The log context; the exception message is added.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsOrEmpty(callable $fetch, string $failure, array $context): array {
		try {
			$results = $fetch();
		} catch (\Throwable $e) {
			$this->logger->warning($failure, [...$context, 'exception' => $e->getMessage()]);
			return [];
		}

		$objects = [];
		foreach (($results ?? []) as $result) {
			$objects[] = $this->toArray(object: $result);
		}

		return $objects;
	}//end rowsOrEmpty()
}//end trait
