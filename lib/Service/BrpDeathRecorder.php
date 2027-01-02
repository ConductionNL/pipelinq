<?php

/**
 * Pipelinq BrpDeathRecorder.
 *
 * Records a death the BRP reported: marks every contact linked to the person,
 * stops automated communication to it and sets the person's deletion date.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\BsnHashRows;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Marks the contacts of a deceased person and schedules the person's deletion.
 *
 * A contact gets `deceasedOn` and `doNotContact: true`; automated communication
 * skips a contact with `doNotContact`. The cached BRP person gets a `retentionTo`
 * of the death date plus `brp.deceased_retention_days` (default 365), so the daily
 * BrpRetentionJob deletes it then.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class BrpDeathRecorder {
	use SerialisedToArray;
	use InjectedObjectService;
	use BsnHashRows;

	/**
	 * Days a deceased person's record is kept when no setting is made.
	 */
	public const DEFAULT_RETENTION_DAYS = 365;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                       $appConfig        App config (schemas, retention days).
	 * @param ObjectServiceInterface           $objectService    OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param LoggerInterface                  $logger           Logger.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a death for a BSN and report how many contacts were marked.
	 *
	 * @param string            $rawBsn     Raw BSN, hashed in-process only.
	 * @param DateTimeImmutable $deceasedOn The date of death.
	 *
	 * @return int The number of contacts marked.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function record(
		#[SensitiveParameter]
		string $rawBsn,
		DateTimeImmutable $deceasedOn,
	): int {
		try {
			return $this->recordRows(rows: ($this->rowsForBsn(rawBsn: $rawBsn) ?? []), deceasedOn: $deceasedOn);
		} catch (Throwable $e) {
			$this->logger->error('BRP death could not be recorded', ['error' => $e->getMessage()]);
			return 0;
		}//end try
	}//end record()

	/**
	 * Record the death on every cached person row; the number of contacts marked.
	 *
	 * Each row is handled on its own: a failing row is logged and the rest go on.
	 *
	 * @param iterable<mixed>   $rows       The cached BRP person rows.
	 * @param DateTimeImmutable $deceasedOn The date of death.
	 *
	 * @return int
	 */
	private function recordRows(iterable $rows, DateTimeImmutable $deceasedOn): int {
		$marked = 0;
		foreach ($rows as $row) {
			$marked += $this->recordPerson(person: $this->toArray(value: $row), deceasedOn: $deceasedOn);
		}

		return $marked;
	}//end recordRows()

	/**
	 * Mark the person's contact, then schedule the person's deletion; 1 when a contact was marked.
	 *
	 * The contact goes first: stopping messages matters more than the deletion date, so a
	 * failing second write must not leave the contact unmarked, nor take the count away.
	 * Each write fails on its own and is logged for this row.
	 *
	 * @param array<string,mixed> $person     The cached BRP person.
	 * @param DateTimeImmutable   $deceasedOn The date of death.
	 *
	 * @return int
	 */
	private function recordPerson(array $person, DateTimeImmutable $deceasedOn): int {
		$marked = 0;
		try {
			$marked = $this->markContact(contactId: (string)($person['gekoppeldContact'] ?? ''), deceasedOn: $deceasedOn);
		} catch (Throwable $e) {
			$this->logger->error('BRP death: the contact of a person row could not be marked', ['error' => $e->getMessage()]);
		}

		try {
			$this->schedulePersonDeletion(person: $person, deceasedOn: $deceasedOn);
		} catch (Throwable $e) {
			$this->logger->error('BRP death: the deletion date of a person row could not be saved', ['error' => $e->getMessage()]);
		}

		return $marked;
	}//end recordPerson()

	/**
	 * The date the record of a person who died on the given date is deleted.
	 *
	 * @param DateTimeImmutable $deceasedOn The date of death.
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function deletionDate(DateTimeImmutable $deceasedOn): DateTimeImmutable {
		$days = $this->appConfig->getValueInt(AppIdentity::APP_ID, 'brp.deceased_retention_days', self::DEFAULT_RETENTION_DAYS);
		if ($days < 1) {
			$days = self::DEFAULT_RETENTION_DAYS;
		}

		return $deceasedOn->setTimezone(new DateTimeZone('UTC'))->modify('+'.$days.' days');
	}//end deletionDate()

	/**
	 * Give a cached person the retention date that follows from the death.
	 *
	 * @param array<string,mixed> $person     The cached BRP person.
	 * @param DateTimeImmutable   $deceasedOn The date of death.
	 *
	 * @return void
	 */
	private function schedulePersonDeletion(array $person, DateTimeImmutable $deceasedOn): void {
		$uuid = (string)($person['@self']['id'] ?? $person['id'] ?? '');
		if ($uuid === '') {
			return;
		}

		[$register, $schema] = $this->config();
		$person['retentionTo'] = $this->deletionDate(deceasedOn: $deceasedOn)->format(DATE_ATOM);
		$this->getObjectService()->saveObject(
			object: $person,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
		);
	}//end schedulePersonDeletion()

	/**
	 * Mark one contact deceased and not to be contacted; 1 when saved, else 0.
	 *
	 * @param string            $contactId  The contact UUID, or '' when the person has none.
	 * @param DateTimeImmutable $deceasedOn The date of death.
	 *
	 * @return int
	 */
	private function markContact(string $contactId, DateTimeImmutable $deceasedOn): int {
		$target = $this->contactTarget();
		[$register, $schema] = $target;
		$contact = $this->readContact(contactId: $contactId, target: $target);
		if ($contact === []) {
			return 0;
		}

		$contact['deceasedOn'] = $deceasedOn->format('Y-m-d');
		$contact['doNotContact'] = true;
		$this->getObjectService()->saveObject(
			object: $contact,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $contactId)
		);
		return 1;
	}//end markContact()

	/**
	 * The contact as stored, or [] when there is no id, no contact schema or no such contact.
	 *
	 * @param string                    $contactId The contact UUID, or ''.
	 * @param array{0:string, 1:string} $target    The register and the contact schema ('' when none is configured).
	 *
	 * @return array<string,mixed>
	 */
	private function readContact(string $contactId, array $target): array {
		[$register, $schema] = $target;
		if ($contactId === '' || $schema === '') {
			return [];
		}

		return $this->toArray(
			value: $this->getObjectService()->find(id: $contactId, options: new ObjectFindOptions(register: $register, schema: $schema))
		);
	}//end readContact()

	/**
	 * The register and the configured contact schema ('' when none is configured).
	 *
	 * @return array{0:string, 1:string}
	 */
	private function contactTarget(): array {
		return [$this->config()[0], $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '')];
	}//end contactTarget()

	/**
	 * Resolve [register, BRP person schema].
	 *
	 * @return array{0:string, 1:string}
	 *
	 * @throws RuntimeException If misconfigured.
	 */
	private function config(): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('brpPersoon register/schema not configured.');
		}

		return [$register, $schema];
	}//end config()
}//end class
