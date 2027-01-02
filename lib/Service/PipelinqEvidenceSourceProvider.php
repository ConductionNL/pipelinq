<?php

/**
 * Pipelinq PipelinqEvidenceSourceProvider.
 *
 * Registers pipelinq's CRM objects (client, contact, lead, request,
 * contactmoment) as an evidence source in OpenRegister's DSAR case engine
 * (ADR-047 Phase 3 / ADR-019 seam). OpenRegister's EvidenceHarvestService
 * enumerates only providers registered into its EvidenceSourceRegistry, so
 * this provider is what makes pipelinq data reachable during a data-subject
 * request; without it pipelinq contributes no evidence.
 *
 * The provider reads the case's `subjectId` / `subjectType`, matches pipelinq
 * objects that belong to that subject (own id / contactsUid, or a `client` /
 * `contact` foreign key), and returns one EvidenceItem per match with a stable
 * `contentHash` (idempotent dedupe across re-runs) and per-item status. The
 * subject identifier value is never logged.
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
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceItem;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceSourceProvider;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\JsonSerializableToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pipelinq CRM evidence source for OpenRegister DSAR fulfilment.
 *
 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
 */
class PipelinqEvidenceSourceProvider implements EvidenceSourceProvider {
	use ResolvesRegister;
	use JsonSerializableToArray;

	/**
	 * Stable source id recorded on every harvested item.
	 *
	 * @var string
	 */
	public const SOURCE_ID = 'pipelinq-crm';

	/**
	 * Sources harvested, in dossier order: source key => the field(s)
	 * that link an object to the data subject. `@self` means the object's own
	 * identity (id / contactsUid) is the subject; the other entries are foreign
	 * keys pointing at the subject's client/contact record.
	 *
	 * The source key doubles as the dossier `schema` label and as the content-hash
	 * input, so it stays stable for the lifetime of a source.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const SUBJECT_LINKS = [
		'client' => ['@self'],
		'contact' => ['@self', 'client'],
		'lead' => ['client', 'contact'],
		'ticket_request' => ['client', 'contact'],
		'ticket_contactmoment' => ['client', 'contact'],
	];

	/**
	 * The sources that own a schema of their own: source key => app-config key.
	 *
	 * @var array<string, string>
	 */
	private const SOURCE_SCHEMA_KEYS = [
		'client' => 'client_schema',
		'contact' => 'contact_schema',
		'lead' => 'lead_schema',
	];

	/**
	 * The source keys that are subtypes of the unified `ticket` schema
	 * (unify-ticket-supertype), mapped onto their `ticketType` discriminator.
	 * These resolve to the ticket schema and are read with a `ticketType` filter
	 * instead of a schema of their own.
	 *
	 * @var array<string, string>
	 */
	private const SOURCE_TICKET_TYPES = [
		'ticket_request' => TicketServiceInterface::TYPE_REQUEST,
		'ticket_contactmoment' => TicketServiceInterface::TYPE_CONTACTMOMENT,
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config (register/schema ids).
	 * @param ContainerInterface $container Container for the OpenRegister ObjectService.
	 * @param LoggerInterface $logger Logger (never receives the subject id value).
	 * @param TicketService|null $ticketService Resolver for the unified `ticket` supertype; null resolves it
	 *                                          from the container on first use, so registering this provider
	 *                                          with OpenRegister at boot does not build OpenRegister's object
	 *                                          service on every request.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?TicketServiceInterface $ticketService = null,
	) {
	}//end __construct()

	/**
	 * The stable pipelinq source id.
	 *
	 * @return string `pipelinq-crm`.
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
	 */
	#[Override]
	public function getSourceId(): string {
		return self::SOURCE_ID;
	}//end getSourceId()

	/**
	 * Whether pipelinq can harvest now: register + all subject schemas resolve
	 * and OpenRegister's ObjectService is reachable.
	 *
	 * @return bool True when harvesting is possible.
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
	 */
	#[Override]
	public function isEnabled(): bool {
		return $this->resolveContext() !== null;
	}//end isEnabled()

	/**
	 * Harvest evidence items for a DSAR case from pipelinq's CRM schemas.
	 *
	 * @param string $caseUuid The case object uuid.
	 * @param array<string, mixed> $case The case payload (carries subjectId / subjectType).
	 *
	 * @return EvidenceItem[] One item per matching pipelinq object (possibly empty).
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
	 */
	#[Override]
	public function harvest(string $caseUuid, array $case): array {
		$subjectId = (string)($case['subjectId'] ?? '');
		if ($subjectId === '') {
			return [];
		}

		$context = $this->resolveContext();
		if ($context === null) {
			return [];
		}

		$run = new EvidenceHarvest(caseUuid: $caseUuid, subjectId: $subjectId);
		$run->objectService = $context[0];
		$run->registerId = $context[1];
		$run->schemaIds = $context[2];
		foreach (array_keys(self::SUBJECT_LINKS) as $sourceKey) {
			$run->sourceKey = $sourceKey;
			$this->harvestSource(run: $run);
		}

		$this->logger->info(
			'Pipelinq DSAR evidence harvest complete',
			['case' => $caseUuid, 'items' => count($run->items)]
		);

		return $run->items;
	}//end harvest()

	/**
	 * Collect the subject's objects of the run's current source.
	 *
	 * @param EvidenceHarvest $run The harvest.
	 *
	 * @return void
	 */
	private function harvestSource(EvidenceHarvest $run): void {
		$filters = self::sourceFilters(
			sourceKey: $run->sourceKey,
			base: ['register' => $run->registerId, 'schema' => $run->schemaIds[$run->sourceKey]]
		);
		foreach ($this->safeFindAll(objectService: $run->objectService, filters: $filters) as $row) {
			$this->collectWhenMatching(run: $run, row: $row);
		}
	}//end harvestSource()

	/**
	 * The read filters of a source: register and schema, narrowed to the
	 * ticket subtype for a ticket-backed source.
	 *
	 * @param string               $sourceKey The source key.
	 * @param array<string, mixed> $base      The register and schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function sourceFilters(string $sourceKey, array $base): array {
		$ticketType = (self::SOURCE_TICKET_TYPES[$sourceKey] ?? null);
		if ($ticketType !== null) {
			$base['ticketType'] = $ticketType;
		}

		return $base;
	}//end sourceFilters()

	/**
	 * Add an evidence item for a row that belongs to the run's subject.
	 *
	 * @param EvidenceHarvest $run The harvest.
	 * @param mixed           $row One row of the current source.
	 *
	 * @return void
	 */
	private function collectWhenMatching(EvidenceHarvest $run, $row): void {
		$data = $this->toArray(row: $row);
		if ($data === null) {
			return;
		}

		if ($this->matchesSubject(data: $data, run: $run) === false) {
			return;
		}

		$run->items[] = new EvidenceItem(
			self::SOURCE_ID,
			$this->contentHash(sourceKey: $run->sourceKey, data: $data),
			EvidenceItem::STATUS_COLLECTED,
			[
				'schema' => $run->sourceKey,
				'objectId' => (string)($data['id'] ?? ($data['uuid'] ?? '')),
				'caseUuid' => $run->caseUuid,
			]
		);
	}//end collectWhenMatching()

	/**
	 * Whether an object belongs to the subject via own identity or a FK link.
	 *
	 * The link fields (`@self` or FK names) are those of the run's source.
	 *
	 * @param array<string, mixed> $data The object data.
	 * @param EvidenceHarvest $run The harvest: its subject and source.
	 *
	 * @return bool True when the object belongs to the subject.
	 */
	private function matchesSubject(array $data, EvidenceHarvest $run): bool {
		$subjectId = $run->subjectId;
		foreach (self::SUBJECT_LINKS[$run->sourceKey] as $field) {
			if (in_array($subjectId, self::linkedIds(data: $data, field: $field), true) === true) {
				return true;
			}
		}

		return false;
	}//end matchesSubject()

	/**
	 * The ids one link field of the object points at; `@self` is the object's own id and, when
	 * set, its contacts UID.
	 *
	 * @param array<string, mixed> $data  The object.
	 * @param string               $field The link field, or `@self`.
	 *
	 * @return array<int, string> The ids the field names.
	 */
	private static function linkedIds(array $data, string $field): array {
		if ($field !== '@self') {
			return [(string)($data[$field] ?? '')];
		}

		$ids         = [(string)($data['id'] ?? ($data['uuid'] ?? ''))];
		$contactsUid = (string)($data['contactsUid'] ?? '');
		if ($contactsUid !== '') {
			$ids[] = $contactsUid;
		}

		return $ids;
	}//end linkedIds()

	/**
	 * Stable content hash for idempotent dedupe (source key + object id).
	 *
	 * @param string $sourceKey The harvested source key.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return string A `sha256:` prefixed hash.
	 */
	private function contentHash(string $sourceKey, array $data): string {
		$objectId = (string)($data['id'] ?? ($data['uuid'] ?? ''));
		return 'sha256:' . hash('sha256', $sourceKey . ':' . $objectId);
	}//end contentHash()

	/**
	 * The ticket supertype resolver: the one given, or the container's.
	 *
	 * @return TicketServiceInterface The resolver.
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-016-pipelinq-evidence-source-registration
	 */
	private function tickets(): TicketServiceInterface {
		return $this->ticketService ?? $this->container->get(TicketServiceInterface::class);
	}//end tickets()

	/**
	 * Resolve the schema id backing one harvested source.
	 *
	 * Ticket-backed sources (request / contactmoment) live in the unified `ticket`
	 * schema; every other source keeps its own schema config key.
	 *
	 * @param string $sourceKey The source key.
	 *
	 * @return string The schema id, or '' when unprovisioned.
	 */
	private function resolveSourceSchemaId(string $sourceKey): string {
		if (isset(self::SOURCE_TICKET_TYPES[$sourceKey]) === true) {
			return $this->tickets()->getSchemaId();
		}

		$configKey = (self::SOURCE_SCHEMA_KEYS[$sourceKey] ?? '');
		if ($configKey === '') {
			return '';
		}

		return $this->appConfig->getValueString(AppIdentity::APP_ID, $configKey, '');
	}//end resolveSourceSchemaId()

	/**
	 * Resolve the ObjectService, register id and subject schema ids.
	 *
	 * The ticket-backed sources (request / contactmoment) resolve to the single
	 * unified `ticket` schema; the others keep their own schema config key.
	 *
	 * @return array{0: object, 1: string, 2: array<string, string>}|null
	 *                                                                    Null when unprovisioned or OR is unavailable.
	 */
	private function resolveContext(): ?array {
		$registerId = $this->resolvedRegisterId();
		if ($registerId === '') {
			return null;
		}

		$schemaIds = [];
		foreach (array_keys(self::SUBJECT_LINKS) as $sourceKey) {
			$schemaId = $this->resolveSourceSchemaId(sourceKey: $sourceKey);
			if ($schemaId === '') {
				return null;
			}

			$schemaIds[$sourceKey] = $schemaId;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			return null;
		}

		return [$objectService, $registerId, $schemaIds];
	}//end resolveContext()

	/**
	 * Query a source's objects, tolerating an OR read failure.
	 *
	 * A ticket-backed source narrows the unified `ticket` schema with the
	 * `ticketType` discriminator so each subtype still harvests only its own rows.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $filters       Register, schema and an optional ticketType.
	 *
	 * @return array<int, mixed> The rows (empty on failure).
	 */
	private function safeFindAll(object $objectService, array $filters): array {
		try {
			$rows = $objectService->findAll(
				[
					'filters' => $filters,
					'limit' => 5000,
				]
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq DSAR evidence harvest: schema read failed',
				['schema' => $filters['schema'], 'exception' => $e->getMessage()]
			);
			return [];
		}

		if (is_array($rows) === true) {
			return $rows;
		}

		return [];
	}//end safeFindAll()
}//end class
