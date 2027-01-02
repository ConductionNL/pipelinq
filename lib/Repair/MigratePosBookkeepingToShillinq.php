<?php

/**
 * Pipelinq MigratePosBookkeepingToShillinq.
 *
 * Idempotent, fail-safe repair step that drains the retired POS bookkeeping
 * surface onto the shillinq integration (cross-app contract #3,
 * pipelinq-bookkeeping-to-shillinq). It NEVER deletes data — neither the
 * retired posJournalEntryOutbound records nor the glAccountMapping profiles are
 * removed; they become inert once the delegated path is live.
 *
 * For each in-flight posJournalEntryOutbound (status pending / failed / staged /
 * draft — anything not already posted) it re-raises the journal entry through
 * the ADR-019 integration registry using the record's ORIGINAL
 * SHA256(zReport.uuid + reportDate) idempotency key, so shillinq de-duplicates
 * against any journal the old hard-coded /api/JournalEntry POST already created.
 * For records already posted it projects the shillinq journal id +
 * bookkeepingStatus=raised onto the parent posZReport and leaves the outbound
 * record untouched (read-only).
 *
 * The step is re-runnable: a Z-report whose projection is already `raised` is
 * skipped, and an unreachable shillinq leaves the projection `pending` without
 * failing the upgrade — the periodic PosRetryBackoffJob then drains the rest.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\PosBookkeepingServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * One-shot, re-runnable repair step that migrates in-flight POS journal entries
 * onto the shillinq registry path and projects posted ones onto the Z-report.
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-005
 */
class MigratePosBookkeepingToShillinq implements IRepairStep {
	use ResolvesRegister;
	use CastingPayloadToArray;
	use ContainerObjectServiceLookup;
	use \OCA\Pipelinq\Repair\Support\RunsUnderSystemIdentity;

	/**
	 * Schema slug of the retired outbound journal-entry record (read-only source).
	 *
	 * @var string
	 */
	private const OUTBOUND_SCHEMA = 'posJournalEntryOutbound';

	/**
	 * Schema slug of the Z-report (projection target).
	 *
	 * @var string
	 */
	private const ZREPORT_SCHEMA = 'posZReport';

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IAppConfig $appConfig The app config.
	 * @param ContainerInterface $container The DI container (OR ObjectService).
	 * @param PosBookkeepingServiceInterface $service The bookkeeping service (registry raise).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly PosBookkeepingServiceInterface $service,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 * @spec openspec/specs/time-approval-workflow/spec.md#requirement-approved-time-entries-are-emitted-to-shillinqs-time-intake
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate POS bookkeeping (GL mapping + outbound journal) to the shillinq integration registry';
	}//end getName()

	/**
	 * Run the migration.
	 *
	 * Fail-safe: every failure is caught and reported as a warning; the upgrade
	 * is never failed, even when shillinq is unreachable. Re-runnable: already
	 * raised Z-reports are skipped and pending ones are left for the retry job.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-005
	 */
	#[Override]
	public function run(IOutput $output): void {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$output->warning('OpenRegister not installed — skipping POS bookkeeping migration.');
			return;
		}

		$register = $this->resolvedRegisterId();
		if ($register === '') {
			$output->warning('Pipelinq register not configured — skipping POS bookkeeping migration.');
			return;
		}

		$objectService = $this->resolveObjectService();
		if ($objectService === null) {
			$output->warning('OpenRegister ObjectService unavailable — skipping POS bookkeeping migration.');
			return;
		}

		// Under a system identity: an upgrade has no session, and OpenRegister
		// refuses the write for 'Anonymous'. Without it this migration moves
		// nothing and says so only in a warning, which does not fail an upgrade.
		$this->withSystemIdentity(
			objectService: $objectService,
			work: function () use ($objectService, $register, $output): void {
				$this->runInner(objectService: $objectService, register: $register, output: $output);
			}
		);
	}//end run()

	/**
	 * The migration itself.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $register The register slug.
	 * @param IOutput $output Progress reporting.
	 *
	 * @return void
	 */
	private function runInner(object $objectService, string $register, IOutput $output): void {
		$outbounds = $this->readAll(objectService: $objectService, register: $register, schema: self::OUTBOUND_SCHEMA);
		if ($outbounds === []) {
			$output->info('POS bookkeeping migration: no outbound journal records to migrate.');
			return;
		}

		$zReportsById = $this->indexZReports(objectService: $objectService, register: $register);

		$counts = $this->migrateAll(
			store: ['objectService' => $objectService, 'register' => $register],
			records: ['outbounds' => $outbounds, 'zReportsById' => $zReportsById]
		);
		$this->reportMigration(output: $output, counts: $counts);
	}//end runInner()

	/**
	 * Migrate every outbound record, counting the outcomes.
	 *
	 * @param array{objectService: object, register: string} $store   OpenRegister's ObjectService and the register slug.
	 * @param array{outbounds: array<int, array<string, mixed>>, zReportsById: array<string, mixed>} $records The outbound journal
	 *        records and the Z-reports, keyed by id.
	 *
	 * @return array{raised: int, projected: int, pending: int}
	 */
	private function migrateAll(array $store, array $records): array {
		$counts = ['raised' => 0, 'projected' => 0, 'pending' => 0];
		foreach ($records['outbounds'] as $outbound) {
			$result = $this->migrateOne(
				store: $store,
				records: ['outbound' => $outbound, 'zReportsById' => $records['zReportsById']]
			);
			if (array_key_exists($result, $counts) === true) {
				$counts[$result]++;
			}
		}

		return $counts;
	}//end migrateAll()

	/**
	 * Report the migration's outcome to the output and the log.
	 *
	 * @param IOutput                                         $output Progress reporting.
	 * @param array{raised: int, projected: int, pending: int} $counts The outcome counts.
	 *
	 * @return void
	 */
	private function reportMigration(IOutput $output, array $counts): void {
		$output->info(
			sprintf(
				'POS bookkeeping migration: %d re-raised, %d posted-projected, %d left pending for retry. '
				. 'No glAccountMapping / posJournalEntryOutbound data was deleted. '
				. 'One-off: export the glAccountMapping VAT->GL profiles into shillinq\'s GL configuration manually.',
				$counts['raised'],
				$counts['projected'],
				$counts['pending']
			)
		);
		$this->logger->info(
			'POS bookkeeping migration completed',
			['raised' => $counts['raised'], 'projected' => $counts['projected'], 'pending' => $counts['pending']]
		);
	}//end reportMigration()

	/**
	 * Migrate a single outbound record onto the Z-report projection / registry.
	 *
	 * @param array{objectService: object, register: string} $store The OR object service and the register id/slug.
	 * @param array{outbound: array<string, mixed>, zReportsById: array<string, array>} $records The outbound record and the
	 *        Z-reports indexed by id + slug.
	 *
	 * @return string One of 'raised', 'projected', 'pending', 'skipped'.
	 */
	private function migrateOne(array $store, array $records): string {
		['outbound' => $outbound, 'zReportsById' => $zReportsById] = $records;
		$zReport = $this->parentZReport(outbound: $outbound, zReportsById: $zReportsById);
		if ($zReport === null) {
			return 'skipped';
		}

		// Already migrated on a prior run — never re-raise a raised projection.
		if ((string)($zReport['bookkeepingStatus'] ?? '') === 'raised') {
			return 'skipped';
		}

		$status = (string)($outbound['status'] ?? '');
		$idempotencyKey = (string)($outbound['idempotencyKey'] ?? '');

		if ($status === 'posted') {
			// Project the already-posted outcome onto the Z-report; leave the
			// outbound record read-only (never dropped).
			$journalId = (string)($outbound['shillinqJournalEntryId'] ?? $idempotencyKey);
			$this->projectPosted(store: $store, posted: ['zReport' => $zReport, 'journalEntryId' => $journalId]);
			return 'projected';
		}

		return $this->reraise(zReport: $zReport, idempotencyKey: $idempotencyKey);
	}//end migrateOne()

	/**
	 * Find the parent Z-report of an outbound record, warning when it is gone.
	 *
	 * @param array<string, mixed> $outbound The outbound record.
	 * @param array<string, array> $zReportsById The Z-reports indexed by id + slug.
	 *
	 * @return array<string, mixed>|null The Z-report, or null when not found.
	 */
	private function parentZReport(array $outbound, array $zReportsById): ?array {
		$zReportRef = (string)($outbound['zReport'] ?? '');
		$zReport = $zReportsById[$zReportRef] ?? null;
		if ($zReport === null) {
			$this->logger->warning(
				'POS bookkeeping migration: parent Z-report not found for outbound',
				['zReportRef' => $zReportRef]
			);
		}

		return $zReport;
	}//end parentZReport()

	/**
	 * Re-raise an in-flight outbound through the registry with its original key.
	 *
	 * In-flight means pending / failed / staged / draft; the original
	 * idempotency key lets shillinq de-duplicate.
	 *
	 * @param array<string, mixed> $zReport The Z-report.
	 * @param string $idempotencyKey The outbound's idempotency key.
	 *
	 * @return string 'raised' or 'pending'.
	 */
	private function reraise(array $zReport, string $idempotencyKey): string {
		$result = $this->service->dispatchRaise(zReport: $zReport, idempotencyKey: $idempotencyKey);
		if ((string)($result['bookkeepingStatus'] ?? '') === 'raised') {
			return 'raised';
		}

		return 'pending';
	}//end reraise()

	/**
	 * Project an already-posted outcome onto the parent Z-report.
	 *
	 * @param array{objectService: object, register: string} $store  The OR object service and the register id/slug.
	 * @param array{zReport: array<string, mixed>, journalEntryId: string} $posted The Z-report and the shillinq journal id.
	 *
	 * @return void
	 */
	private function projectPosted(array $store, array $posted): void {
		['objectService' => $objectService, 'register' => $register] = $store;
		['zReport' => $zReport, 'journalEntryId' => $journalEntryId] = $posted;
		$zReport['bookkeepingStatus'] = 'raised';
		$zReport['shillinqJournalEntryId'] = $journalEntryId;
		unset($zReport['@self']);

		try {
			$objectService
				->setRegister($register)
				->setSchema(self::ZREPORT_SCHEMA)
				->saveObject(
					object: $zReport,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $register, schema: self::ZREPORT_SCHEMA),
						uuid: (string)($zReport['id'] ?? $zReport['uuid'] ?? '')
					)
				);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'POS bookkeeping migration: failed to project posted outcome onto Z-report',
				['exception' => $e->getMessage()]
			);
		}
	}//end projectPosted()

	/**
	 * Index every posZReport by both its id and its slug for FK resolution.
	 *
	 * @param object $objectService The OR object service.
	 * @param string $register The register id/slug.
	 *
	 * @return array<string, array<string, mixed>> Z-reports keyed by id and slug.
	 */
	private function indexZReports(object $objectService, string $register): array {
		$rows = $this->readAll(objectService: $objectService, register: $register, schema: self::ZREPORT_SCHEMA);
		$index = [];
		foreach ($rows as $row) {
			$id = (string)($row['id'] ?? $row['uuid'] ?? '');
			$slug = (string)($row['@self']['slug'] ?? '');

			if ($id !== '') {
				$index[$id] = $row;
			}

			if ($slug !== '') {
				$index[$slug] = $row;
			}
		}

		return $index;
	}//end indexZReports()

	/**
	 * Read every object of a schema in the register (setRegister->setSchema->findAll).
	 *
	 * @param object $objectService The OR object service.
	 * @param string $register The register id/slug.
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>> The objects as plain arrays.
	 */
	private function readAll(object $objectService, string $register, string $schema): array {
		try {
			$rows = $objectService
				->setRegister($register)
				->setSchema($schema)
				->findAll([]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'POS bookkeeping migration: failed to read objects',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return [];
		}

		$out = [];
		foreach (($rows ?? []) as $row) {
			$out[] = $this->toArray(object: $row);
		}

		return $out;
	}//end readAll()

	/**
	 * Resolve the OpenRegister ObjectService, or null when unavailable.
	 *
	 * @return object|null The object service, or null.
	 */
	private function resolveObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'POS bookkeeping migration: OpenRegister ObjectService not resolvable', errorKey: 'exception');
	}//end resolveObjectService()
}//end class
