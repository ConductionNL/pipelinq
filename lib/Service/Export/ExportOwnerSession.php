<?php

/**
 * Pipelinq ExportOwnerSession.
 *
 * Runs an operation as the owner of an export job, so a background run reads
 * only the objects its owner may read.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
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
 * @spec openspec/specs/data-portability/spec.md#requirement-every-schema-can-leave-in-an-open-format-req-dpe-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use RuntimeException;

/**
 * Acts as the user who created an export job for the length of one operation
 * and puts the previous user back afterwards, also when the operation fails.
 * The cron process has no session of its own, so without this a run reads with
 * whatever rights the process happens to have.
 *
 * @spec openspec/specs/data-portability/spec.md#requirement-every-schema-can-leave-in-an-open-format-req-dpe-001
 */
class ExportOwnerSession {
	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves the job's owner.
	 * @param IUserSession $userSession Holds the active user.
	 */
	public function __construct(
		private IUserManager $userManager,
		private IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Run an operation as the job's owner.
	 *
	 * @param array<string, mixed> $job       The export job; its `createdBy` is the owner.
	 * @param callable             $operation The operation to run as the owner.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @throws RuntimeException When the job has no owner or the owner no longer exists.
	 *
	 * @spec openspec/specs/data-portability/spec.md#requirement-every-schema-can-leave-in-an-open-format-req-dpe-001
	 */
	public function runAs(array $job, callable $operation): mixed {
		$owner = $this->ownerOf(job: $job);
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser($owner);
		try {
			return $operation();
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end runAs()

	/**
	 * The job's owner.
	 *
	 * @param array<string, mixed> $job The export job.
	 *
	 * @return IUser The owner.
	 *
	 * @throws RuntimeException When the job has no owner or the owner no longer exists.
	 */
	private function ownerOf(array $job): IUser {
		$ownerId = (string)($job['createdBy'] ?? '');
		$owner = null;
		if ($ownerId !== '') {
			$owner = $this->userManager->get($ownerId);
		}

		if ($owner === null) {
			throw new RuntimeException(sprintf('The owner of this export job ("%s") no longer exists, so the run was not started.', $ownerId));
		}

		return $owner;
	}//end ownerOf()
}//end class
