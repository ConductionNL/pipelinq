<?php

/**
 * Pipelinq UnifyClientContactIdentity.
 *
 * Idempotent, non-destructive repair step that makes the Nextcloud addressbook
 * the single person/organisation identity store for pipelinq (CROSS-APP
 * INTERFACE CONTRACT #2). For every existing `client` and `contact` object it
 * resolves an existing Nextcloud Contact (matching on email first, then KvK/ORG
 * for organisations) — or creates one from the object's existing identity
 * fields via the EXISTING ContactVcardService — and stores the resulting
 * `contactsUid` on the object. The (now denormalised) identity fields
 * (`name`/`email`/`phone`/`address`/`website`) are KEPT in place as the initial
 * mirror value; nothing is ever deleted. It then re-keys every contactmoment
 * interaction to the canonical `contactsUid` of its linked `client`, leaving
 * the contactmoment's `client` reference untouched as a soft back-reference.
 * Contactmomenten are a subtype of the unified `ticket` schema
 * (unify-ticket-supertype) and are read with a `ticketType=contactmoment`
 * filter rather than from a schema of their own.
 *
 * Provenance: one MDM `sourceRecord` (sourceSystem `pipelinq-identity-unify`) is
 * written per resolved object so the golden-record/dedup layer can later
 * collapse duplicate identities. The step never overwrites a non-empty
 * `contactsUid`, is safe to re-run, and is resumable after a partial run. It is
 * fail-safe: when OpenRegister or the Contacts manager is unavailable it logs a
 * warning and exits cleanly without marking the migration complete or deleting
 * any data.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCA\Pipelinq\Repair\Support\SystemRunner;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * One-shot, re-runnable repair step that resolves every client/contact to a
 * Nextcloud Contact (contactsUid) and re-keys contactmoment interactions.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) A cohesive idempotent migration: resolve
 *  client identities, resolve contact identities, match-or-create NC contacts, and re-key
 *  contactmomenten are one unit of work, deliberately kept in a single repair step.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class UnifyClientContactIdentity implements IRepairStep {
	use CastingPayloadToArray;
	use ContainerObjectServiceLookup;
	use SystemRunner;

	/**
	 * Source-system tag written on every MDM sourceRecord this repair creates.
	 *
	 * @var string
	 */
	private const SOURCE_SYSTEM = 'pipelinq-identity-unify';

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ContactVcardServiceInterface $contactVcardService The existing vCard sync service (reused, no new engine).
	 * @param ContainerInterface $container The DI container (OR ObjectService + Contacts IManager).
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket` supertype.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IAppConfig $appConfig,
		private readonly ContactVcardServiceInterface $contactVcardService,
		private readonly ContainerInterface $container,
		private readonly TicketServiceInterface $ticketService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec exclude repair-step display name accessor, no behavioural spec surface.
	 */
	#[\Override]
	public function getName(): string {
		return 'Unify pipelinq client/contact identity on Nextcloud contacts (idempotent, non-destructive)';
	}//end getName()

	/**
	 * Run the migration.
	 *
	 * Fail-safe: every failure is caught and reported as a warning; the upgrade
	 * is never failed. Non-destructive: no identity field is deleted, no
	 * contactmoment.client reference is removed, no non-empty contactsUid is
	 * overwritten. Re-runnable and resumable.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$target = $this->migrationTarget(output: $output);
		if ($target === null) {
			return;
		}

		$result = $this->migrate(objectService: $target['objectService'], register: $target['register']);

		$output->info(
			sprintf(
				'Client/contact identity unification: %d clients linked, %d contacts linked, %d already-linked skipped, '
				. '%d contactmomenten re-keyed, %d unresolved. No identity field, contactmoment.client reference, '
				. 'or existing contactsUid was deleted or overwritten.',
				$result['clientsLinked'],
				$result['contactsLinked'],
				$result['skipped'],
				$result['momentsRekeyed'],
				$result['unresolved']
			)
		);
		$this->logger->info('Client/contact identity unification completed', $result);
	}//end run()

	/**
	 * The object service and register to migrate, or null (with a warning) when one is missing.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return array{objectService: object, register: string}|null The target, or null to skip.
	 */
	private function migrationTarget(IOutput $output): ?array {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			return self::skipped(output: $output, reason: 'OpenRegister not installed');
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($register === '') {
			return self::skipped(output: $output, reason: 'Pipelinq register not configured');
		}

		$objectService = $this->resolveObjectService();
		if ($objectService === null) {
			return self::skipped(output: $output, reason: 'OpenRegister ObjectService unavailable');
		}

		return ['objectService' => $objectService, 'register' => $register];
	}//end migrationTarget()

	/**
	 * Warn that the unification is skipped, and why.
	 *
	 * @param IOutput $output The output interface.
	 * @param string  $reason What is missing.
	 *
	 * @return null Always null, so a caller can return it as "skip".
	 */
	private static function skipped(IOutput $output, string $reason): ?array {
		$output->warning($reason . ' — skipping client/contact identity unification.');
		return null;
	}//end migrationTarget()

	/**
	 * Perform the full unification. Returns a counters summary plus the
	 * {objectId => contactsUid} audit map under the `auditMap` key.
	 *
	 * Directly callable from a unit test with a stubbed ObjectService.
	 *
	 * @param object $objectService The OR ObjectService (setRegister->setSchema->findAll/saveObject).
	 * @param string $register The register id/slug.
	 *
	 * @return array<string,mixed> Counters + auditMap.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 * @spec openspec/specs/unify-client-contact/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) IdentityKind's named constructors are the only way to build one.
	 */
	public function migrate(object $objectService, string $register): array {
		$clientSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		$contactSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');

		// Contactmomenten live in the unified `ticket` schema and are narrowed by
		// the `ticketType` discriminator (unify-ticket-supertype).
		$momentSchema = $this->ticketService->getSchemaId();

		$clients = new IdentityCollection(objectService: $objectService, register: $register, schema: $clientSchema);
		$contacts = new IdentityCollection(objectService: $objectService, register: $register, schema: $contactSchema);
		$tally = new IdentityTally();
		$this->resolveCollection(pass: new IdentityPass(collection: $clients, kind: IdentityKind::client()), tally: $tally);
		$this->resolveCollection(pass: new IdentityPass(collection: $contacts, kind: IdentityKind::contact()), tally: $tally);

		$moments = new IdentityCollection(objectService: $objectService, register: $register, schema: $momentSchema);
		return $tally->summary(momentsRekeyed: $this->rekeyClientMoments(moments: $moments, tally: $tally));
	}//end migrate()

	/**
	 * Resolve every object of one collection and tally the outcomes; an
	 * unconfigured collection is skipped.
	 *
	 * @param IdentityPass  $pass  The collection and the kind of identity in it.
	 * @param IdentityTally $tally The tally of this migrate() call.
	 *
	 * @return void
	 */
	private function resolveCollection(IdentityPass $pass, IdentityTally $tally): void {
		$collection = $pass->collection;
		if ($collection->schema === '') {
			return;
		}

		foreach ($this->readAll(objectService: $collection->objectService, register: $collection->register, schema: $collection->schema) as $object) {
			$outcome = $this->resolveObject(pass: $pass, object: $object);
			$uid = $outcome['contactsUid'];
			if ($uid !== null) {
				$tally->mapClientRefs(refs: $this->clientRefsOf(pass: $pass, object: $object), contactsUid: $uid);
				$tally->audit(object: $object, contactsUid: $uid);
			}

			$tally->count(status: $outcome['status'], kind: $pass->kind);
		}
	}//end resolveCollection()

	/**
	 * The references a contactmoment may use for a client object; none for
	 * a contact, whose contactmomenten are not re-keyed.
	 *
	 * @param IdentityPass        $pass   The collection and its kind.
	 * @param array<string,mixed> $object The object.
	 *
	 * @return array<int,string> The references.
	 */
	private function clientRefsOf(IdentityPass $pass, array $object): array {
		if ($pass->kind->isClient() === false) {
			return [];
		}

		return $this->refsOf(object: $object);
	}//end clientRefsOf()

	/**
	 * Re-key the contactmomenten of the clients this pass linked; nothing
	 * when there is no ticket schema or no client was linked.
	 *
	 * @param IdentityCollection $moments The ticket schema collection.
	 * @param IdentityTally      $tally   The tally holding the linked client references.
	 *
	 * @return int The number of contactmomenten re-keyed.
	 */
	private function rekeyClientMoments(IdentityCollection $moments, IdentityTally $tally): int {
		if ($moments->schema === '' || $tally->clientUidByRef() === []) {
			return 0;
		}

		return $this->rekeyContactmomenten(
			objectService: $moments->objectService,
			register: $moments->register,
			schema: $moments->schema,
			clientUidByRef: $tally->clientUidByRef()
		);
	}//end rekeyClientMoments()

	/**
	 * Resolve (or create) the NC contact for one client/contact and persist its
	 * contactsUid. Idempotent: a non-empty contactsUid is never overwritten.
	 * Non-destructive: identity fields are kept as the mirror.
	 *
	 * @param IdentityPass        $pass   The collection to save back to and the kind of identity.
	 * @param array<string,mixed> $object The pipelinq object.
	 *
	 * @return array{status:string, contactsUid:?string} status one of linked/skipped/unresolved.
	 */
	private function resolveObject(IdentityPass $pass, array $object): array {
		$existingUid = (string)($object['contactsUid'] ?? '');
		if ($existingUid !== '') {
			// Already linked on a prior run — no-op (never overwrite).
			return ['status' => 'skipped', 'contactsUid' => $existingUid];
		}

		if ($this->objectIdOf(object: $object) === '') {
			return ['status' => 'unresolved', 'contactsUid' => null];
		}

		return $this->linkObject(pass: $pass, object: $object);
	}//end resolveObject()

	/**
	 * Link an object with an id to a Nextcloud contact and write its
	 * provenance record.
	 *
	 * @param IdentityPass        $pass   The collection and the kind of identity.
	 * @param array<string,mixed> $object The pipelinq object.
	 *
	 * @return array{status:string, contactsUid:?string} linked, or unresolved when no contact could be found or made.
	 */
	private function linkObject(IdentityPass $pass, array $object): array {
		$contactsUid = $this->resolveContactsUid(pass: $pass, object: $object);
		if ($contactsUid === null || $contactsUid === '') {
			return ['status' => 'unresolved', 'contactsUid' => null];
		}

		$this->writeSourceRecord(pass: $pass, object: $object, currentMasterEntity: $contactsUid);

		return ['status' => 'linked', 'contactsUid' => $contactsUid];
	}//end linkObject()

	/**
	 * The contactsUid of an object: an existing NC contact, persisted on the
	 * object, or else a new one made through ContactVcardService.
	 *
	 * @param IdentityPass        $pass   The collection and the kind of identity.
	 * @param array<string,mixed> $object The pipelinq object.
	 *
	 * @return string|null The contactsUid, or null when none could be found or made.
	 */
	private function resolveContactsUid(IdentityPass $pass, array $object): ?string {
		// 1) Try to match an EXISTING NC contact (email first, then KvK/ORG).
		$contactsUid = $this->matchExistingContact(object: $object);
		if ($contactsUid !== null) {
			$linked = $object;
			$linked['contactsUid'] = $contactsUid;
			$this->persistContactsUid(collection: $pass->collection, object: $linked);
			return $contactsUid;
		}

		// 2) No match — create one from the existing identity fields via the
		// EXISTING ContactVcardService::syncToContacts (reuse, no new engine).
		// It writes the vCard AND stores contactsUid back on the object.
		return $this->createContactViaSync(objectType: $pass->kind->objectType, objectId: $this->objectIdOf(object: $object));
	}//end resolveContactsUid()

	/**
	 * The id of a pipelinq object: its id, else its uuid, else empty.
	 *
	 * @param array<string,mixed> $object The object.
	 *
	 * @return string The id.
	 */
	private function objectIdOf(array $object): string {
		return (string)($object['id'] ?? $object['uuid'] ?? '');
	}//end objectIdOf()

	/**
	 * Match an existing Nextcloud Contact for an object by email first, then by
	 * KvK/ORG for organisations. Returns the matched UID or null.
	 *
	 * Uses the Contacts IManager search (positional args) the same way the
	 * existing contact-sync/import flow does. The OR `contacts-actions`
	 * integration provider fronts the same IManager surface; this resolution
	 * stays inside that boundary and never issues a hard-coded cross-app HTTP
	 * call (ADR-022).
	 *
	 * @param array<string,mixed> $object The pipelinq object.
	 *
	 * @return string|null The matched contactsUid, or null when none matches.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) IManager availability guard, prioritised
	 *   email/ORG search-term assembly, and a per-term search loop with per-hit UID extraction —
	 *   a cohesive best-effort match wrapped in fault-tolerant try/catch blocks.
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Same rationale: independent guards and the
	 *   search/hit loops inflate the theoretical path count.
	 */
	private function matchExistingContact(array $object): ?string {
		$contactsManager = $this->enabledContactsManager();
		if ($contactsManager === null) {
			return null;
		}

		return $this->firstMatchingUid(contactsManager: $contactsManager, searchTerms: $this->contactSearchTerms(object: $object));
	}//end matchExistingContact()

	/**
	 * Resolve the Contacts manager, or null (logged when unresolvable) when it is unavailable or disabled.
	 *
	 * @return mixed The Contacts manager, or null.
	 */
	private function enabledContactsManager(): mixed {
		try {
			$contactsManager = $this->container->get('OCP\Contacts\IManager');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: Contacts IManager not resolvable',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		if (method_exists($contactsManager, 'isEnabled') === true && $contactsManager->isEnabled() === false) {
			return null;
		}

		return $contactsManager;
	}//end enabledContactsManager()

	/**
	 * The contact searches for an object, in match priority.
	 *
	 * Match priority: email, then ORG name for organisations (KvK is carried
	 * as the ORG/X-KVK vCard property by the property builder).
	 *
	 * @param array<string, mixed> $object The client or contact object.
	 *
	 * @return array<int, array{term: string, props: array<int, string>}> The searches.
	 */
	private function contactSearchTerms(array $object): array {
		$searchTerms = [];
		$email = (string)($object['email'] ?? '');
		if ($email !== '') {
			$searchTerms[] = ['term' => $email, 'props' => ['EMAIL', 'UID']];
		}

		if ((string)($object['type'] ?? '') === 'organization') {
			$name = (string)($object['name'] ?? '');
			if ($name !== '') {
				$searchTerms[] = ['term' => $name, 'props' => ['ORG', 'X-KVK', 'UID']];
			}
		}

		return $searchTerms;
	}//end contactSearchTerms()

	/**
	 * The UID of the first hit across the searches, or null when nothing matches.
	 *
	 * @param mixed $contactsManager The Contacts manager.
	 * @param array<int, array{term: string, props: array<int, string>}> $searchTerms The searches.
	 *
	 * @return string|null The matched UID.
	 */
	private function firstMatchingUid(mixed $contactsManager, array $searchTerms): string|null {
		foreach ($searchTerms as $search) {
			$uid = $this->firstHitUid(results: $this->searchContacts(contactsManager: $contactsManager, search: $search));
			if ($uid !== null) {
				return $uid;
			}
		}

		return null;
	}//end firstMatchingUid()

	/**
	 * Run one contact search, returning no results (logged) when it fails.
	 *
	 * @param mixed $contactsManager The Contacts manager.
	 * @param array{term: string, props: array<int, string>} $search The search.
	 *
	 * @return mixed The search results.
	 */
	private function searchContacts(mixed $contactsManager, array $search): mixed {
		try {
			// Positional args — IManager::search($pattern, $searchProperties, $options).
			return $contactsManager->search($search['term'], $search['props'], []);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: contact search failed',
				['term' => $search['term'], 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end searchContacts()

	/**
	 * The first non-empty UID among the search hits.
	 *
	 * @param mixed $results The search results.
	 *
	 * @return string|null The UID, or null when no hit has one.
	 */
	private function firstHitUid(mixed $results): string|null {
		foreach (($results ?? []) as $hit) {
			$uid = (string)($hit['UID'] ?? '');
			if ($uid !== '') {
				return $uid;
			}
		}

		return null;
	}//end firstHitUid()

	/**
	 * Create a Nextcloud Contact from the object's existing identity fields by
	 * delegating to the EXISTING ContactVcardService::syncToContacts, which
	 * writes the vCard and stores the new contactsUid back on the object.
	 *
	 * @param string $objectType The object type ('client' or 'contact').
	 * @param string $objectId The OR object id/uuid.
	 *
	 * @return string|null The new contactsUid, or null on failure.
	 */
	private function createContactViaSync(string $objectType, string $objectId): ?string {
		try {
			$uid = $this->contactVcardService->syncToContacts(objectType: $objectType, objectId: $objectId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: contact creation via ContactVcardService failed',
				['objectType' => $objectType, 'objectId' => $objectId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if ($uid === null || $uid === '') {
			return null;
		}

		return $uid;
	}//end createContactViaSync()

	/**
	 * Persist a matched contactsUid back on the object, keeping every existing
	 * identity field in place as the mirror (non-destructive).
	 *
	 * @param IdentityCollection  $collection The collection the object belongs to.
	 * @param array<string,mixed> $object     The pipelinq object carrying its resolved contactsUid.
	 *
	 * @return void
	 */
	private function persistContactsUid(IdentityCollection $collection, array $object): void {
		$objectId = (string)($object['id'] ?? $object['uuid'] ?? '');
		$payload  = $object;
		unset($payload['@self']);

		try {
			$this->saveAsSystem(collection: $collection, saved: ['object' => $payload, 'uuid' => $objectId]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to persist contactsUid on object',
				['objectId' => $objectId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}
	}//end persistContactsUid()

	/**
	 * Save an object of the collection as the system user.
	 *
	 * @param IdentityCollection                                $collection The collection the object belongs to.
	 * @param array{object: array<string, mixed>, uuid: string} $saved      The object to save and its UUID.
	 *
	 * @return void
	 */
	private function saveAsSystem(IdentityCollection $collection, array $saved): void {
		$target = new ObjectFindTarget(register: $collection->register, schema: $collection->schema);
		$this->execAsSystem(
			objectService: $collection->objectService,
			operation: static fn () => $collection->objectService
				->setRegister($collection->register)
				->setSchema($collection->schema)
				->saveObject(object: $saved['object'], options: new ObjectSaveOptions(target: $target, uuid: $saved['uuid']))
		);
	}//end saveAsSystem()

	/**
	 * Re-key every contactmoment whose `client` UUID points at a client that now
	 * has a contactsUid. Sets the contactmoment's contactsUid; leaves its `client`
	 * reference untouched (soft back-reference). Idempotent: skips a moment whose
	 * contactsUid is already set.
	 *
	 * Contactmomenten are read from the unified `ticket` schema with a
	 * `ticketType=contactmoment` filter; the saved payload carries the row's own
	 * `ticketType` through unchanged.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $register The register id/slug.
	 * @param string $schema The ticket schema id/slug.
	 * @param array<string,string> $clientUidByRef Map of client ref => contactsUid.
	 *
	 * @return int The number of contactmomenten re-keyed.
	 */
	private function rekeyContactmomenten(
		object $objectService,
		string $register,
		string $schema,
		array $clientUidByRef,
	): int {
		$type = TicketServiceInterface::TYPE_CONTACTMOMENT;
		$moments = $this->readAll(objectService: $objectService, register: $register, schema: $schema, ticketType: $type);

		$rekeyed = 0;
		foreach ($moments as $moment) {
			$payload = $this->rekeyedPayload(moment: $moment, clientUidByRef: $clientUidByRef);
			$rekeyed += $this->saveRekeyed(objectService: $objectService, register: $register, schema: $schema, payload: $payload);
		}

		return $rekeyed;
	}//end rekeyContactmomenten()

	/**
	 * The contactmoment re-keyed to its client's contactsUid, or null when it needs no re-key.
	 *
	 * @param array<string, mixed> $moment The contactmoment.
	 * @param array<string, string> $clientUidByRef Client ref to contactsUid.
	 *
	 * @return array<string, mixed>|null The payload to save, or null.
	 */
	private function rekeyedPayload(array $moment, array $clientUidByRef): array|null {
		if ((string)($moment['contactsUid'] ?? '') !== '') {
			// Already re-keyed on a prior run — no-op.
			return null;
		}

		$clientRef = (string)($moment['client'] ?? '');
		if ($clientRef === '' || isset($clientUidByRef[$clientRef]) === false) {
			return null;
		}

		$payload = $moment;
		$payload['contactsUid'] = $clientUidByRef[$clientRef];
		unset($payload['@self']);
		return $payload;
	}//end rekeyedPayload()

	/**
	 * Save a re-keyed contactmoment as system; 1 when saved, 0 when skipped or failed (logged).
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $register The register id/slug.
	 * @param string $schema The ticket schema id/slug.
	 * @param array<string, mixed>|null $payload The re-keyed payload, or null to skip.
	 *
	 * @return int The number of contactmoments saved.
	 */
	private function saveRekeyed(object $objectService, string $register, string $schema, array|null $payload): int {
		if ($payload === null) {
			return 0;
		}

		$momentId = (string)($payload['id'] ?? $payload['uuid'] ?? '');
		try {
			$this->execAsSystem(
				objectService: $objectService,
				operation: static fn () => $objectService
					->setRegister($register)
					->setSchema($schema)
					->saveObject(object: $payload, options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $register, schema: $schema),
						uuid: $momentId
					))
			);
			return 1;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to re-key contactmoment',
				['momentId' => $momentId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
			return 0;
		}//end try
	}//end saveRekeyed()

	/**
	 * Write one MDM sourceRecord (sourceSystem pipelinq-identity-unify) for a
	 * resolved object so the golden-record layer can collapse duplicate
	 * identities. Provenance write failure is non-fatal.
	 *
	 * @param IdentityPass        $pass                The collection and the kind of identity.
	 * @param array<string,mixed> $object              The raw object (provenance rawAttributes).
	 * @param string              $currentMasterEntity The resolved contactsUid.
	 *
	 * @return void
	 */
	private function writeSourceRecord(IdentityPass $pass, array $object, string $currentMasterEntity): void {
		$nativeId = $this->objectIdOf(object: $object);
		$sourceRecordSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sourceRecord_schema', '');
		if ($sourceRecordSchema === '') {
			// MDM source-record schema not configured; provenance is best-effort.
			return;
		}

		$entityType = $pass->kind->entityType;
		$record = $this->sourceRecordObject(entityType: $entityType, nativeId: $nativeId, currentMasterEntity: $currentMasterEntity, object: $object);
		$collection = $pass->collection;
		$this->saveSourceRecord(objectService: $collection->objectService, register: $collection->register, schema: $sourceRecordSchema, record: $record);
	}//end writeSourceRecord()

	/**
	 * The MDM sourceRecord for a resolved object.
	 *
	 * @param string $entityType MDM entityType ('account'|'contact').
	 * @param string $nativeId The pipelinq object id/uuid.
	 * @param string $currentMasterEntity The resolved contactsUid.
	 * @param array<string,mixed> $object The raw object (provenance rawAttributes).
	 *
	 * @return array<string, mixed> The sourceRecord object.
	 */
	private function sourceRecordObject(string $entityType, string $nativeId, string $currentMasterEntity, array $object): array {
		$raw = $object;
		unset($raw['@self']);
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return [
			'sourceRecordId' => self::SOURCE_SYSTEM . ':' . $nativeId,
			'sourceSystem' => self::SOURCE_SYSTEM,
			'nativeId' => $nativeId,
			'entityType' => $entityType,
			'currentMasterEntity' => $currentMasterEntity,
			'rawAttributes' => $raw,
			'mappedAttributes' => ['contactsUid' => $currentMasterEntity],
			'firstSeen' => $now,
			'lastSeen' => $now,
			'lastChange' => $now,
			'linkageMethod' => 'system-auto-merge',
			'linkageConfidence' => 1.0,
			'confidence' => 1.0,
		];
	}//end sourceRecordObject()

	/**
	 * Save a sourceRecord as system; a failure is logged, never thrown.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $register The register id/slug.
	 * @param string $schema The sourceRecord schema id/slug.
	 * @param array<string, mixed> $record The sourceRecord object.
	 *
	 * @return void
	 */
	private function saveSourceRecord(object $objectService, string $register, string $schema, array $record): void {
		try {
			$this->execAsSystem(
				objectService: $objectService,
				operation: static fn () => $objectService
					->setRegister($register)
					->setSchema($schema)
					->saveObject(object: $record, options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)))
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: sourceRecord provenance write failed',
				['nativeId' => $record['nativeId'], 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}//end try
	}//end saveSourceRecord()

	/**
	 * Read every object of a schema in the register (setRegister->setSchema->findAll).
	 *
	 * A ticket-backed surface narrows the shared `ticket` schema with the
	 * `ticketType` discriminator so only its own subtype is read.
	 *
	 * @param object $objectService The OR object service.
	 * @param string $register The register id/slug.
	 * @param string $schema The schema id/slug.
	 * @param string|null $ticketType The ticket subtype, or null for a plain schema.
	 *
	 * @return array<int,array<string,mixed>> The objects as plain arrays.
	 */
	private function readAll(
		object $objectService,
		string $register,
		string $schema,
		?string $ticketType = null,
	): array {
		$config = [];
		if ($ticketType !== null) {
			$config = ['filters' => ['ticketType' => $ticketType]];
		}

		try {
			$rows = $objectService
				->setRegister($register)
				->setSchema($schema)
				->findAll($config);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to read objects',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return array_map(fn ($row): array => $this->toArray(object: $row), array_values(($rows ?? [])));
	}//end readAll()

	/**
	 * Every reference under which a client may be linked by contactmoment.client
	 * (id, uuid, slug), so the re-key lookup hits regardless of which form was
	 * stored.
	 *
	 * @param array<string,mixed> $object The client object.
	 *
	 * @return array<int,string> The non-empty reference values.
	 */
	private function refsOf(array $object): array {
		$refs = [
			(string)($object['id'] ?? ''),
			(string)($object['uuid'] ?? ''),
			(string)($object['@self']['id'] ?? ''),
			(string)($object['@self']['uuid'] ?? ''),
			(string)($object['@self']['slug'] ?? ''),
		];

		return array_values(array_unique(array_filter($refs, static fn ($r) => $r !== '')));
	}//end refsOf()

	/**
	 * Resolve the OpenRegister ObjectService, or null when unavailable.
	 *
	 * @return object|null The object service, or null.
	 */
	private function resolveObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'Identity unify: OpenRegister ObjectService not resolvable', errorKey: 'exception');
	}//end resolveObjectService()
}//end class
