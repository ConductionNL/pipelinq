<?php

/**
 * Ticket Service.
 *
 * Single resolution point for the unified `ticket` supertype
 * (unify-ticket-supertype). Every consumer that used to resolve one of the three
 * legacy schemas — `request`, `complaint`, `contactmoment` — now reads and writes
 * `ticket` through this service, narrowing to a subtype with the `ticketType`
 * discriminator instead of switching schema.
 *
 * FIELD RENAMES (legacy -> ticket). Consumers reading a migrated object MUST use
 * the ticket field names:
 *   request.requestedAt      -> occurredAt
 *   contactmoment.subject    -> title
 *   contactmoment.summary    -> description
 *   contactmoment.contactedAt-> occurredAt
 *   contactmoment.agent      -> assignee
 *   contactmoment.request    -> parentTicket
 *   complaint.assignedTo     -> assignee
 *   complaint.category       -> complaintCategory
 * All other field names are unchanged.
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
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Mcp\McpRecordUpdate;
use OCA\Pipelinq\Mcp\McpTransition;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Resolver + read/write facade for the unified ticket schema.
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Every curated ticket MCP tool is a public method here:
 *   OpenRegister's attribute scanner reflects this class by contract (PipelinqScannableServices).
 * @SuppressWarnings(PHPMD.TooManyMethods) The same tool surface, one method per lifecycle transition.
 */
class TicketService implements TicketServiceInterface {

	/**
	 * Every `format: date-time` property on the ticket schema.
	 *
	 * Kept in step with lib/Settings/register.d/99-unify-ticket-supertype.json;
	 * consumed by sanitizeForSave() to undo OpenRegister's read-side date format.
	 *
	 * @var array<int, string>
	 */
	public const DATE_TIME_FIELDS = [
		'occurredAt',
		'slaDeadline',
		'resolvedAt',
	];

	/**
	 * Properties that are required on one facet of the ticket supertype only.
	 *
	 * OpenRegister validates `required` per schema, and `ticket` holds three
	 * facets under one schema, so a schema-level `required: [direction]` would
	 * refuse every request and every complaint as well. The per-facet guard
	 * therefore lives on the write path, which is the only place that knows
	 * which facet it is writing.
	 *
	 * @var array<string, array<int, string>>
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-direction-is-a-first-class-field-req-cmd-001
	 */
	public const FACET_REQUIRED = [
		self::TYPE_CONTACTMOMENT => ['direction'],
	];

	/**
	 * The words a user writes when they mean one of the ticket subtypes,
	 * bilingual NL/EN, keyed by the subtype they name. Consumed by
	 * detectTypeInText(); the subtype vocabulary lives with the subtype.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_VOCABULARY = [
		self::TYPE_REQUEST => '/\b(request|requests|verzoek|verzoeken|aanvraag|aanvragen)\b/u',
		self::TYPE_MELDING => '/\b(melding|meldingen)\b/u',
		self::TYPE_CONTACTMOMENT => '/\b(contactmoment|contactmomenten|contact)\b/u',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param McpAnswer $mcp Shapes what the MCP tools on this service answer.
	 * @param McpTransition|null $transitions Runs the ticket's declared lifecycle transitions;
	 *                                        null answers `not_configured` from the transition tools.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly McpAnswer $mcp,
		private readonly ?McpTransition $transitions = null,
	) {
	}//end __construct()

	/**
	 * Get the OpenRegister ObjectService.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface The object service.
	 *
	 * @throws RuntimeException If OpenRegister is not available.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end getObjectService()

	/**
	 * The pipelinq register id.
	 *
	 * Fails closed: '' means "unconfigured". Callers must gate on
	 * {@see isConfigured()} and refuse the OpenRegister call — an empty
	 * register must never be handed to OpenRegister, because ObjectService
	 * skips setRegister() for an empty value and the query then silently
	 * inherits whatever register context an earlier call in the same request
	 * left on the shared service instance. The empty case is logged so an
	 * unprovisioned instance is visible rather than silent.
	 *
	 * @return string The register id ('' when unconfigured).
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function getRegisterId(): string {
		$registerId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($registerId === '') {
			$this->logger->warning(
				'Pipelinq: app-config "register" is not configured; ticket reads/writes are refused, not run unscoped'
			);
		}

		return $registerId;
	}//end getRegisterId()

	/**
	 * The unified ticket schema id.
	 *
	 * Fails closed: '' means "unconfigured". Callers must gate on
	 * {@see isConfigured()} and refuse the OpenRegister call — an empty schema
	 * must never be handed to OpenRegister, because ObjectService skips
	 * setSchema() for an empty value and the query then silently inherits
	 * whatever schema context an earlier call in the same request left on the
	 * shared service instance. The empty case is logged so an unprovisioned
	 * instance is visible rather than silent.
	 *
	 * @return string The schema id ('' when unconfigured).
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function getSchemaId(): string {
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($schemaId === '') {
			$this->logger->warning(
				'Pipelinq: app-config "ticket_schema" is not configured; ticket reads/writes are refused, not run unscoped'
			);
		}

		return $schemaId;
	}//end getSchemaId()

	/**
	 * Whether the register + ticket schema are both provisioned.
	 *
	 * @return bool True when the ticket surface is usable.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function isConfigured(): bool {
		return $this->getRegisterId() !== '' && $this->getSchemaId() !== '';
	}//end isConfigured()

	/**
	 * Recognise which ticket subtype a piece of free text is about.
	 *
	 * The subtype vocabulary belongs with the subtypes themselves, so callers
	 * that read natural language (Navi) do not each carry their own copy of the
	 * NL/EN words for "request" and "interaction".
	 *
	 * @param string $text Free text, e.g. a natural-language query.
	 *
	 * @return string|null One of the TYPE_* constants, or null when the text
	 *                     names no subtype.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function detectTypeInText(string $text): ?string {
		$lower = mb_strtolower($text);
		foreach (self::TYPE_VOCABULARY as $ticketType => $pattern) {
			if (preg_match($pattern, $lower) === 1) {
				return $ticketType;
			}
		}

		return null;
	}//end detectTypeInText()

	/**
	 * Find tickets of one subtype.
	 *
	 * Returns [] (never throws) when the schema is unprovisioned or OpenRegister
	 * is unavailable, so callers can degrade to an empty surface.
	 *
	 * @param string $ticketType One of the TYPE_* constants.
	 * @param array<string, mixed> $extraFilters Additional OR filters merged in.
	 * @param int $limit Max rows.
	 * @param array<string, string> $sort Order, as `[field => asc|desc]`. Empty keeps the store's own order.
	 *
	 * @return array<int, mixed> The matching ticket rows.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-unified-tickets-workspace
	 */
	public function findByType(string $ticketType, array $extraFilters = [], int $limit = 10000, array $sort = []): array {
		if ($this->isConfigured() === false) {
			return [];
		}

		$filters = array_merge(
			[
				'register' => $this->getRegisterId(),
				'schema' => $this->getSchemaId(),
				'ticketType' => $ticketType,
			],
			$extraFilters
		);

		$query = ['filters' => $filters, 'limit' => $limit];
		if ($sort !== []) {
			$query['sort'] = $sort;
		}

		return $this->findAllLogged(query: $query, ticketType: $ticketType);
	}//end findByType()

	/**
	 * Tickets of several subtypes in one read, grouped by subtype.
	 *
	 * Answers what one findByType() call per subtype answers (each subtype
	 * capped at $limit, in the store's order), from one query on the list of
	 * subtypes instead of one query each. Only when that read fills its whole
	 * cap could a busy subtype have pushed another out of it; then each
	 * subtype is read on its own, as before.
	 *
	 * @param array<int, string>   $ticketTypes  TYPE_* constants, in the order the answer keeps.
	 * @param array<string, mixed> $extraFilters Additional OR filters merged in.
	 * @param int                  $limit        Max rows per subtype.
	 *
	 * @return array<string, array<int, mixed>> The matching ticket rows per subtype; [] for a subtype without any.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-unified-tickets-workspace
	 */
	public function findByTypes(array $ticketTypes, array $extraFilters = [], int $limit = 10000): array {
		$grouped = array_fill_keys($ticketTypes, []);
		if ($this->isConfigured() === false || $grouped === []) {
			return $grouped;
		}

		$cap = ($limit * count($grouped));
		$filters = array_merge(
			[
				'register' => $this->getRegisterId(),
				'schema' => $this->getSchemaId(),
				'ticketType' => array_keys($grouped),
			],
			$extraFilters
		);
		$rows = $this->findAllLogged(query: ['filters' => $filters, 'limit' => $cap], ticketType: implode(',', array_keys($grouped)));
		if (count($rows) >= $cap) {
			foreach (array_keys($grouped) as $ticketType) {
				$grouped[$ticketType] = $this->findByType(ticketType: (string)$ticketType, extraFilters: $extraFilters, limit: $limit);
			}

			return $grouped;
		}

		foreach ($rows as $row) {
			$ticketType = $this->ticketTypeOf(row: $row);
			if (isset($grouped[$ticketType]) === true && count($grouped[$ticketType]) < $limit) {
				$grouped[$ticketType][] = $row;
			}
		}

		return $grouped;
	}//end findByTypes()

	/**
	 * The subtype a ticket row names; '' when it names none.
	 *
	 * @param mixed $row The row: an entity or an array.
	 *
	 * @return string The ticketType.
	 */
	private function ticketTypeOf(mixed $row): string {
		if ($row instanceof \JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return '';
		}

		return (string)($row['ticketType'] ?? '');
	}//end ticketTypeOf()

	/**
	 * The tickets matching the query, none (logged) when OpenRegister fails.
	 *
	 * @param array<string, mixed> $query      The findAll query.
	 * @param string               $ticketType The subtype, for the log.
	 *
	 * @return array<int, mixed> The matching ticket rows.
	 */
	private function findAllLogged(array $query, string $ticketType): array {
		try {
			return $this->getObjectService()->findAll($query);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'TicketService.findByType failed',
				['ticketType' => $ticketType, 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end findAllLogged()

	/**
	 * Create or update a ticket of one subtype.
	 *
	 * The `ticketType` discriminator is always forced onto the payload so a
	 * caller can never write an untyped ticket.
	 *
	 * @param string $ticketType One of the TYPE_* constants.
	 * @param array<string, mixed> $payload The ticket fields.
	 * @param string|null $uuid Existing ticket uuid, or null to create.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface The saved ticket.
	 *   ObjectServiceInterface::saveObject() is declared against the CONTRACT,
	 *   not the concrete Db\ObjectEntity — narrowing it here was a phpstan error
	 *   and would have broken any alternative entity implementation.
	 *
	 * @throws RuntimeException If the ticket surface is unconfigured.
	 * @throws InvalidArgumentException When assertFacetFields() refuses the
	 *   payload: a required facet field is missing, the direction is not one
	 *   this app offers, or the case set holds a duplicate. Declared here
	 *   because callers catch it to answer 400, and without the tag static
	 *   analysis reads that catch as dead.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function save(string $ticketType, array $payload, ?string $uuid = null): object {
		if ($this->isConfigured() === false) {
			throw new RuntimeException('Ticket register or schema not configured.');
		}

		$payload = $this->sanitizeForSave(payload: $payload);

		$this->assertFacetFields(ticketType: $ticketType, payload: $payload);

		$payload['ticketType'] = $ticketType;
		if ($uuid === null) {
			$payload = $this->withClientMunicipality(payload: $payload);
		}

		return $this->getObjectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->getRegisterId(), schema: $this->getSchemaId()),
				uuid: $uuid
			)
		);
	}//end save()

	/**
	 * A new ticket without a municipality takes its client's. A municipality
	 * given in the payload is kept, and without a client, a client without a
	 * municipality or a client that cannot be read the payload is unchanged.
	 *
	 * @param array<string, mixed> $payload The new ticket's fields.
	 *
	 * @return array<string, mixed> The fields, with the client's municipality when it applies.
	 *
	 * @spec openspec/changes/requests-municipality-per-contact/specs/served-municipality/spec.md
	 */
	private function withClientMunicipality(array $payload): array {
		$given = ($payload['municipality'] ?? null);
		if (is_string($given) === true && trim($given) !== '') {
			return $payload;
		}

		$clientId = ($payload['client'] ?? null);
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if (is_string($clientId) === false || trim($clientId) === '' || $schema === '') {
			return $payload;
		}

		try {
			$client = $this->getObjectService()->find(
				id: $clientId,
				options: new ObjectFindOptions(register: $this->getRegisterId(), schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->info(
				'Pipelinq: the client of a new ticket could not be read; its municipality is not copied',
				['client' => $clientId, 'exception' => $e->getMessage()]
			);
			return $payload;
		}

		if ($client === null) {
			return $payload;
		}

		$municipality = ($client->getObject()['municipality'] ?? null);
		if (is_array($municipality) === true) {
			$municipality = ($municipality['id'] ?? ($municipality['@self']['id'] ?? null));
		}

		if (is_string($municipality) === true && trim($municipality) !== '') {
			$payload['municipality'] = $municipality;
		}

		return $payload;
	}//end withClientMunicipality()

	/**
	 * Refuse a write that omits a property its facet requires.
	 *
	 * Only fields listed in FACET_REQUIRED for the facet being written are
	 * checked, and the refusal names the property, so a caller reads what it
	 * left out rather than a generic validation failure. An update that does
	 * not carry the field at all is treated the same as a create that omits
	 * it: every ticket write in this app is a full-object write.
	 *
	 * @param string $ticketType One of the TYPE_* constants.
	 * @param array<string, mixed> $payload The ticket fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a required facet field is missing
	 *   or carries a value the schema does not offer.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-direction-is-a-first-class-field-req-cmd-001
	 */
	public function assertFacetFields(string $ticketType, array $payload): void {
		foreach ((self::FACET_REQUIRED[$ticketType] ?? []) as $field) {
			$value = ($payload[$field] ?? null);
			if (is_string($value) === false || trim($value) === '') {
				throw new InvalidArgumentException(
					"A {$ticketType} ticket requires {$field}."
				);
			}
		}

		$direction = ($payload['direction'] ?? null);
		if (is_string($direction) === true && $direction !== ''
			&& in_array($direction, self::DIRECTIONS, true) === false
		) {
			throw new InvalidArgumentException(
				'direction must be one of ' . implode(', ', self::DIRECTIONS) . "; got {$direction}."
			);
		}

		$this->assertCaseSet(payload: $payload);
	}//end assertFacetFields()

	/**
	 * Refuse a case set that is not a set, or a primary outside it.
	 *
	 * Checked on EVERY write rather than only in the filing acts, because an
	 * import, an API call and a flow write through here too, and a duplicate
	 * that lands silently is a set that has stopped being one.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the set holds a duplicate, or the
	 *   primary is not a member of it.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-one-reference-is-the-primary-one-and-it-is-named-req-cms-002
	 */
	private function assertCaseSet(array $payload): void {
		$set = ($payload['caseReferences'] ?? null);
		if (is_array($set) === false || $set === []) {
			return;
		}

		$seen = $this->distinctCaseReferences(set: $set);
		$this->assertPrimaryInCaseSet(payload: $payload, seen: $seen);
	}//end assertCaseSet()

	/**
	 * The non-empty references of a case set, refusing a duplicate.
	 *
	 * @param array<mixed> $set The `caseReferences` set.
	 *
	 * @return array<int, string> The trimmed references.
	 *
	 * @throws InvalidArgumentException When the set holds a duplicate.
	 */
	private function distinctCaseReferences(array $set): array {
		$seen = [];
		foreach ($set as $reference) {
			$reference = trim((string)$reference);
			if ($reference === '') {
				continue;
			}

			if (in_array($reference, $seen, true) === true) {
				throw new InvalidArgumentException("caseReferences already holds {$reference}; a contact moment is filed on a case once.");
			}

			$seen[] = $reference;
		}

		return $seen;
	}//end distinctCaseReferences()

	/**
	 * Refuse a primary case reference that is not a member of the set.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 * @param array<int, string>   $seen    The trimmed references of the set.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the primary is not a member of the set.
	 */
	private function assertPrimaryInCaseSet(array $payload, array $seen): void {
		$primary = trim((string)($payload['primaryCaseReference'] ?? ''));
		if ($primary !== '' && in_array($primary, $seen, true) === false) {
			throw new InvalidArgumentException(
				"primaryCaseReference {$primary} is not one of the cases this contact moment is filed on."
			);
		}
	}//end assertPrimaryInCaseSet()

	/**
	 * Repair OpenRegister's read-side artefacts before a write.
	 *
	 * A read-modify-write against OpenRegister re-validates the WHOLE object,
	 * but its read side hands back `format: date-time` fields as `Y-m-d H:i:s`
	 * (space, no `T`) — which then fails that same format on the way back in
	 * ("Property 'occurredAt' should match format 'date-time'"). Every ticket
	 * write therefore funnels through here.
	 *
	 * Only reshapes values that already parse as an instant; anything that does
	 * not is passed through untouched so genuinely invalid input still fails
	 * validation instead of being silently masked.
	 *
	 * @param array<string, mixed> $payload The ticket fields.
	 *
	 * @return array<string, mixed> The payload with date-times in ISO-8601.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function sanitizeForSave(array $payload): array {
		foreach (self::DATE_TIME_FIELDS as $field) {
			$value = ($payload[$field] ?? null);
			if (is_string($value) === false || $value === '') {
				continue;
			}

			try {
				$payload[$field] = (new DateTimeImmutable($value))->format('c');
			} catch (Exception $e) {
				// Not an instant — leave it for schema validation to reject.
				continue;
			}
		}

		return $payload;
	}//end sanitizeForSave()

	// The attribute sits ABOVE the docblock, which is the other way round
	// from everywhere else in this app. A multi-line PHP attribute breaks the
	// line-walk gate-16 uses to find a method's docblock, so with the usual
	// order the @spec tag below is invisible to it and the method reads as
	// unlinked. The tag is real either way; this makes it checkable.
	#[McpTool(
		name: 'logContactmoment',
		subject: 'contactMoment',
		action: 'create',
		description: 'Log a client interaction as a contactmoment (client, channel, title and direction are '
			. 'required; outcome and notes are optional).',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: false,
		scope: 'create',
		reach: 'instance'
	)]
	/**
	 * Log a client interaction as a contactmoment (client, channel and title
	 * are required; outcome and notes are optional).
	 *
	 * Validates the required arguments, then writes through
	 * save(TYPE_CONTACTMOMENT, ...) so the `ticketType` discriminator is
	 * forced and date-time fields are normalised (sanitizeForSave()).
	 * Migrated out of `OCA\Pipelinq\Mcp\PipelinqToolProvider` (deleted) by
	 * `plq-mcp-provider-surgery`; annotated `#[McpTool]` (OpenRegister
	 * ADR-063 chain 3/3, PR #363) so OpenRegister's AttributeToolScanner can
	 * discover it via `OCA\Pipelinq\Mcp\PipelinqScannableServices`.
	 *
	 * @param string $client The client UUID this interaction is with.
	 * @param string $channel The interaction channel (e.g. telefoon, email, balie, chat).
	 * @param string $title A short summary of the interaction.
	 * @param string $direction Which way the contact ran: inbound, outbound or internal.
	 * @param string|null $outcome Optional outcome (e.g. afgehandeld, doorverbonden, terugbelverzoek).
	 * @param string|null $notes Optional free-text notes about the interaction.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-mcp-provider-exposes-rbac-guarded-crm-write-tools
	 */
	public function logContactmoment(
		string $client,
		string $channel,
		string $title,
		string $direction = '',
		?string $outcome = null,
		?string $notes = null,
	): array {
		$fields = [
			'client' => trim($client),
			'channel' => trim($channel),
			'title' => trim($title),
			'direction' => trim($direction),
		];

		$refusal = $this->contactmomentRefusal(fields: $fields);
		if ($refusal !== null) {
			return $refusal;
		}

		$payload = $this->contactmomentPayload(fields: $fields, optional: ['outcome' => $outcome, 'description' => $notes]);
		return $this->saveContactmoment(payload: $payload);
	}//end logContactmoment()

	/**
	 * Save a contactmoment and answer with its id, or the MCP error.
	 *
	 * @param array<string, mixed> $payload The contactmoment fields.
	 *
	 * @return array<string, mixed>
	 */
	private function saveContactmoment(array $payload): array {
		try {
			$saved = $this->save(ticketType: self::TYPE_CONTACTMOMENT, payload: $payload);
		} catch (\Exception $e) {
			return $this->mcp->fromException(operation: 'log contactmoment', exception: $e);
		}

		$data = $this->mcp->toArray(item: $saved);

		return [
			'ticketId' => (string)($data['id'] ?? $data['uuid'] ?? ''),
		];
	}//end saveContactmoment()

	/**
	 * The refusal for an invalid logContactmoment() argument or an unconfigured app.
	 *
	 * @param array{client: string, channel: string, title: string, direction: string} $fields The trimmed required arguments.
	 *
	 * @return array<string, mixed>|null The error envelope, or null when the contactmoment may be saved.
	 */
	private function contactmomentRefusal(array $fields): ?array {
		$refusal = $this->contactmomentArgumentError(fields: $fields);
		if ($refusal !== null || $this->isConfigured() === true) {
			return $refusal;
		}

		return $this->mcp->error(
			code: 'not_configured',
			message: 'Pipelinq is not fully configured: the OpenRegister register or ticket schema is missing.'
		);
	}//end contactmomentRefusal()

	/**
	 * The refusal for the first missing or invalid logContactmoment() argument.
	 *
	 * Direction is required on a contactmoment (REQ-CMD-001) and is
	 * deliberately NOT defaulted: a tool that guessed `inbound` would assert
	 * who reached out to whom, silently and often wrongly. The parameter is
	 * optional in the SIGNATURE only, so an existing caller gets a named
	 * refusal instead of a TypeError.
	 *
	 * @param array{client: string, channel: string, title: string, direction: string} $fields The trimmed required arguments.
	 *
	 * @return array<string, mixed>|null The error envelope, or null when every argument is valid.
	 */
	private function contactmomentArgumentError(array $fields): ?array {
		foreach ($fields as $name => $value) {
			if ($value === '') {
				return $this->mcp->error(code: 'invalid_arguments', message: 'Required argument ' . $name . ' is missing.');
			}
		}

		if (in_array($fields['direction'], self::DIRECTIONS, true) === false) {
			return $this->mcp->error(
				code: 'invalid_arguments',
				message: 'Argument direction must be one of ' . implode(', ', self::DIRECTIONS) . '.'
			);
		}

		return null;
	}//end contactmomentArgumentError()

	/**
	 * The contactmoment ticket payload; empty optional fields are left out.
	 *
	 * @param array<string, string>      $fields   The trimmed required arguments.
	 * @param array<string, string|null> $optional The outcome and the notes (as `description`).
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function contactmomentPayload(array $fields, array $optional): array {
		$payload = $fields;
		$payload['occurredAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		foreach ($optional as $name => $value) {
			if ($value !== null && $value !== '') {
				$payload[$name] = $value;
			}
		}

		return $payload;
	}//end contactmomentPayload()

	// The attribute sits ABOVE the docblock, which is the other way round
	// from everywhere else in this app; see logContactmoment(). The same holds for every tool below.
	#[McpTool(
		name: 'createTicket',
		subject: 'ticket',
		action: 'create',
		description: 'Create a request or complaint ticket. ticketType (request or complaint) and title are '
			. 'required; client, description, priority (low, normal, high, urgent) and assignee are '
			. 'optional. Log a contactmoment with pipelinq_logContactmoment instead.',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: false,
		scope: 'create',
		reach: 'instance'
	)]
	/**
	 * Create a request or complaint ticket.
	 *
	 * Validates the arguments first, then writes through save(), which forces
	 * the `ticketType` discriminator and normalises date-time fields.
	 *
	 * @param string      $ticketType  `request` or `complaint`.
	 * @param string      $title       A short summary.
	 * @param string|null $client      Optional client uuid.
	 * @param string|null $description Optional description.
	 * @param string|null $priority    Optional priority.
	 * @param string|null $assignee    Optional Nextcloud user id of the handler.
	 *
	 * @return array<string, mixed> `['ticketId' => ...]`, or an MCP error envelope.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-mcp-provider-exposes-rbac-guarded-crm-write-tools
	 * @orphaned-write-capability exclude MCP tool, reached by OpenRegister's AttributeToolScanner through ServiceRegistrar::MCP_SCANNABLE_SERVICES.
	 */
	public function createTicket(
		string $ticketType,
		string $title,
		?string $client = null,
		?string $description = null,
		?string $priority = null,
		?string $assignee = null,
	): array {
		$ticketType = trim($ticketType);
		$fields = ['title' => trim($title), 'client' => $client, 'description' => $description, 'priority' => $priority, 'assignee' => $assignee];
		$refusal = $this->createTicketRefusal(ticketType: $ticketType, title: $fields['title']);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->writeTicket(ticketType: $ticketType, payload: $this->records()->filled(fields: $fields), uuid: null);
	}//end createTicket()

	#[McpTool(
		name: 'updateTicket',
		subject: 'ticket',
		action: 'update',
		description: 'Change fields of an existing ticket by id: title, description, priority, assignee or '
			. 'client. The status cannot be set here: use startTicket, completeTicket, convertTicket, '
			. 'resolveTicket, rejectTicket or closeTicket.',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Change fields of an existing ticket.
	 *
	 * Validates first (an id, at least one field, no `status`), reads the
	 * ticket (a missing one is `not_found`), then saves the merged ticket
	 * through save() under its own `ticketType`.
	 *
	 * @param string      $id          The ticket uuid.
	 * @param string|null $title       New title.
	 * @param string|null $description New description.
	 * @param string|null $priority    New priority.
	 * @param string|null $assignee    New handler.
	 * @param string|null $client      New client uuid.
	 * @param string|null $status      Refused: the state moves through the transition tools.
	 *
	 * @return array<string, mixed> `['ticketId' => ...]`, or an MCP error envelope.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-mcp-provider-exposes-rbac-guarded-crm-write-tools
	 * @orphaned-write-capability exclude MCP tool, reached by OpenRegister's AttributeToolScanner through ServiceRegistrar::MCP_SCANNABLE_SERVICES.
	 */
	public function updateTicket(
		string $id,
		?string $title = null,
		?string $description = null,
		?string $priority = null,
		?string $assignee = null,
		?string $client = null,
		?string $status = null,
	): array {
		$id = trim($id);
		$changes = $this->records()->filled(
			fields: [
				'title' => trim((string)$title),
				'description' => $description,
				'priority' => $priority,
				'assignee' => $assignee,
				'client' => $client,
			]
		);
		$refusal = ($this->records()->refusal(
			id: $id,
			changes: $changes,
			status: $status,
			statusRefusal: 'The status of a ticket cannot be set by updateTicket: use startTicket, completeTicket, '
				. 'convertTicket, resolveTicket, rejectTicket or closeTicket.'
		) ?? $this->configurationRefusal());
		if ($refusal !== null) {
			return $refusal;
		}

		$stored = $this->records()->stored(
			find: fn (): mixed => $this->getObjectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $this->getRegisterId(), schema: $this->getSchemaId())
			),
			subject: 'ticket'
		);
		if (isset($stored['error']) === true) {
			return $stored;
		}

		return $this->writeTicket(ticketType: (string)($stored['ticketType'] ?? ''), payload: array_merge($stored, $changes), uuid: $id);
	}//end updateTicket()

	/**
	 * The refusal for a createTicket() call, or null when it may be written.
	 *
	 * @param string $ticketType The trimmed subtype.
	 * @param string $title      The trimmed title.
	 *
	 * @return array<string, mixed>|null The envelope, or null.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-mcp-provider-exposes-rbac-guarded-crm-write-tools
	 */
	private function createTicketRefusal(string $ticketType, string $title): ?array {
		if (in_array($ticketType, [self::TYPE_REQUEST, self::TYPE_COMPLAINT], true) === false) {
			return $this->mcp->error(
				code: 'invalid_arguments',
				message: 'Argument ticketType must be request or complaint; log a contactmoment with logContactmoment.'
			);
		}

		if ($title === '') {
			return $this->mcp->error(code: 'invalid_arguments', message: 'Required argument title is missing.');
		}

		return $this->configurationRefusal();
	}//end createTicketRefusal()

	/**
	 * The not_configured refusal when the ticket register or schema is missing, else null.
	 *
	 * @return array<string, mixed>|null The envelope, or null.
	 */
	private function configurationRefusal(): ?array {
		if ($this->isConfigured() === true) {
			return null;
		}

		return $this->mcp->error(
			code: 'not_configured',
			message: 'Pipelinq is not fully configured: the OpenRegister register or ticket schema is missing.'
		);
	}//end configurationRefusal()

	/**
	 * Save a ticket through save() and answer with its id, or the MCP error.
	 *
	 * @param string               $ticketType The subtype.
	 * @param array<string, mixed> $payload    The fields.
	 * @param string|null          $uuid       The ticket to update, or null to create.
	 *
	 * @return array<string, mixed> `['ticketId' => ...]`, or an MCP error envelope.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-mcp-provider-exposes-rbac-guarded-crm-write-tools
	 */
	private function writeTicket(string $ticketType, array $payload, ?string $uuid): array {
		$operation = 'update ticket';
		if ($uuid === null) {
			$operation = 'create ticket';
		}

		$saved = $this->records()->saved(
			save: fn (): mixed => $this->save(ticketType: $ticketType, payload: $payload, uuid: $uuid),
			operation: $operation
		);
		if (isset($saved['error']) === true) {
			return $saved;
		}

		return ['ticketId' => (string)($saved['id'] ?? $saved['uuid'] ?? $uuid ?? '')];
	}//end writeTicket()

	#[McpTool(
		name: 'startTicket',
		subject: 'ticket',
		action: 'start',
		description: 'Pick up a new ticket for handling (new to in_progress), by id. Allowed for the assignee or '
			. 'a member of the sales group. A ticket in another state answers conflict.',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `start` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function startTicket(string $id): array {
		return $this->transition(id: $id, action: 'start');
	}//end startTicket()

	#[McpTool(
		name: 'completeTicket',
		subject: 'ticket',
		action: 'complete',
		description: 'Resolve a request ticket successfully (in_progress to completed), by id. Allowed for the '
			. 'assignee. A ticket in another state answers conflict.',
		readOnlyHint: false,
		destructiveHint: true,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `complete` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function completeTicket(string $id): array {
		return $this->transition(id: $id, action: 'complete');
	}//end completeTicket()

	#[McpTool(
		name: 'convertTicket',
		subject: 'ticket',
		action: 'convert',
		description: 'Convert a request ticket into a case (new, in_progress or awaiting_customer to converted), '
			. 'by id. Allowed for the assignee. A ticket in another state answers conflict.',
		readOnlyHint: false,
		destructiveHint: true,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `convert` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function convertTicket(string $id): array {
		return $this->transition(id: $id, action: 'convert');
	}//end convertTicket()

	#[McpTool(
		name: 'resolveTicket',
		subject: 'ticket',
		action: 'resolve',
		description: 'Resolve a complaint ticket (in_progress to resolved), by id. Allowed for the assignee. A '
			. 'ticket in another state answers conflict.',
		readOnlyHint: false,
		destructiveHint: true,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `resolve` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function resolveTicket(string $id): array {
		return $this->transition(id: $id, action: 'resolve');
	}//end resolveTicket()

	#[McpTool(
		name: 'rejectTicket',
		subject: 'ticket',
		action: 'reject',
		description: 'Reject a ticket as unfounded or out of scope (new or in_progress to rejected), by id. '
			. 'Allowed for the assignee or a member of the sales group. A ticket in another state answers '
			. 'conflict.',
		readOnlyHint: false,
		destructiveHint: true,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `reject` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function rejectTicket(string $id): array {
		return $this->transition(id: $id, action: 'reject');
	}//end rejectTicket()

	#[McpTool(
		name: 'closeTicket',
		subject: 'ticket',
		action: 'close',
		description: 'Close a contactmoment ticket (new or in_progress to closed), by id. Allowed for the '
			. 'assignee. A ticket in another state answers conflict.',
		readOnlyHint: false,
		destructiveHint: true,
		idempotentHint: true,
		scope: 'update',
		reach: 'instance'
	)]
	/**
	 * Apply the ticket's declared `close` transition.
	 *
	 * @param string $id The ticket uuid.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 * @spec   openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	public function closeTicket(string $id): array {
		return $this->transition(id: $id, action: 'close');
	}//end closeTicket()

	/**
	 * The steps the ticket tools share with the other curated update tools.
	 *
	 * @return McpRecordUpdate
	 */
	private function records(): McpRecordUpdate {
		return new McpRecordUpdate(mcp: $this->mcp);
	}//end records()

	/**
	 * Run one of the ticket's declared transitions.
	 *
	 * @param string $id     The ticket uuid.
	 * @param string $action The transition.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	private function transition(string $id, string $action): array {
		if ($this->transitions === null) {
			return $this->mcp->error(code: 'not_configured', message: 'Ticket transitions are not available on this instance.');
		}

		return $this->transitions->run(objectId: $id, action: $action, subject: 'ticket');
	}//end transition()

}//end class
