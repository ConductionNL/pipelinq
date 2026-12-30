<?php

/**
 * Pipelinq BackfillLeadCloseDates.
 *
 * Repair step that gives leads closed before wonAt and closedAt existed the
 * moments the commercial dashboard reads ('Gewonnen deze maand', 'Gewonnen en
 * verloren'). The win and lose transitions stamp both fields from lead 1.17.0
 * on; a lead that was already won or lost carries neither.
 *
 * The moment a closed lead entered its stage is the best record of when it
 * closed, so a won lead gets wonAt and closedAt from stageEnteredAt and a lost
 * lead gets closedAt from it. Without stageEnteredAt the lead's last update is
 * used. A value already set is never overwritten.
 *
 * THIS STEP MUST RUN AFTER BackfillLeadRelations, which fills stageEnteredAt
 * for leads without one.
 *
 * Idempotent: a closed lead with its dates set, and every open lead, is
 * skipped, so a re-run is a no-op.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Repair\Support\ReadsSchemaRows;
use OCA\Pipelinq\Repair\Support\ResolvesObjectService;
use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use Override;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Backfills wonAt and closedAt on leads that were won or lost before the
 * transitions stamped them.
 *
 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
 */
class BackfillLeadCloseDates implements IRepairStep {
	use ResolvesRegister;
	use ReadsSchemaRows;
	use ResolvesObjectService;
	use FirstAdminUser;

	/**
	 * Most leads read in one pass (ReadsSchemaRows).
	 *
	 * @var int
	 */
	private const BATCH_LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig    App configuration (register and lead schema).
	 * @param ContainerInterface $container    Resolves OpenRegister's ObjectService.
	 * @param IGroupManager      $groupManager Finds the admin the saves act as.
	 * @param LoggerInterface    $logger       Logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name, shown by occ maintenance:repair.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
	 */
	#[Override]
	public function getName(): string {
		return 'Backfill when closed leads were won or lost';
	}//end getName()

	/**
	 * The fields a lead is missing, or an empty array when it needs none.
	 *
	 * @param array<string, mixed> $lead One stored lead.
	 *
	 * @return array<string, string> The wonAt / closedAt values to add.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
	 */
	public static function missingDates(array $lead): array {
		if (in_array(($lead['status'] ?? null), ['won', 'lost'], true) === false) {
			return [];
		}

		$moment = self::closeMoment(lead: $lead);
		if ($moment === null) {
			return [];
		}

		return self::blankDates(lead: $lead, moment: $moment);
	}//end missingDates()

	/**
	 * The close dates a closed lead lacks, each set to the close moment: `closedAt`, and `wonAt` for a won lead.
	 *
	 * @param array<string, mixed> $lead   The closed lead.
	 * @param string               $moment The moment it closed.
	 *
	 * @return array<string, string> The missing dates.
	 */
	private static function blankDates(array $lead, string $moment): array {
		$patch = [];
		if (self::isBlank(value: $lead['closedAt'] ?? null) === true) {
			$patch['closedAt'] = $moment;
		}

		if (($lead['status'] ?? null) === 'won' && self::isBlank(value: $lead['wonAt'] ?? null) === true) {
			$patch['wonAt'] = $moment;
		}

		return $patch;
	}//end blankDates()

	/**
	 * When a closed lead closed: its stage entry, else its last update.
	 *
	 * @param array<string, mixed> $lead One stored lead.
	 *
	 * @return string|null The moment, or null when the lead records none.
	 */
	private static function closeMoment(array $lead): ?string {
		$updated = null;
		$self = $lead['@self'] ?? null;
		if (is_array($self) === true) {
			$updated = ($self['updated'] ?? null);
		}

		$candidates = [($lead['stageEnteredAt'] ?? null), $updated];
		foreach ($candidates as $candidate) {
			if (self::isBlank(value: $candidate) === false) {
				return (string)$candidate;
			}
		}

		return null;
	}//end closeMoment()

	/**
	 * Whether a stored value is missing.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isBlank(mixed $value): bool {
		return is_string($value) === false || trim($value) === '';
	}//end isBlank()

	/**
	 * Run the repair step.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#requirement-a-lead-records-when-it-was-won-and-when-it-closed
	 */
	#[Override]
	public function run(IOutput $output): void {
		$register = $this->resolvedRegisterId();
		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($register === '' || $leadSchema === '') {
			$output->info('BackfillLeadCloseDates: pipelinq register or lead schema not configured, skipping');
			return;
		}

		$objectService = $this->objectServiceFor(output: $output);
		if ($objectService === null) {
			return;
		}

		$target = new SchemaWriteTarget(objectService: $objectService, register: $register, schema: $leadSchema, actingAdmin: $this->actingAdmin());
		$counts = $this->backfillAll(target: $target);
		$output->info(sprintf('BackfillLeadCloseDates: %d closed lead(s) backfilled, %d failed', $counts['fixed'], $counts['failed']));
	}//end run()

	/**
	 * Stamp the missing close dates on every lead of the target schema.
	 *
	 * @param SchemaWriteTarget $target The lead schema and the admin the saves act as.
	 *
	 * @return array{fixed: int, failed: int} The tallies.
	 */
	private function backfillAll(SchemaWriteTarget $target): array {
		$counts = ['fixed' => 0, 'failed' => 0];
		foreach ($this->readAll(target: $target) as $lead) {
			$uuid = (string)($lead['id'] ?? '');
			$patch = self::missingDates(lead: $lead);
			if ($uuid === '' || $patch === []) {
				continue;
			}

			$outcome = $this->saveLead(target: $target, lead: array_merge($lead, $patch));
			$counts[$outcome]++;
		}

		return $counts;
	}//end backfillAll()

	/**
	 * Save one lead without access checks, as the acting admin.
	 *
	 * @param SchemaWriteTarget    $target The lead schema and the admin the saves act as.
	 * @param array<string, mixed> $lead   The lead with its dates filled in.
	 *
	 * @return string 'fixed' when saved, 'failed' when the save threw.
	 */
	private function saveLead(SchemaWriteTarget $target, array $lead): string {
		$uuid = (string)$lead['id'];
		try {
			$target->objectService->saveObject(
				object: $lead,
				options: self::saveOptions(target: $target, uuid: $uuid),
				_rbac: false,
				_multitenancy: false
			);
			return 'fixed';
		} catch (Throwable $e) {
			$this->logger->error('BackfillLeadCloseDates: failed to save lead', ['uuid' => $uuid, 'error' => $e->getMessage()]);
			return 'failed';
		}
	}//end saveLead()

	/**
	 * Where a lead is saved and as whom.
	 *
	 * @param SchemaWriteTarget $target The lead schema and the admin the saves act as.
	 * @param string            $uuid   The lead's id.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private static function saveOptions(SchemaWriteTarget $target, string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $target->register, schema: $target->schema),
			uuid: $uuid,
			actor: new SaveActor(currentUser: $target->actingAdmin)
		);
	}//end saveOptions()
}//end class
