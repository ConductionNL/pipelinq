<?php

/**
 * Pipelinq LeadScoreCriteriaService.
 *
 * Saves the lead score criteria an admin sets on Algemeen > Leadbeheer >
 * Scorecriteria (board PqAdmin) and puts them where the score is computed:
 * the lead schema's `x-openregister-calculations.qualificationScore`
 * expression. OpenRegister keeps computing the score on every save; the
 * open leads are recalculated by OpenRegister's recompute queue.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\LeadScore
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\LeadScore;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\LeadScoreCriteriaServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stores the criteria, writes the score calculation and queues the recalculation.
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
class LeadScoreCriteriaService implements LeadScoreCriteriaServiceInterface {

	/**
	 * The calculation the criteria drive.
	 *
	 * @var string
	 */
	public const CALCULATION = 'qualificationScore';

	/**
	 * OpenRegister's operator catalogue (an array constant on this class).
	 *
	 * @var string
	 */
	private const EVALUATOR = 'OCA\\OpenRegister\\Service\\Calculation\\CalculationEvaluator';

	/**
	 * OpenRegister's rematerialiser: resolves the register and schema.
	 *
	 * @var string
	 */
	private const REMATERIALISER = 'OCA\\OpenRegister\\Service\\Calculation\\CalculationRematerialiser';

	/**
	 * OpenRegister's selection of objects to recompute.
	 *
	 * @var string
	 */
	private const SELECTION = 'OCA\\OpenRegister\\Service\\Calculation\\RecomputeSelection';

	/**
	 * OpenRegister's queue of recompute runs.
	 *
	 * @var string
	 */
	private const RECOMPUTE_QUEUE = 'OCA\\OpenRegister\\Kernel\\Contracts\\CalculationRecomputeQueueInterface';

	/**
	 * OpenRegister's schema mapper.
	 *
	 * @var string
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config.
	 * @param ContainerInterface $container Resolves OpenRegister's services.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The criteria in force: the stored ones, or the defaults.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int}
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function current(): array {
		return LeadScoreCriteria::fromStored(
			stored: $this->appConfig->getValueString(AppIdentity::APP_ID, LeadScoreCriteria::KEY, '')
		);
	}//end current()

	/**
	 * Store the criteria, write the score calculation and queue the recalculation.
	 *
	 * The calculation is written first: when the schema cannot be updated,
	 * nothing is stored and the score stays as it was.
	 *
	 * @param array<string, mixed> $data   The submitted criteria.
	 * @param string               $userId The administrator saving them.
	 *
	 * @return array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float, qualifiedFrom: int, recalculation: string}
	 *
	 * @throws LeadScoreCriteriaException When refused.
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function save(array $data, string $userId): array {
		$reason = LeadScoreCriteria::refusal(data: $data);
		if ($reason !== null) {
			throw new LeadScoreCriteriaException(message: $reason, status: 400);
		}

		$set = LeadScoreCriteria::normalise(data: $data);
		if (LeadScoreCriteria::needsLength(set: $set) === true && $this->openRegisterHasLength() === false) {
			throw new LeadScoreCriteriaException(
				message: 'Counting the description length needs a newer OpenRegister. Turn this criterion off or update OpenRegister.',
				status: 409
			);
		}

		$table = $this->leadTable();
		$this->writeCalculation(schema: $table->schema, set: $set);
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			LeadScoreCriteria::KEY,
			(string) json_encode($set, JSON_UNESCAPED_SLASHES)
		);

		$set['recalculation'] = $this->queueRecalculation(table: $table, userId: $userId);
		return $set;
	}//end save()

	/**
	 * Whether OpenRegister's calculation engine knows the `length` operator.
	 *
	 * @return bool
	 */
	protected function openRegisterHasLength(): bool {
		$operators = self::EVALUATOR . '::OPERATORS';
		if (class_exists(self::EVALUATOR) === false || defined($operators) === false) {
			return false;
		}

		return array_key_exists('length', (array) constant($operators));
	}//end openRegisterHasLength()

	/**
	 * The register and lead schema, as OpenRegister's rematerialiser resolves them.
	 *
	 * @return object A RegisterSchema with `register` and `schema`.
	 *
	 * @throws LeadScoreCriteriaException When Pipelinq is not configured or OpenRegister is missing (503).
	 */
	private function leadTable(): object {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($register === '' || $schema === '') {
			throw new LeadScoreCriteriaException(message: 'The lead schema is not configured yet.', status: 503);
		}

		try {
			return $this->container->get(self::REMATERIALISER)->table(register: $register, schema: $schema);
		} catch (Throwable $e) {
			$this->logger->warning('LeadScoreCriteriaService: lead schema not found', ['exception' => $e->getMessage()]);
			throw new LeadScoreCriteriaException(message: 'The lead schema cannot be found in OpenRegister.', status: 503);
		}
	}//end leadTable()

	/**
	 * Put the criteria's expression in the lead schema's score calculation.
	 *
	 * @param object                                                                            $schema The lead schema.
	 * @param array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float} $set The criteria.
	 *
	 * @return void
	 *
	 * @throws LeadScoreCriteriaException When the schema cannot be saved (503).
	 */
	private function writeCalculation(object $schema, array $set): void {
		$configuration = ($schema->getConfiguration() ?? []);
		$configuration['x-openregister-calculations'][self::CALCULATION] = self::calculation(
			existing: ($configuration['x-openregister-calculations'][self::CALCULATION] ?? []),
			set: $set
		);
		$schema->setConfiguration($configuration);

		try {
			$this->container->get(self::SCHEMA_MAPPER)->update($schema);
		} catch (Throwable $e) {
			$this->logger->warning('LeadScoreCriteriaService: lead schema not saved', ['exception' => $e->getMessage()]);
			throw new LeadScoreCriteriaException(message: 'The lead schema could not be updated.', status: 503);
		}
	}//end writeCalculation()

	/**
	 * The score calculation for a set: the existing declaration with the
	 * set's expression, materialised so OpenRegister stores it on every save.
	 *
	 * @param array<string, mixed>                                                              $existing The current declaration.
	 * @param array{criteria: array<int, array{id: string, enabled: bool, points: int}>, valueThreshold: int|float} $set      The criteria.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public static function calculation(array $existing, array $set): array {
		$existing['type'] = 'integer';
		$existing['materialise'] = true;
		$existing['expression'] = LeadScoreCriteria::expression(set: $set);
		return $existing;
	}//end calculation()

	/**
	 * Queue OpenRegister's recalculation of the open leads, as the administrator.
	 *
	 * @param object $table  The register and lead schema.
	 * @param string $userId The administrator.
	 *
	 * @return string `queued`, or `on-next-save` when the queue is not there.
	 */
	private function queueRecalculation(object $table, string $userId): string {
		try {
			$selection = call_user_func([self::SELECTION, 'ofFilters'], ['status' => 'open'], $userId);
			$argument = array_merge(
				$selection->toArgument(),
				['register' => $table->register->getId(), 'schema' => $table->schema->getId(), 'dryRun' => false]
			);
			$this->container->get(self::RECOMPUTE_QUEUE)->queue(argument: $argument);
			return 'queued';
		} catch (Throwable $e) {
			$this->logger->warning('LeadScoreCriteriaService: recalculation not queued', ['exception' => $e->getMessage()]);
			return 'on-next-save';
		}
	}//end queueRecalculation()
}//end class
