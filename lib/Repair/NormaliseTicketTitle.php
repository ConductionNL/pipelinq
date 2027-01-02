<?php

/**
 * Pipelinq NormaliseTicketTitle.
 *
 * Repair step that unwraps `ticket.title` values stored as a translation map
 * back into the plain string the three source schemas used.
 *
 * unify-ticket-supertype briefly declared `ticket.title` as `translatable`,
 * which made OpenRegister wrap every title written by the migration into a
 * locale map (`{"nl": "Inlogproblemen na update"}`). None of the three source
 * schemas (`request.title`, `complaint.title`, `contactmoment.subject`) were
 * translatable, so this is a shape regression rather than a feature: the
 * lossless-migration contract says field data survives unchanged. The flag is
 * gone from the schema; this step repairs the rows it already produced.
 *
 * Idempotent: a title that is already a string is left untouched, so a re-run
 * is a no-op.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\JsonSerializableToArray;
use OCA\Pipelinq\Repair\Support\SystemRowSaver;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: unwrap translation-map ticket titles into plain strings.
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
 */
class NormaliseTicketTitle implements IRepairStep {
	use JsonSerializableToArray;
	use FirstAdminUser;
	use SystemRowSaver;

	/**
	 * Preferred locale order when collapsing a translation map.
	 *
	 * The migration only ever wrote the instance locale, so in practice every
	 * map has exactly one key; the ordered list is a deterministic tie-break
	 * for the theoretical multi-locale row, and any other single key is taken
	 * as-is rather than dropped.
	 */
	private const LOCALE_PREFERENCE = ['nl', 'en'];

	/**
	 * Upper bound on rows fetched per ticket subtype.
	 *
	 * @var int
	 */
	private const BATCH_LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket` supertype.
	 * @param IGroupManager $groupManager Group manager, used to resolve an acting admin.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private TicketServiceInterface $ticketService,
		private IGroupManager $groupManager,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the repair step name.
	 *
	 * @return string Name.
	 * @spec openspec/specs/repair-steps/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Normalise ticket titles stored as translation maps into plain strings';
	}//end getName()

	/**
	 * Run the repair.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->ticketService->isConfigured() === false) {
			$output->info('Ticket surface not configured — skipping title normalisation.');
			return;
		}

		[$fetchRows, $saveRow] = $this->repairSteps();
		$counts = ['repaired' => 0, 'skipped' => 0];

		foreach (TicketServiceInterface::TYPES as $ticketType) {
			foreach ($this->normaliseRows(rows: $fetchRows($ticketType), save: $saveRow) as $outcome) {
				$counts[$outcome]++;
			}
		}

		$output->info(
			sprintf('Ticket titles normalised: %d rewritten, %d already plain.', $counts['repaired'], $counts['skipped'])
		);
	}//end run()

	/**
	 * Build the row reader and row writer the repair runs with.
	 *
	 * @return array{0: callable(string): array<mixed>, 1: callable(array<string, mixed>): mixed}
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function repairSteps(): array {
		$objectService = $this->ticketService->getObjectService();
		$register = $this->ticketService->getRegisterId();
		$schema = $this->ticketService->getSchemaId();
		$actingAdmin = $this->actingAdmin();

		return [
			$this->rowFetcher(objectService: $objectService, location: ['register' => $register, 'schema' => $schema]),
			$this->rowSaver(objectService: $objectService, target: ['register' => $register, 'schema' => $schema, 'actingAdmin' => $actingAdmin]),
		];
	}//end repairSteps()

	/**
	 * Build the reader that fetches all rows of one ticket subtype.
	 *
	 * @param ObjectServiceInterface                 $objectService The OR object service.
	 * @param array{register: string, schema: string} $location      The register and schema ids.
	 *
	 * @return callable(string): array<mixed>
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function rowFetcher(ObjectServiceInterface $objectService, array $location): callable {
		// Read with RBAC off for the same reason we write with it off: on the
		// CLI there is no session, so an RBAC-filtered findAll returns only
		// the handful of objects 'Anonymous' may read and the repair would
		// silently normalise a fraction of the rows.
		return static fn (string $ticketType): array => $objectService->findAll(
			config: [
				'filters' => [
					'register' => $location['register'],
					'schema' => $location['schema'],
					'ticketType' => $ticketType,
				],
				'limit' => self::BATCH_LIMIT,
			],
			_rbac: false,
			_multitenancy: false,
		);
	}//end rowFetcher()

	/**
	 * Normalise every row of one subtype and list the counters to raise.
	 *
	 * @param array<mixed> $rows The fetched rows.
	 * @param callable(array<string, mixed>): mixed $save The row writer.
	 *
	 * @return list<'repaired'|'skipped'> One counter per row that raised one.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function normaliseRows(array $rows, callable $save): array {
		$outcomes = [];
		foreach ($rows as $row) {
			$outcome = $this->normaliseRow(row: $row, save: $save);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end normaliseRows()

	/**
	 * Normalise one row's title.
	 *
	 * @param mixed $row The row as returned by the object service.
	 * @param callable(array<string, mixed>): mixed $save The row writer.
	 *
	 * @return 'repaired'|'skipped'|null The counter to raise, or null when neither applies.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function normaliseRow(mixed $row, callable $save): string|null {
		$data = $this->toArray(row: $row);
		if ($data === null) {
			return null;
		}

		if (is_array(($data['title'] ?? null)) === false) {
			return 'skipped';
		}

		return $this->rewriteTitle(data: $data, save: $save);
	}//end normaliseRow()

	/**
	 * Collapse a row's translation-map title and save the row.
	 *
	 * @param array<string, mixed> $data The row data; its `title` is the stored translation map.
	 * @param callable(array<string, mixed>): mixed $save The row writer.
	 *
	 * @return 'repaired'|null 'repaired' when saved, null when left untouched or the save failed.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function rewriteTitle(array $data, callable $save): string|null {
		$plain = $this->collapse(map: $data['title']);
		if ($plain === null) {
			$this->logger->warning('NormaliseTicketTitle: unusable title map, left untouched', ['uuid' => ($data['id'] ?? '')]);
			return null;
		}

		$data['title'] = $plain;

		// Same seam the app's writes use: OpenRegister hands date-times
		// back as `Y-m-d H:i:s`, which fails its own `format: date-time`
		// on the way in. Without this the save is rejected and the title
		// never lands.
		$data = $this->ticketService->sanitizeForSave(payload: $data);

		return $this->saveRow(data: $data, save: $save);
	}//end rewriteTitle()

	/**
	 * Save one normalised row, logging a failure.
	 *
	 * @param array<string, mixed> $data The row data.
	 * @param callable(array<string, mixed>): mixed $save The row writer.
	 *
	 * @return 'repaired'|null
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-lossless-migration-of-existing-records
	 */
	private function saveRow(array $data, callable $save): string|null {
		try {
			$save($data);
			return 'repaired';
		} catch (Throwable $e) {
			$this->logger->error(
				'NormaliseTicketTitle: failed to save ticket',
				['uuid' => ($data['id'] ?? ''), 'exception' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end saveRow()

	/**
	 * Collapse a translation map into the single string it wraps.
	 *
	 * @param array<string, mixed> $map The stored translation map.
	 *
	 * @return string|null The plain title, or null when no usable value exists.
	 */
	private function collapse(array $map): ?string {
		$preferred = [];
		foreach (self::LOCALE_PREFERENCE as $locale) {
			$preferred[] = ($map[$locale] ?? null);
		}

		return $this->firstText(values: array_merge($preferred, array_values($map)));
	}//end collapse()

	/**
	 * The first non-empty string among the values, or null.
	 *
	 * @param array<int, mixed> $values The candidate values, in order.
	 *
	 * @return string|null The first non-empty string, or null when there is none.
	 */
	private function firstText(array $values): ?string {
		foreach ($values as $value) {
			if (is_string($value) === true && $value !== '') {
				return $value;
			}
		}

		return null;
	}//end firstText()
}//end class
