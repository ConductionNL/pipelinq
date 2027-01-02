<?php

/**
 * Pipelinq TicketMunicipalityBackfillService.
 *
 * Gives existing tickets their client's municipality, once, on upgrade: a
 * ticket without a municipality whose client has one takes it. A ticket that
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
 * @spec openspec/changes/requests-municipality-per-contact/specs/served-municipality/spec.md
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
 * Copies each client's municipality onto its tickets that have none; idempotent.
 *
 * @spec openspec/changes/requests-municipality-per-contact/specs/served-municipality/spec.md
 */
class TicketMunicipalityBackfillService {

	use ResolvesRegister;

	use FirstAdminUser;
	use JsonSerializableToArray;
	use SilentSystemBackfill;


	/**
	 * The most clients or tickets read in one run.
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
	 * Fill in the municipality of every ticket whose client has one.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} What happened.
	 *
	 * @spec openspec/changes/requests-municipality-per-contact/specs/served-municipality/spec.md
	 */
	public function backfill(): array {
		$counts   = ['status' => 'done', 'filled' => 0, 'skipped' => 0, 'failed' => 0];
		$register = $this->resolvedRegisterId();
		$clients  = $this->appConfig->getValueString(Application::APP_ID, 'client_schema', '');
		$tickets  = $this->appConfig->getValueString(Application::APP_ID, 'ticket_schema', '');
		if ($register === '' || $clients === '' || $tickets === '') {
			$counts['status'] = 'not-configured';
			return $counts;
		}

		return $this->runSilentlyAsSystem(
			counts: $counts,
			work: fn (): array => $this->backfillInScope(register: $register, clients: $clients, tickets: $tickets, counts: $counts)
		);
	}//end backfill()

	/**
	 * The backfill itself, inside the system scope.
	 *
	 * @param string                                                         $register The register id.
	 * @param string                                                         $clients  The client schema id.
	 * @param string                                                         $tickets  The ticket schema id.
	 * @param array{status: string, filled: int, skipped: int, failed: int} $counts   The counts so far.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} The counts.
	 */
	private function backfillInScope(string $register, string $clients, string $tickets, array $counts): array {
		if ($this->silence->isActive() === false) {
			$counts['status'] = 'scope-inactive';
			return $counts;
		}

		$job = $this->readJob(scope: ['register' => $register, 'clients' => $clients, 'tickets' => $tickets]);
		if ($job === null) {
			$counts['status'] = 'read-failed';
			return $counts;
		}

		return $this->fillAll(job: $job, counts: $counts);
	}//end backfillInScope()

	/**
	 * Read the clients' municipalities and the tickets, and find the admin the writes act as.
	 *
	 * @param array{register: string, clients: string, tickets: string} $scope The register and schemas.
	 *
	 * @return array<string, mixed>|null The scope with `municipalities`, `rows` and `admin`; null when a read failed.
	 */
	private function readJob(array $scope): array|null {
		try {
			$scope['municipalities'] = $this->municipalitiesByClient(rows: $this->read(register: $scope['register'], schema: $scope['clients']));
			$scope['rows']           = $this->read(register: $scope['register'], schema: $scope['tickets']);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: could not read clients or tickets for the municipality backfill', ['exception' => $e->getMessage()]);
			return null;
		}

		$scope['admin'] = $this->actingAdmin();
		return $scope;
	}//end readJob()

	/**
	 * Fill in every ticket of the job, stopping when the silent scope ends.
	 *
	 * @param array<string, mixed>                                          $job    The job readJob() made.
	 * @param array{status: string, filled: int, skipped: int, failed: int} $counts The counts so far.
	 *
	 * @return array{status: string, filled: int, skipped: int, failed: int} The counts.
	 */
	private function fillAll(array $job, array $counts): array {
		foreach ($job['rows'] as $ticket) {
			$outcome = $this->fillOne(job: $job, ticket: $ticket);
			if ($outcome === 'scope-inactive') {
				$counts['status'] = 'scope-inactive';
				break;
			}

			$counts[$outcome]++;
		}

		return $counts;
	}//end fillAll()

	/**
	 * Fill in one ticket's municipality from its client.
	 *
	 * @param array<string, mixed> $job    The job readJob() made.
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return string 'filled', 'skipped', 'failed' or 'scope-inactive'.
	 *
	 * @psalm-return 'filled'|'skipped'|'failed'|'scope-inactive'
	 */
	private function fillOne(array $job, array $ticket): string {
		$uuid         = self::idOf(row: $ticket);
		$municipality = self::municipalityToFill(ticket: $ticket, municipalities: $job['municipalities']);
		if ($uuid === '' || $municipality === '') {
			return 'skipped';
		}

		// Checked at every write: a scope that ended part-way would let the rest be heard.
		if ($this->silence->isActive() === false) {
			return 'scope-inactive';
		}

		$payload = $ticket;
		unset($payload['@self']);
		$payload['municipality'] = $municipality;
		return $this->saveTicket(job: $job, write: ['uuid' => $uuid, 'object' => $payload]);
	}//end fillOne()

	/**
	 * Save one ticket silently, without access checks, as the acting admin.
	 *
	 * @param array<string, mixed>                               $job   The job readJob() made.
	 * @param array{uuid: string, object: array<string, mixed>} $write The ticket's id and its new body.
	 *
	 * @return string 'filled' when saved, 'failed' when the save threw.
	 *
	 * @psalm-return 'filled'|'failed'
	 */
	private function saveTicket(array $job, array $write): string {
		try {
			$this->objectService->saveObject(
				object: $write['object'],
				options: (new RegisterOptions(register: $job['register']))->silentUpdate(schema: $job['tickets'], uuid: $write['uuid'], actor: $job['admin']),
				_rbac: false,
				_multitenancy: false
			);
			return 'filled';
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: could not fill in the municipality of a ticket', ['uuid' => $write['uuid'], 'exception' => $e->getMessage()]);
			return 'failed';
		}
	}//end saveTicket()

	/**
	 * The municipality a ticket should get: its client's, unless the ticket already has one.
	 *
	 * @param array<string, mixed>  $ticket         The ticket.
	 * @param array<string, string> $municipalities The municipality ids by client id.
	 *
	 * @return string The municipality id; empty when there is nothing to fill in.
	 */
	private static function municipalityToFill(array $ticket, array $municipalities): string {
		if (self::reference(value: ($ticket['municipality'] ?? null)) !== '') {
			return '';
		}

		return ($municipalities[self::reference(value: ($ticket['client'] ?? null))] ?? '');
	}//end municipalityToFill()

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
	 * The municipality of each client that has one, by client id.
	 *
	 * @param list<array<string, mixed>> $rows The clients.
	 *
	 * @return array<string, string> The municipality ids.
	 */
	private function municipalitiesByClient(array $rows): array {
		$map = [];
		foreach ($rows as $client) {
			$id           = self::idOf(row: $client);
			$municipality = self::reference(value: ($client['municipality'] ?? null));
			if ($id !== '' && $municipality !== '') {
				$map[$id] = $municipality;
			}
		}

		return $map;
	}//end municipalitiesByClient()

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
