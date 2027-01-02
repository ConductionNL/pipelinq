<?php

/**
 * Pipelinq NormalisePartyFormFields.
 *
 * Repair step for two client/contact form changes (pipelinq-forms-review):
 *
 * - D5: a party carried its language twice, `language` (ISO 639-1, from
 *   contact-channel-details) and `correspondenceLanguage` (BCP 47, from
 *   correspondence-language-per-party). The forms keep only
 *   `correspondenceLanguage`. A party that stated `language` and nothing in
 *   `correspondenceLanguage` keeps that statement: it is copied over. An ISO
 *   639-1 code is a valid BCP 47 language tag, so nothing is translated.
 * - D6: `client.industry` became a list of sectors. A stored string is
 *   wrapped into a one-item list, and an empty string becomes an empty list.
 *
 * Idempotent and non-destructive: `language` is never cleared, a set
 * `correspondenceLanguage` is never overwritten, and a list stays a list.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCA\Pipelinq\Util\SerialisedRows;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: one language field per party, and industry as a list.
 *
 * @spec openspec/specs/client-management/spec.md
 */
class NormalisePartyFormFields implements IRepairStep {
	use ResolvesRegister;
	use FirstAdminUser;
	use SerialisedRows;

	/**
	 * Upper bound on rows fetched per schema.
	 *
	 * @var int
	 */
	private const BATCH_LIMIT = 10000;

	/**
	 * The party schemas this step reshapes.
	 *
	 * @var string[]
	 */
	private const OBJECT_TYPES = ['client', 'contact'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Holds the register and schema ids.
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService.
	 * @param IGroupManager $groupManager Resolves an acting admin for the save.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the repair step name.
	 *
	 * @return string Name.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Copy a party language into correspondenceLanguage and wrap client industry into a list (idempotent)';
	}//end getName()

	/**
	 * The changes one stored party needs, or [] when it needs none.
	 *
	 * @param array<string,mixed> $row The stored party.
	 *
	 * @return array<string,mixed> The keys to write.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public static function patchFor(array $row): array {
		$patch = [];

		$language = trim((string)($row['language'] ?? ''));
		$correspondence = trim((string)($row['correspondenceLanguage'] ?? ''));
		if ($language !== '' && $correspondence === '') {
			$patch['correspondenceLanguage'] = strtolower($language);
		}

		if (array_key_exists('industry', $row) === true && is_string($row['industry']) === true) {
			$industry = trim($row['industry']);
			$patch['industry'] = [];
			if ($industry !== '') {
				$patch['industry'] = [$industry];
			}
		}

		return $patch;
	}//end patchFor()

	/**
	 * Run the repair.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$register = $this->resolvedRegisterId();
		if ($register === '') {
			$output->info('NormalisePartyFormFields: pipelinq register not configured, skipping');
			return;
		}

		$resolved = $this->resolveObjectService(output: $output);
		if ($resolved === []) {
			return;
		}

		$this->repairAll(objectService: $resolved[0], register: $register, output: $output);
	}//end run()

	/**
	 * Resolve OpenRegister's ObjectService, warning when it is unavailable.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return array<int, mixed> The service as a one-element list, or an empty list when unavailable.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function resolveObjectService(IOutput $output): array {
		try {
			return [$this->container->get('OCA\OpenRegister\Service\ObjectService')];
		} catch (Throwable $e) {
			$output->warning('NormalisePartyFormFields: OpenRegister ObjectService unavailable, skipping (' . $e->getMessage() . ')');
			return [];
		}
	}//end resolveObjectService()

	/**
	 * Repair every party type and report the totals.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $register The register id.
	 * @param IOutput $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function repairAll(object $objectService, string $register, IOutput $output): void {
		$actingAdmin = $this->actingAdmin();
		$totals = ['fixed' => 0, 'skipped' => 0, 'stuck' => 0];
		foreach (self::OBJECT_TYPES as $objectType) {
			foreach ($this->repairType(
				pass: ['objectService' => $objectService, 'register' => $register, 'actingAdmin' => $actingAdmin],
				objectType: $objectType
			) as $outcome) {
				$totals[$outcome]++;
			}
		}

		$this->reportTotals(output: $output, totals: $totals);
	}//end repairAll()

	/**
	 * Repair every stored party of one type.
	 *
	 * @param array{objectService: object, register: string, actingAdmin: IUser|null} $pass OpenRegister's ObjectService, the
	 *        register id and the admin to save as.
	 * @param string $objectType The party type.
	 *
	 * @return array<int, string> One outcome per row: `fixed`, `skipped` or `stuck`; empty when the type has no schema.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function repairType(array $pass, string $objectType): array {
		['objectService' => $objectService, 'register' => $register, 'actingAdmin' => $actingAdmin] = $pass;
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, "{$objectType}_schema", '');
		if ($schema === '') {
			return [];
		}

		$pass = ['objectService' => $objectService, 'register' => $register, 'schema' => $schema, 'actingAdmin' => $actingAdmin];
		$outcomes = [];
		foreach ($this->readAll(objectService: $objectService, register: $register, schema: $schema) as $row) {
			$outcomes[] = $this->repairRow(pass: $pass, row: $row);
		}

		return $outcomes;
	}//end repairType()

	/**
	 * Report the repair totals.
	 *
	 * @param IOutput $output Output.
	 * @param array{fixed: int, skipped: int, stuck: int} $totals The totals.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	private function reportTotals(IOutput $output, array $totals): void {
		$output->info(
			sprintf(
				'NormalisePartyFormFields: %d record(s) normalised, %d unchanged, %d failed to save',
				$totals['fixed'],
				$totals['skipped'],
				$totals['stuck']
			)
		);
	}//end reportTotals()

	/**
	 * The save options for one party: its schema, its uuid and the acting admin.
	 *
	 * @param array{objectService: object, register: string, schema: string, actingAdmin: IUser|null} $pass Where and as whom rows are saved.
	 * @param string $uuid The party's uuid.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(array $pass, string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $pass['register'], schema: $pass['schema']),
			uuid: $uuid,
			actor: new SaveActor(currentUser: $pass['actingAdmin'])
		);
	}//end saveOptions()

	/**
	 * Save one party's patch.
	 *
	 * @param array{objectService: object, register: string, schema: string, actingAdmin: IUser|null} $pass Where and as whom rows are saved.
	 * @param array<string,mixed> $row The stored party.
	 *
	 * @return string `fixed`, `skipped` or `stuck`.
	 */
	private function repairRow(array $pass, array $row): string {
		$uuid = (string)($row['id'] ?? '');
		$patch = self::patchFor(row: $row);
		if ($uuid === '' || $patch === []) {
			return 'skipped';
		}

		try {
			$pass['objectService']->saveObject(
				object: array_merge($row, $patch),
				options: $this->saveOptions(pass: $pass, uuid: $uuid),
				_rbac: false,
				_multitenancy: false
			);

			return 'fixed';
		} catch (Throwable $e) {
			$this->logger->warning(
				'NormalisePartyFormFields: failed to save record',
				['uuid' => $uuid, 'schema' => $pass['schema'], 'error' => $e->getMessage()]
			);

			return 'stuck';
		}
	}//end repairRow()

	/**
	 * Read every row of one schema as arrays, RBAC off (no session on the CLI).
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 */
	private function readAll(object $objectService, string $register, string $schema): array {
		try {
			$rows = $objectService->findAll(
				config: ['filters' => ['register' => $register, 'schema' => $schema], 'limit' => self::BATCH_LIMIT],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('NormalisePartyFormFields: findAll failed', ['schema' => $schema, 'error' => $e->getMessage()]);

			return [];
		}

		return $this->serialisedRows(rows: $rows);
	}//end readAll()
}//end class
