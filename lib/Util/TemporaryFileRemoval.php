<?php

/**
 * Pipelinq TemporaryFileRemoval.
 *
 * Deletes a temporary file a service wrote for a task, logging a failure
 * instead of throwing it.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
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
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use OCP\Files\File;
use Throwable;

/**
 * The using class holds a Psr\Log\LoggerInterface as `$this->logger`.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TemporaryFileRemoval {

	/**
	 * Delete a temporary file; a failure is logged with the given message, never thrown.
	 *
	 * @param File|null $file    The file, or null when none was written.
	 * @param string    $failure The log message for a failed delete.
	 *
	 * @return void
	 */
	private function deleteTemporaryFile(?File $file, string $failure): void {
		if ($file === null) {
			return;
		}

		try {
			$file->delete();
		} catch (Throwable $e) {
			$this->logger->error($failure, ['exception' => $e->getMessage()]);
		}
	}//end deleteTemporaryFile()
}//end trait
