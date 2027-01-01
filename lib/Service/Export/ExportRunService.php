<?php

/**
 * Pipelinq ExportRunService.
 *
 * Creates and maintains the immutable per-run audit record (exportRun) and its
 * per-schema structure snapshots (exportSchemaSnapshot): pending creation,
 * status transitions, row/byte/file counts, file manifest, watermark range and
 * error state (ADR-009 audit).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use OCA\Pipelinq\Kernel\Contracts\ExportRunServiceInterface;
use OCP\AppFramework\OCS\OCSNotFoundException;
use Override;

/**
 * Lifecycle + audit management for export runs and schema snapshots.
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-010
 */
class ExportRunService extends AbstractExportService implements ExportRunServiceInterface {
	/**
	 * The exportRun schema config key.
	 *
	 * @var string
	 */
	private const RUN_SCHEMA_KEY = 'exportRun_schema';

	/**
	 * Run list filters passed on to the store: request name => stored name.
	 *
	 * @var array<string, string>
	 */
	private const RUN_FILTERS = ['job_id' => 'jobId', 'status' => 'status'];

	/**
	 * The exportSchemaSnapshot schema config key.
	 *
	 * @var string
	 */
	private const SNAPSHOT_SCHEMA_KEY = 'exportSchemaSnapshot_schema';

	/**
	 * Create a pending run for a job.
	 *
	 * @param array<string, mixed> $job The export job configuration.
	 * @param string|null $watermarkFrom The previous run's watermarkTo (incremental).
	 *
	 * @return array<string, mixed> The created exportRun.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-010
	 */
	#[Override]
	public function createPendingRun(array $job, ?string $watermarkFrom = null): array {
		$datasets = ($job['sourceSchemas'] ?? []);
		if (is_array($datasets) === false) {
			$datasets = [];
		}

		$run = [
			'jobId' => (string)($job['id'] ?? $job['uuid'] ?? ''),
			'status' => 'pending',
			'modeUsed' => (string)($job['mode'] ?? 'full'),
			'watermarkFrom' => $watermarkFrom,
			'fileManifestJson' => [],
			'fileCountExpected' => count($datasets),
		];

		return $this->saveObjectData(schemaKey: self::RUN_SCHEMA_KEY, data: $run, id: null);
	}//end createPendingRun()

	/**
	 * Find a run by id (scoped to this app's exportRun schema).
	 *
	 * @param string $runId The run UUID.
	 *
	 * @return array<string, mixed> The run.
	 *
	 * @throws OCSNotFoundException When the run does not exist.
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
	 */
	#[Override]
	public function getRun(string $runId): array {
		$run = $this->findObjectById(schemaKey: self::RUN_SCHEMA_KEY, id: $runId);
		if ($run === null) {
			throw new OCSNotFoundException('Export run not found.');
		}

		return $run;
	}//end getRun()

	/**
	 * List runs with optional filters (job/status/date range), newest first.
	 *
	 * @param array<string, mixed> $filters job_id, status, date_from, date_to.
	 *
	 * @return array<int, array<string, mixed>> The matching runs.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-011-01
	 */
	#[Override]
	public function listRuns(array $filters = []): array {
		$runs = $this->findAllObjects(schemaKey: self::RUN_SCHEMA_KEY, filters: $this->runFilters(filters: $filters));

		$dateFrom = (string)($filters['date_from'] ?? '');
		$dateTo = (string)($filters['date_to'] ?? '');
		if ($dateFrom !== '' || $dateTo !== '') {
			$runs = $this->filterByDate(runs: $runs, range: ['from' => $dateFrom, 'to' => $dateTo]);
		}

		usort($runs, static fn (array $a, array $b): int => strcmp((string)($b['startedAt'] ?? ''), (string)($a['startedAt'] ?? '')));

		return $runs;
	}//end listRuns()

	/**
	 * The stored-object filters of a run list request: the job and the
	 * status, each under its stored name and only when not blank.
	 *
	 * @param array<string, mixed> $filters The request's filters.
	 *
	 * @return array<string, string>
	 */
	private function runFilters(array $filters): array {
		$objectFilters = [];
		foreach (self::RUN_FILTERS as $requested => $stored) {
			if (isset($filters[$requested]) === true && (string)$filters[$requested] !== '') {
				$objectFilters[$stored] = (string)$filters[$requested];
			}
		}

		return $objectFilters;
	}//end runFilters()

	/**
	 * Mark a run as running and stamp startedAt.
	 *
	 * @param string $runId The run UUID.
	 *
	 * @return array<string, mixed> The updated run.
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
	 */
	public function markRunning(string $runId): array {
		$run = $this->getRun(runId: $runId);
		$run['status'] = 'running';
		$run['startedAt'] = $this->now();

		return $this->saveObjectData(schemaKey: self::RUN_SCHEMA_KEY, data: $run, id: $runId);
	}//end markRunning()

	/**
	 * Mark a run as skipped due to an overlapping run for the same job.
	 *
	 * @param string $runId The run UUID.
	 * @param string $reason The skip reason.
	 *
	 * @return array<string, mixed> The updated run.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-004-03
	 */
	public function markSkippedOverlap(string $runId, string $reason): array {
		$run = $this->getRun(runId: $runId);
		$run['status'] = 'skipped_overlap';
		$run['endedAt'] = $this->now();
		$run['errorMessage'] = $reason;

		return $this->saveObjectData(schemaKey: self::RUN_SCHEMA_KEY, data: $run, id: $runId);
	}//end markSkippedOverlap()

	/**
	 * Complete a run with final outcome, counts, manifest and watermark.
	 *
	 * @param string $runId The run UUID.
	 * @param array<string, mixed> $outcome status, rowCount, byteCount, fileCount,
	 *                                      manifest, watermarkTo, destinationAck, errorMessage.
	 *
	 * @return array<string, mixed> The completed run.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-010-01
	 */
	public function completeRun(string $runId, array $outcome): array {
		$run = $this->getRun(runId: $runId);

		$run['status'] = (string)($outcome['status'] ?? 'failed');
		$run['endedAt'] = $this->now();
		$run['rowCount'] = (int)($outcome['rowCount'] ?? 0);
		$run['byteCount'] = (int)($outcome['byteCount'] ?? 0);
		$run['fileCount'] = (int)($outcome['fileCount'] ?? 0);
		$run['fileManifestJson'] = ($outcome['manifest'] ?? []);

		if (array_key_exists('watermarkTo', $outcome) === true) {
			$run['watermarkTo'] = $outcome['watermarkTo'];
		}

		if (array_key_exists('destinationAck', $outcome) === true) {
			$run['destinationAck'] = $outcome['destinationAck'];
		}

		if (array_key_exists('errorMessage', $outcome) === true) {
			$run['errorMessage'] = $outcome['errorMessage'];
		}

		return $this->saveObjectData(schemaKey: self::RUN_SCHEMA_KEY, data: $run, id: $runId);
	}//end completeRun()

	/**
	 * Persist a per-schema structure snapshot for a run.
	 *
	 * @param string $runId The run UUID.
	 * @param string $schemaName The pipelinq schema name.
	 * @param array<string, string> $columnDefinitions The column => type map.
	 * @param array<int, string> $comparedToPrevious The detected drift list.
	 *
	 * @return array<string, mixed> The created snapshot.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-009
	 */
	public function createSnapshot(
		string $runId,
		string $schemaName,
		array $columnDefinitions,
		array $comparedToPrevious = [],
	): array {
		$snapshot = [
			'runId' => $runId,
			'pipelinqSchemaName' => $schemaName,
			'columnDefinitionsJson' => $columnDefinitions,
			'comparedToPrevious' => $comparedToPrevious,
		];

		return $this->saveObjectData(schemaKey: self::SNAPSHOT_SCHEMA_KEY, data: $snapshot, id: null);
	}//end createSnapshot()

	/**
	 * List the schema snapshots for a run.
	 *
	 * @param string $runId The run UUID.
	 *
	 * @return array<int, array<string, mixed>> The snapshots.
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
	 */
	#[Override]
	public function listSnapshots(string $runId): array {
		return $this->findAllObjects(
			schemaKey: self::SNAPSHOT_SCHEMA_KEY,
			filters: ['runId' => $runId]
		);
	}//end listSnapshots()

	/**
	 * The latest snapshot for a schema across this job's prior runs, if any.
	 *
	 * Used by the export worker to compute schema drift relative to the most
	 * recent capture of the same schema.
	 *
	 * @param string $jobId The job UUID.
	 * @param string $schemaName The schema name.
	 *
	 * @return array<string, mixed>|null The previous snapshot, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-009
	 */
	public function findPreviousSnapshot(string $jobId, string $schemaName): ?array {
		$runs = $this->listRuns(filters: ['job_id' => $jobId]);

		foreach ($runs as $run) {
			$runId = (string)($run['id'] ?? $run['uuid'] ?? '');
			if ($runId === '') {
				continue;
			}

			foreach ($this->listSnapshots(runId: $runId) as $snapshot) {
				if ((string)($snapshot['pipelinqSchemaName'] ?? '') === $schemaName) {
					return $snapshot;
				}
			}
		}

		return null;
	}//end findPreviousSnapshot()

	/**
	 * Most recent succeeded run for a job (for the incremental watermark).
	 *
	 * @param string $jobId The job UUID.
	 *
	 * @return array<string, mixed>|null The last succeeded run, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-006-01
	 */
	#[Override]
	public function lastSucceededRun(string $jobId): ?array {
		$runs = $this->listRuns(filters: ['job_id' => $jobId, 'status' => 'succeeded']);
		if ($runs === []) {
			return null;
		}

		return $runs[0];
	}//end lastSucceededRun()

	/**
	 * Filter runs to a startedAt date range (inclusive bounds, ISO comparison).
	 *
	 * @param array<int, array<string, mixed>>   $runs  The runs.
	 * @param array{from: string, to: string} $range The lower and upper bounds (ISO, each optional).
	 *
	 * @return array<int, array<string, mixed>> The filtered runs.
	 */
	private function filterByDate(array $runs, array $range): array {
		$filtered = [];
		foreach ($runs as $run) {
			if ($this->startedWithin(started: (string)($run['startedAt'] ?? ''), range: $range) === true) {
				$filtered[] = $run;
			}
		}

		return $filtered;
	}//end filterByDate()

	/**
	 * Whether a start stamp lies inside the bounds; a run with no stamp fails any bound.
	 *
	 * @param string                          $started The run's startedAt.
	 * @param array{from: string, to: string} $range   The lower and upper bounds, each optional.
	 *
	 * @return bool True when the run is in range.
	 */
	private function startedWithin(string $started, array $range): bool {
		return $this->notBefore(started: $started, from: $range['from']) === true
			&& $this->notAfter(started: $started, until: $range['to']) === true;
	}//end startedWithin()

	/**
	 * Whether a start stamp lies at or after a lower bound; an empty bound admits every run.
	 *
	 * @param string $started The run's startedAt.
	 * @param string $from    The lower bound.
	 *
	 * @return bool True when the run starts at or after the bound.
	 */
	private function notBefore(string $started, string $from): bool {
		return $from === '' || ($started !== '' && strcmp($started, $from) >= 0);
	}//end notBefore()

	/**
	 * Whether a start stamp lies at or before an upper bound; an empty bound admits every run.
	 *
	 * @param string $started The run's startedAt.
	 * @param string $until   The upper bound.
	 *
	 * @return bool True when the run starts at or before the bound.
	 */
	private function notAfter(string $started, string $until): bool {
		return $until === '' || ($started !== '' && strcmp($started, $until) <= 0);
	}//end notAfter()
}//end class
