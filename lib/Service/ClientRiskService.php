<?php

/**
 * Pipelinq ClientRiskService.
 *
 * Scores how likely a client is to leave from named signals, and stores the
 * level with its reasons on the client.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ClientRiskServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\LockedRecord;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Risk is a sum of named signals (design D1).
 *
 * Each signal has a weight an administrator can change in app config
 * (`client_risk_weight_<signal>`), and every point in the score comes with the
 * signal and the records behind it, so a wrong weight is visible rather than
 * hidden in a number. The reads run as the system, with RBAC off: the score is
 * the client's, not the viewer's, and the daily job has no user.
 *
 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.2
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It reads and stamps records through OpenRegister
 * and now asks the register resolver too; each collaborator is a single seam.
 */
class ClientRiskService implements ClientRiskServiceInterface {
	use \OCA\Pipelinq\Service\Support\ClientRiskReasons;
	use PayloadToArray;

	/**
	 * The default weight of each signal, in points.
	 *
	 * @var array<string,int>
	 */
	public const DEFAULT_WEIGHTS = [
		'contract-expiring' => 30,
		'contract-churned' => 60,
		'detractor' => 25,
		'open-complaints' => 10,
		'sla-breached' => 15,
		'no-recent-contact' => 20,
	];

	/**
	 * The most points a signal counted per record can add.
	 *
	 * @var array<string,int>
	 */
	public const CAPS = [
		'detractor' => 50,
		'open-complaints' => 30,
	];

	/**
	 * The app-config key prefix of a signal's weight.
	 */
	public const WEIGHT_KEY_PREFIX = 'client_risk_weight_';

	/**
	 * A score at or above this is high.
	 */
	public const HIGH_FROM = 60;

	/**
	 * A score at or above this is medium.
	 */
	public const MEDIUM_FROM = 30;

	/**
	 * How far back a churned contract counts, in days.
	 */
	public const CHURN_WINDOW_DAYS = 90;

	/**
	 * How far back a detractor answer counts, in days.
	 */
	public const DETRACTOR_WINDOW_DAYS = 180;

	/**
	 * Days without contact after which a client is quiet.
	 */
	public const QUIET_AFTER_DAYS = 90;

	/**
	 * Rows read per call.
	 */
	public const BATCH_SIZE = 500;

	/**
	 * The readOnly client fields this service writes: OpenRegister lets exactly these through on its save.
	 */
	private const STAMPED_FIELDS = ['churnRisk'];

	/**
	 * The statuses of an open ticket.
	 *
	 * @var array<int,string>
	 */
	private const OPEN_TICKET_STATUSES = ['new', 'in_progress'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     App config: schemas and weights.
	 * @param ObjectServiceInterface $objectService OpenRegister.
	 * @param LoggerInterface        $logger        PSR logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The client's risk: level, score, the reasons behind it and when.
	 *
	 * @param string                 $clientId The client's id.
	 * @param array<string,mixed>    $client   The client, for its creation date.
	 * @param DateTimeImmutable|null $now      The moment to judge at; now when null.
	 *
	 * @return array{
	 *     level:string,
	 *     score:int,
	 *     reasons:array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>,
	 *     computedAt:string
	 * }
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.2
	 */
	public function assess(string $clientId, array $client = [], ?DateTimeImmutable $now = null): array {
		$now      = ($now ?? new DateTimeImmutable('now'));
		$tickets  = $this->rows(schemaKey: 'ticket_schema', filters: ['client' => $clientId]);
		$open     = array_values(array_filter($tickets, static fn (array $t): bool => in_array(($t['status'] ?? ''), self::OPEN_TICKET_STATUSES, true)));
		$reasons  = array_merge(
			$this->contractReasons(clientId: $clientId, now: $now),
			$this->detractorReasons(clientId: $clientId, now: $now),
			$this->complaintReasons(open: $open),
			$this->slaReasons(open: $open, now: $now),
			$this->quietReasons(latest: $this->latestContact(tickets: $tickets, client: $client), now: $now)
		);

		$score = array_sum(array_column($reasons, 'points'));

		return [
			'level' => $this->level(score: $score),
			'score' => $score,
			'reasons' => $reasons,
			'computedAt' => $now->format(DATE_ATOM),
		];
	}//end assess()

	/**
	 * Assess one client and store the result when its level or reasons changed.
	 *
	 * @param string                 $clientId The client's id.
	 * @param DateTimeImmutable|null $now      The moment to judge at; now when null.
	 *
	 * @return bool Whether the client was written.
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
	 */
	#[Override]
	public function recompute(string $clientId, ?DateTimeImmutable $now = null): bool {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($clientId === '' || $register === '' || $schema === '') {
			return false;
		}

		try {
			$found  = $this->objectService->find(
				id: $clientId,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
			$client = $this->toArray(value: $found);
		} catch (Throwable $e) {
			$this->logger->warning('ClientRiskService: the client could not be read', ['clientId' => $clientId, 'exception' => $e->getMessage()]);
			return false;
		}

		return $this->store(client: $client, risk: $this->assess(clientId: $clientId, client: $client, now: $now), register: $register, schema: $schema);
	}//end recompute()

	/**
	 * Assess every client, in batches, writing only those whose level or
	 * reasons changed.
	 *
	 * @param DateTimeImmutable|null $now The moment to judge at; now when null.
	 *
	 * @return array{written:int, unchanged:int}
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
	 */
	#[Override]
	public function recomputeAll(?DateTimeImmutable $now = null): array {
		$tally    = ['written' => 0, 'unchanged' => 0];
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			return $tally;
		}

		return $this->recomputeBatches(
			now: ($now ?? new DateTimeImmutable('now')),
			target: ['register' => $register, 'schema' => $schema]
		);
	}//end recomputeAll()

	/**
	 * Assess every client, one batch at a time, and tally the outcomes.
	 *
	 * @param DateTimeImmutable    $now    The moment of the assessment.
	 * @param array<string, mixed> $target The register and schema to store in.
	 *
	 * @return array<string, int> The `written` and `unchanged` counts.
	 */
	private function recomputeBatches(DateTimeImmutable $now, array $target): array {
		$tally  = ['written' => 0, 'unchanged' => 0];
		$offset = 0;
		do {
			$clients = $this->rows(schemaKey: 'client_schema', filters: [], offset: $offset);
			foreach ($clients as $client) {
				$tally[$this->recomputeOne(client: $client, now: $now, target: $target)]++;
			}

			$offset += self::BATCH_SIZE;
			$more    = (count($clients) === self::BATCH_SIZE);
		} while ($more === true);

		return $tally;
	}//end recomputeBatches()

	/**
	 * Assess one client and store the result.
	 *
	 * @param array<string, mixed>   $client The client row.
	 * @param DateTimeImmutable      $now    The moment to judge at.
	 * @param array<string, string>  $target The register and schema the risk is stored in.
	 *
	 * @return string 'written' when the stored risk changed, else 'unchanged'.
	 */
	private function recomputeOne(array $client, DateTimeImmutable $now, array $target): string {
		$risk    = $this->assess(clientId: $this->rowId(row: $client), client: $client, now: $now);
		$written = $this->store(client: $client, risk: $risk, register: $target['register'], schema: $target['schema']);
		if ($written === true) {
			return 'written';
		}

		return 'unchanged';
	}//end recomputeOne()

	/**
	 * Store a risk on a client unless its level and reasons are what is stored.
	 *
	 * Only the level and the reasons decide: a new `computedAt` alone is not a
	 * change, so the daily run leaves a steady client's audit trail quiet.
	 *
	 * @param array<string,mixed>  $client   The client as stored.
	 * @param array<string,mixed>  $risk     The risk from assess().
	 * @param string               $register The register id.
	 * @param string               $schema   The client schema id.
	 *
	 * @return bool Whether the client was written.
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LockedRecord::isLocked() is a pure stateless helper.
	 */
	public function store(array $client, array $risk, string $register, string $schema): bool {
		if ($this->riskUnchanged(stored: ($client['churnRisk'] ?? null), risk: $risk) === true) {
			return false;
		}

		// A locked client refuses every write: skip it rather than log a
		// refusal for it on every daily run (platform-record-lock 1.3).
		if ($this->clientUuid(client: $client) === '' || LockedRecord::isLocked(record: $client) === true) {
			return false;
		}

		$client['churnRisk'] = $risk;
		unset($client['@self']);

		return $this->saveRisk(client: $client, location: new RegisterSchema(register: $register, schema: $schema));
	}//end store()

	/**
	 * Whether the stored risk already has this level and these reasons.
	 *
	 * @param mixed               $stored The client's stored churnRisk.
	 * @param array<string,mixed> $risk   The risk from assess().
	 *
	 * @return bool
	 */
	private function riskUnchanged(mixed $stored, array $risk): bool {
		if (is_array($stored) === false) {
			return false;
		}

		return ($stored['level'] ?? null) === $risk['level']
			&& ($stored['reasons'] ?? null) === $risk['reasons'];
	}//end riskUnchanged()

	/**
	 * The client's id, else its uuid ('' when it has neither).
	 *
	 * @param array<string,mixed> $client The client.
	 *
	 * @return string
	 */
	private function clientUuid(array $client): string {
		return (string) ($client['id'] ?? ($client['uuid'] ?? ''));
	}//end clientUuid()

	/**
	 * Save the client with its risk as the system; a failure is logged.
	 *
	 * @param array<string,mixed> $client   The client with its new risk, carrying its id.
	 * @param RegisterSchema      $location The register and client schema ids.
	 *
	 * @return bool Whether the client was written.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyStamp::run() is OpenRegister's scope frame; there is no instance to inject.
	 */
	private function saveRisk(array $client, RegisterSchema $location): bool {
		$uuid  = $this->clientUuid(client: $client);
		$write = fn () => $this->objectService->saveObject(
			object: $client,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $location->register, schema: $location->schema),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
		try {
			// The field churnRisk is readOnly so nobody types it by hand; this
			// service is its only author. Without the stamp OpenRegister refuses
			// every update ("Cannot modify readOnly property: churnRisk") and no
			// stored client ever carries a risk.
			if (class_exists(ReadOnlyStamp::class) === false) {
				$write();
				return true;
			}

			ReadOnlyStamp::run(uuid: $uuid, properties: self::STAMPED_FIELDS, operation: $write);
		} catch (Throwable $e) {
			$this->logger->error('ClientRiskService: the risk could not be stored', ['clientId' => $uuid, 'exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveRisk()

	/**
	 * The level a score falls in.
	 *
	 * @param int $score The score.
	 *
	 * @return string low, medium or high.
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.2
	 */
	public function level(int $score): string {
		if ($score >= self::HIGH_FROM) {
			return 'high';
		}

		if ($score >= self::MEDIUM_FROM) {
			return 'medium';
		}

		return 'low';
	}//end level()

	/**
	 * The weight of a signal: app config when set to a non-negative number, else the default.
	 *
	 * @param string $signal The signal.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.2
	 */
	public function weight(string $signal): int {
		$configured = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::WEIGHT_KEY_PREFIX.$signal, ''));
		if ($configured !== '' && ctype_digit($configured) === true) {
			return (int) $configured;
		}

		return self::DEFAULT_WEIGHTS[$signal];
	}//end weight()

	/**
	 * Rows of a configured schema, read as the system; [] when unconfigured or unreadable.
	 *
	 * @param string              $schemaKey The app-config key of the schema.
	 * @param array<string,mixed> $filters   Equality filters.
	 * @param string              $default   The schema when the key is unset.
	 * @param int                 $offset    Rows to skip.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows(string $schemaKey, array $filters, string $default = '', int $offset = 0): array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, $default);
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$rows = $this->objectService->findAll(
				config: ['filters' => array_merge(['register' => $register, 'schema' => $schema], $filters), 'limit' => self::BATCH_SIZE, 'offset' => $offset],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('ClientRiskService: a signal could not be read', ['schema' => $schemaKey, 'exception' => $e->getMessage()]);
			return [];
		}

		return array_map(fn (mixed $row): array => $this->toArray(value: $row), $rows);
	}//end rows()

	/**
	 * A row's id.
	 *
	 * @param array<string,mixed> $row The row.
	 *
	 * @return string
	 */
	private function rowId(array $row): string {
		return (string) ($row['id'] ?? ($row['uuid'] ?? ''));
	}//end rowId()

}//end class
