<?php

/**
 * Pipelinq BillingHoursMigrationService.
 *
 * Gives every billing line that names no humaniq booking one, through
 * humaniq's TimeEntryRequestedEvent, and points the line's `timeEntry` at
 * it. The line keeps its own hours, date, user and description: they are
 * dropped only in a later change, once this has run on every install
 * (decision 28 Nov 2026, option a). pipelinq never writes humaniq's register.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\SerialisedRows;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One idempotent booking run, with counts.
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */
class BillingHoursMigrationService {
	use SerialisedRows;

	/**
	 * The object type humaniq records the booking against.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public const DOMAIN_OBJECT_TYPE = 'pipelinq:billingTimeEntry';

	/**
	 * The counts of the current run.
	 *
	 * @var array{booked: int, alreadyLinked: int, incomplete: int, refused: int}
	 */
	private array $counts = ['booked' => 0, 'alreadyLinked' => 0, 'incomplete' => 0, 'refused' => 0];

	/**
	 * Constructor.
	 *
	 * @param HumaniqTimeEntryClient $humaniq   humaniq's write seam.
	 * @param ContainerInterface     $container The container, for OpenRegister's ObjectService.
	 * @param IAppConfig             $appConfig The app config.
	 * @param LoggerInterface        $logger    The logger.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function __construct(
		private readonly HumaniqTimeEntryClient $humaniq,
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Book every unlinked billing line in humaniq and link it.
	 *
	 * @return array{status: string, booked: int, alreadyLinked: int, incomplete: int, refused: int} The outcome.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	public function run(): array {
		$this->counts = ['booked' => 0, 'alreadyLinked' => 0, 'incomplete' => 0, 'refused' => 0];
		if ($this->humaniq->canBook() === false) {
			return ['status' => 'humaniq-missing'] + $this->counts;
		}

		$target = $this->target();
		$objects = $this->objectService();
		if ($target === null || $objects === null) {
			return ['status' => 'store-unavailable'] + $this->counts;
		}

		foreach ($this->lines(objects: $objects, target: $target) as $line) {
			$this->bookLine(objects: $objects, target: $target, line: $line);
		}

		$status = 'done';
		if ($this->counts['refused'] > 0) {
			$status = 'refusals';
		}

		$result = ['status' => $status] + $this->counts;
		$this->logger->info('Pipelinq billing lines booked in humaniq', $result);
		return $result;
	}//end run()

	/**
	 * Book one line and link it, or count why not.
	 *
	 * @param object               $objects OpenRegister's ObjectService.
	 * @param ObjectFindTarget     $target  The billing line register and schema.
	 * @param array<string, mixed> $line    The billing line.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function bookLine(object $objects, ObjectFindTarget $target, array $line): void {
		if (trim((string)($line['timeEntry'] ?? '')) !== '') {
			$this->counts['alreadyLinked']++;
			return;
		}

		$request = $this->requestFor(line: $line);
		if ($request === null) {
			$this->counts['incomplete']++;
			return;
		}

		$outcome = $this->humaniq->book(request: $request);
		if ($outcome['booked'] === false) {
			$this->counts['refused']++;
			$this->logger->warning(
				'Pipelinq billing hours: humaniq refused a billing line, it keeps its own hours',
				['line' => $request['domainObjectRef'], 'code' => $outcome['code'], 'reason' => $outcome['reason']]
			);
			return;
		}

		$line['timeEntry'] = $outcome['entryId'];
		try {
			$objects->saveObject(object: $line, options: new ObjectSaveOptions(target: $target, uuid: $request['domainObjectRef']));
		} catch (Throwable $e) {
			// humaniq answers the same entry on the next run (one entry per object), so the link is retried.
			$this->counts['refused']++;
			$this->logger->warning('Pipelinq billing hours: the link to the humaniq booking was not saved', ['line' => $request['domainObjectRef'], 'exception' => $e->getMessage()]);
			return;
		}

		$this->counts['booked']++;
	}//end bookLine()

	/**
	 * The booking request for a line, or null when the line lacks what humaniq needs.
	 *
	 * @param array<string, mixed> $line The billing line.
	 *
	 * @return array<string, mixed>|null The request.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function requestFor(array $line): ?array {
		$uuid = $this->uuidOf(row: $line);
		$user = trim((string)($line['user'] ?? ''));
		$date = substr(trim((string)($line['date'] ?? '')), 0, 10);
		$hours = ($line['hours'] ?? null);
		if ($uuid === '' || $user === '' || $date === '' || is_numeric($hours) === false) {
			return null;
		}

		$description = trim((string)($line['description'] ?? ''));
		if ($description === '') {
			$description = trim((string)($line['title'] ?? ''));
		}

		return [
			'user' => $user,
			'date' => $date,
			'hours' => (float)$hours,
			'description' => ($description !== '' ? $description : null),
			'domainObjectType' => self::DOMAIN_OBJECT_TYPE,
			'domainObjectRef' => $uuid,
			'origin' => 'migration',
		];
	}//end requestFor()

	/**
	 * Every billing line.
	 *
	 * @param object           $objects OpenRegister's ObjectService.
	 * @param ObjectFindTarget $target  The billing line register and schema.
	 *
	 * @return list<array<string, mixed>> The lines.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function lines(object $objects, ObjectFindTarget $target): array {
		try {
			$rows = $objects->findAll(config: ['filters' => ['register' => $target->register, 'schema' => $target->schema]]);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq billing hours: billing lines unreadable', ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->serialisedRows(rows: (array)$rows);
	}//end lines()

	/**
	 * The billing line register and schema, or null when the app is not set up.
	 *
	 * @return ObjectFindTarget|null The target.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function target(): ?ObjectFindTarget {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return new ObjectFindTarget(register: $register, schema: $schema);
	}//end target()

	/**
	 * OpenRegister's ObjectService, or null when OpenRegister is missing.
	 *
	 * @return object|null The service.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function objectService(): ?object {
		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return null;
		}

		return (is_object($service) === true ? $service : null);
	}//end objectService()

	/**
	 * The UUID of a record.
	 *
	 * @param array<string, mixed> $row The record.
	 *
	 * @return string The UUID, or ''.
	 *
	 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
	 */
	private function uuidOf(array $row): string {
		foreach ([$row['id'] ?? null, $row['uuid'] ?? null, $row['@self']['id'] ?? null, $row['@self']['uuid'] ?? null] as $value) {
			if (is_scalar($value) === true && (string)$value !== '') {
				return (string)$value;
			}
		}

		return '';
	}//end uuidOf()
}//end class
