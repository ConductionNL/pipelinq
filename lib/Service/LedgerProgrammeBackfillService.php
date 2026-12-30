<?php

/**
 * Pipelinq LedgerProgrammeBackfillService.
 *
 * Gives existing ledger entries their account's programme, once, on upgrade: a
 * ledger entry without a programme whose account has one takes it. A ledger entry that
 * already has one is never changed. The writes are made in OpenRegister's
 * system scope with the object events withheld, so nobody is notified of a
 * label being filled in.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\Support\SilentSystemBackfill;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\JsonSerializableToArray;
use OCA\Pipelinq\Util\RegisterOptions;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies each account's programme onto its ledger entries that have none; idempotent.
 *
 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
 */
class LedgerProgrammeBackfillService {

	use ResolvesRegister;

	use FirstAdminUser;
	use JsonSerializableToArray;
	use SilentSystemBackfill;


	/**
	 * The most accounts or ledger entries read in one run.
	 */
	private const SCAN_LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     The register and schema ids.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param ObjectEventSilence     $silence       Whether the writes stay silent.
	 * @param IGroupManager          $groupManager  Finds an administrator to write as.
	 * @param LoggerInterface        $logger        Logs failed reads and writes.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly ObjectEventSilence $silence,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fill in the programme of every ledger entry whose account has one.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} What happened.
	 *
	 * @spec openspec/changes/requests-programme-per-contact/specs/served-programme/spec.md
	 */
	public function backfill(): array {
		$counts   = ['status' => 'done', 'filled' => 0, 'skipped' => 0, 'failed' => 0];
		$register = $this->resolvedRegisterId();
		$accounts  = $this->appConfig->getValueString(Application::APP_ID, 'klantLoyaltyAccount_schema', '');
		$ledger  = $this->appConfig->getValueString(Application::APP_ID, 'pointsLedgerEntry_schema', '');
		if ($register === '' || $accounts === '' || $ledger === '') {
			$counts['status'] = 'not-configured';
			return $counts;
		}

		return $this->runSilentlyAsSystem(
			counts: $counts,
			work: fn (): array => $this->backfillInScope(register: $register, accounts: $accounts, ledger: $ledger, counts: $counts)
		);
	}//end backfill()

	/**
	 * The backfill itself, inside the system scope.
	 *
	 * @param string                                                         $register The register id.
	 * @param string                                                         $accounts  The account schema id.
	 * @param string                                                         $ledger  The ledger entry schema id.
	 * @param array{status: string, filled: int, skipped: int, failed: int} $counts   The counts so far.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} The counts.
	 */
	private function backfillInScope(string $register, string $accounts, string $ledger, array $counts): array {
		if ($this->silence->isActive() === false) {
			$counts['status'] = 'scope-inactive';
			return $counts;
		}

		$job = $this->readJob(scope: ['register' => $register, 'accounts' => $accounts, 'ledger' => $ledger]);
		if ($job === null) {
			$counts['status'] = 'read-failed';
			return $counts;
		}

		return $this->fillAll(job: $job, counts: $counts);
	}//end backfillInScope()

	/**
	 * Read the accounts' programmes and the ledger entries, and find the admin the writes act as.
	 *
	 * @param array{register: string, accounts: string, ledger: string} $scope The register and schemas.
	 *
	 * @return array<string, mixed>|null The scope with `programmes`, `rows` and `admin`; null when a read failed.
	 */
	private function readJob(array $scope): array|null {
		try {
			$scope['programmes'] = $this->programmesByAccount(rows: $this->read(register: $scope['register'], schema: $scope['accounts']));
			$scope['rows']           = $this->read(register: $scope['register'], schema: $scope['ledger']);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: could not read accounts or ledger entries for the programme backfill', ['exception' => $e->getMessage()]);
			return null;
		}

		$scope['admin'] = $this->actingAdmin();
		return $scope;
	}//end readJob()

	/**
	 * Fill in every ledger entry of the job, stopping when the silent scope ends.
	 *
	 * @param array<string, mixed>                                          $job    The job readJob() made.
	 * @param array{status: string, filled: int, skipped: int, failed: int} $counts The counts so far.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} The counts.
	 */
	private function fillAll(array $job, array $counts): array {
		foreach ($job['rows'] as $entry) {
			$outcome = $this->fillOne(job: $job, entry: $entry);
			if ($outcome === 'scope-inactive') {
				$counts['status'] = 'scope-inactive';
				break;
			}

			$counts[$outcome]++;
		}

		return $counts;
	}//end fillAll()

	/**
	 * Fill in one ledger entry's programme from its account.
	 *
	 * @param array<string, mixed> $job    The job readJob() made.
	 * @param array<string, mixed> $entry The ledger entry.
	 *
	 * @return string 'filled', 'skipped', 'failed' or 'scope-inactive'.
	 *
	 * @psalm-return 'filled'|'skipped'|'failed'|'scope-inactive'
	 */
	private function fillOne(array $job, array $entry): string {
		$uuid         = self::idOf(row: $entry);
		$programme = self::programmeToFill(entry: $entry, programmes: $job['programmes']);
		if ($uuid === '' || $programme === '') {
			return 'skipped';
		}

		// Checked at every write: a scope that ended part-way would let the rest be heard.
		if ($this->silence->isActive() === false) {
			return 'scope-inactive';
		}

		$payload = $entry;
		unset($payload['@self']);
		$payload['programmeId'] = $programme;
		return $this->saveEntry(job: $job, write: ['uuid' => $uuid, 'object' => $payload]);
	}//end fillOne()

	/**
	 * Save one ledger entry silently, without access checks, as the acting admin.
	 *
	 * @param array<string, mixed>                               $job   The job readJob() made.
	 * @param array{uuid: string, object: array<string, mixed>} $write The ledger entry's id and its new body.
	 *
	 * @return string 'filled' when saved, 'failed' when the save threw.
	 *
	 * @psalm-return 'filled'|'failed'
	 */
	private function saveEntry(array $job, array $write): string {
		try {
			$this->objectService->saveObject(
				object: $write['object'],
				options: (new RegisterOptions(register: $job['register']))->silentUpdate(schema: $job['ledger'], uuid: $write['uuid'], actor: $job['admin']),
				_rbac: false,
				_multitenancy: false
			);
			return 'filled';
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: could not fill in the programme of a ledger entry', ['uuid' => $write['uuid'], 'exception' => $e->getMessage()]);
			return 'failed';
		}
	}//end saveEntry()

	/**
	 * The programme a ledger entry should get: its account's, unless the ledger entry already has one.
	 *
	 * @param array<string, mixed>  $entry         The ledger entry.
	 * @param array<string, string> $programmes The programme ids by account id.
	 *
	 * @return string The programme id; empty when there is nothing to fill in.
	 */
	private static function programmeToFill(array $entry, array $programmes): string {
		if (self::reference(value: ($entry['programmeId'] ?? null)) !== '') {
			return '';
		}

		return ($programmes[self::reference(value: ($entry['accountId'] ?? null))] ?? '');
	}//end programmeToFill()

	/**
	 * Every object of a schema, as arrays.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The schema id.
	 *
	 * @return list<array<string, mixed>> The objects.
	 */
	private function read(string $register, string $schema): array {
		$rows = $this->objectService->findAll(
			config: ['filters' => ['register' => $register, 'schema' => $schema], 'limit' => self::SCAN_LIMIT],
			_rbac: false,
			_multitenancy: false,
		);

		$objects = [];
		foreach ($rows as $row) {
			$objects[] = ($this->toArray(row: $row) ?? []);
		}

		return $objects;
	}//end read()

	/**
	 * The programme of each account that has one, by account id.
	 *
	 * @param list<array<string, mixed>> $rows The accounts.
	 *
	 * @return array<string, string> The programme ids.
	 */
	private function programmesByAccount(array $rows): array {
		$map = [];
		foreach ($rows as $account) {
			$id           = self::idOf(row: $account);
			$programme = self::reference(value: ($account['programmeId'] ?? null));
			if ($id !== '' && $programme !== '') {
				$map[$id] = $programme;
			}
		}

		return $map;
	}//end programmesByAccount()

	/**
	 * An object's id.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string The id; empty when it has none.
	 */
	private static function idOf(array $row): string {
		return (string) ($row['@self']['id'] ?? ($row['id'] ?? ''));
	}//end idOf()

	/**
	 * The id a reference holds: the string itself, or an expanded object's id.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string The id; empty when there is none.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			return self::idOf(row: $value);
		}

		if (is_string($value) === true) {
			return trim($value);
		}

		return '';
	}//end reference()

}//end class
