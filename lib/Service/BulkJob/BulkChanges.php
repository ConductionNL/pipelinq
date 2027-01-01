<?php

/**
 * Pipelinq BulkChanges.
 *
 * The caller's bulk changes to clients and contacts, and undoing one of them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BulkJob;

use DateTimeImmutable;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversalInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;
use OCA\OpenRegister\Service\BulkJob\ReversalRequest;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;

/**
 * Lists a user's own bulk changes to clients and contacts and undoes them.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
class BulkChanges {
	/**
	 * Constructor.
	 *
	 * @param BulkJobMapperInterface   $jobs      OpenRegister's bulk jobs.
	 * @param BulkJobRows              $rows      Turns jobs into page rows.
	 * @param BulkJobReversalInterface $reversal  Starts the reversal of a job.
	 * @param BulkJobServiceInterface  $service   Commits a previewed job.
	 * @param IAppConfig               $appConfig The app config holding the register and schema ids.
	 */
	public function __construct(
		private BulkJobMapperInterface $jobs,
		private BulkJobRows $rows,
		private BulkJobReversalInterface $reversal,
		private BulkJobServiceInterface $service,
		private IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The user's bulk changes to clients and contacts, newest first.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	public function list(string $uid): array {
		$jobs = $this->jobs->findJobsOf(startedBy: $uid, query: new ListQuery(limit: ListQuery::UNBOUNDED));

		return $this->rowsOf(jobs: array_map(static fn (BulkJob $job): array => $job->jsonSerialize(), $jobs));
	}//end list()

	/**
	 * The row of one of the user's own jobs: what an undo would change, and whether it is still open.
	 *
	 * @param string $uid The user.
	 * @param int    $id  The bulk job id.
	 *
	 * @return array<string, mixed>|null The row, or null when it is not the user's or not a client or contact job.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	public function row(string $uid, int $id): ?array {
		$job = $this->owned(uid: $uid, id: $id);
		if ($job === null) {
			return null;
		}

		return $this->rowsOf(jobs: [$job->jsonSerialize()])[0] ?? null;
	}//end row()

	/**
	 * Reverse one of the user's own jobs and commit the reversal with the reason.
	 *
	 * @param string $uid    The user.
	 * @param int    $id     The bulk job id.
	 * @param string $reason The reason.
	 *
	 * @return array<string, mixed> The committed reversal job, or `error` (`not_found`, `not_undoable`) with the row's `until`.
	 *
	 * @throws BulkJobRefusedException When OpenRegister refuses the reversal.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	public function undo(string $uid, int $id, string $reason): array {
		$job = $this->owned(uid: $uid, id: $id);
		$row = null;
		if ($job !== null) {
			$row = $this->rowsOf(jobs: [$job->jsonSerialize()])[0] ?? null;
		}

		if ($job === null || $row === null) {
			return ['error' => 'not_found'];
		}

		if ($row['canUndo'] !== true) {
			return ['error' => 'not_undoable', 'until' => $row['until']];
		}

		$reversal = $this->reversal->reverse(request: new ReversalRequest(original: $job, actorUid: $uid, justification: $reason));

		return $this->service->commit(job: $reversal, justification: $reason)->jsonSerialize();
	}//end undo()

	/**
	 * A job the user started, or null.
	 *
	 * @param string $uid The user.
	 * @param int    $id  The bulk job id.
	 *
	 * @return BulkJob|null The job.
	 */
	private function owned(string $uid, int $id): ?BulkJob {
		try {
			$job = $this->jobs->find($id);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($job->getStartedBy() !== $uid) {
			return null;
		}

		return $job;
	}//end owned()

	/**
	 * Page rows for serialised jobs of the client and contact schemas.
	 *
	 * @param array<int, array<string, mixed>> $jobs The serialised jobs.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsOf(array $jobs): array {
		return $this->rows->rows(
			jobs: $jobs,
			register: $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', ''),
			schemas: [
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', ''),
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', ''),
			],
			now: new DateTimeImmutable()
		);
	}//end rowsOf()
}//end class
