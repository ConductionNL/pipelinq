<?php

/**
 * Pipelinq ExportRunController.
 *
 * Read + retry API for the immutable export-run audit trail: filtered run list,
 * full run detail (manifest + schema snapshots) and a retry action that
 * re-enqueues a fresh pending run from a failed run's job. Every endpoint is
 * gated to the export-analyst group or a Nextcloud admin via ExportAccessPolicy
 * (ADR-005); reads/writes are scoped to this app's own register/schema, so a run
 * id belonging to another app resolves to a 404 (IDOR-safe). Generic run-object
 * CRUD is otherwise handled by OpenRegister's object API — these endpoints add
 * the filtering, snapshot join and retry the generic API cannot express.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-010
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\ExportAdminAction;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ExportAccessPolicyInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportJobServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ExportRunServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for export-run history + retry endpoints.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thin read/retry surface
 *  delegating to the run + job services behind one error-handling helper.
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011
 */
class ExportRunController extends Controller {
	use ExportAdminAction;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ExportRunServiceInterface $runs The run service.
	 * @param ExportJobServiceInterface $jobs The job service (retry).
	 * @param ExportAccessPolicyInterface $policy The export access policy.
	 * @param IUserSession $userSession The user session.
	 * @param IL10N $l10n The localization service.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		IRequest $request,
		private ExportRunServiceInterface $runs,
		private ExportJobServiceInterface $jobs,
		private ExportAccessPolicyInterface $policy,
		private IUserSession $userSession,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List export runs, filtered and newest-first.
	 *
	 * Accepts query params job_id, status, date_from, date_to.
	 *
	 * @return JSONResponse The matching runs.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011-01
	 */
	#[NoAdminRequired]
	public function listRuns(): JSONResponse {
		$filters = [
			'job_id' => (string)$this->request->getParam('job_id', ''),
			'status' => (string)$this->request->getParam('status', ''),
			'date_from' => (string)$this->request->getParam('date_from', ''),
			'date_to' => (string)$this->request->getParam('date_to', ''),
		];

		return $this->requireExportAdmin(
			action: fn (): array => ['runs' => $this->runs->listRuns(filters: $filters)],
			label: 'listRuns'
		);
	}//end listRuns()

	/**
	 * Show one export run with its file manifest and schema snapshots.
	 *
	 * @param string $id The run UUID.
	 *
	 * @return JSONResponse The run detail.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011-02
	 */
	#[NoAdminRequired]
	public function showRun(string $id): JSONResponse {
		return $this->requireExportAdmin(
			action: function () use ($id): array {
				$run = $this->runs->getRun(runId: $id);
				return [
					'run' => $run,
					'snapshots' => $this->runs->listSnapshots(runId: $id),
				];
			},
			label: 'showRun'
		);
	}//end showRun()

	/**
	 * Retry a failed (or partial) run by enqueuing a fresh pending run.
	 *
	 * Re-reads the originating job so the new run uses the current job config,
	 * and resolves the incremental watermark from the last succeeded run so a
	 * retry of an incremental export does not re-export already-shipped rows.
	 *
	 * @param string $id The run UUID to retry.
	 *
	 * @return JSONResponse The newly created pending run.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011-03
	 */
	#[NoAdminRequired]
	public function retryRun(string $id): JSONResponse {
		return $this->requireExportAdmin(
			action: fn (): array => $this->retry(id: $id),
			label: 'retryRun'
		);
	}//end retryRun()

	/**
	 * Queue a new run for a failed, partial or skipped run's job.
	 *
	 * @param string $id The run id.
	 *
	 * @return array{run: array<string, mixed>}
	 *
	 * @throws OCSBadRequestException When the run is not failed, partial or skipped.
	 */
	private function retry(string $id): array {
		$run = $this->runs->getRun(runId: $id);
		if (in_array((string)($run['status'] ?? ''), ['failed', 'partial', 'skipped_overlap'], true) === false) {
			throw new OCSBadRequestException('Only failed, partial or skipped runs can be retried.');
		}

		$job = $this->jobs->getJob(id: (string)($run['jobId'] ?? ''));

		return ['run' => $this->runs->createPendingRun(job: $job, watermarkFrom: $this->retryWatermark(job: $job))];
	}//end retry()

	/**
	 * Where an incremental job's retry starts: its last successful run's watermark; null for a full job or none.
	 *
	 * @param array<string, mixed> $job The export job.
	 *
	 * @return string|null
	 */
	private function retryWatermark(array $job): ?string {
		if ((string)($job['mode'] ?? 'full') !== 'incremental') {
			return null;
		}

		$previous = $this->runs->lastSucceededRun(jobId: (string)($job['id'] ?? $job['uuid'] ?? ''));
		$watermarkRaw = ($previous['watermarkTo'] ?? null);
		if ($watermarkRaw === null) {
			return null;
		}

		return (string)$watermarkRaw;
	}//end retryWatermark()
}//end class
