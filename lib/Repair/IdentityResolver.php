<?php

/**
 * Pipelinq IdentityResolver.
 *
 * Resolves the clients or contacts of one collection to Nextcloud contacts.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves every client or contact of one collection to a Nextcloud contact
 * (contactsUid) and tallies the outcome. Idempotent: a non-empty contactsUid
 * is never overwritten. Non-destructive: identity fields are kept as the mirror.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityResolver {
	/**
	 * The matcher that finds or makes the Nextcloud contact.
	 *
	 * @var IdentityContactMatcher
	 */
	private readonly IdentityContactMatcher $matcher;

	/**
	 * The provenance writer.
	 *
	 * @var IdentitySourceRecordWriter
	 */
	private readonly IdentitySourceRecordWriter $sources;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface           $container           The DI container (Contacts IManager).
	 * @param ContactVcardServiceInterface $contactVcardService The existing vCard sync service (reused, no new engine).
	 * @param IAppConfig                   $appConfig           The app configuration (the sourceRecord schema).
	 * @param IdentityObjectStore          $store               The object store.
	 * @param LoggerInterface              $logger              The logger.
	 */
	public function __construct(
		ContainerInterface $container,
		ContactVcardServiceInterface $contactVcardService,
		IAppConfig $appConfig,
		private readonly IdentityObjectStore $store,
		private readonly LoggerInterface $logger,
	) {
		$this->matcher = new IdentityContactMatcher(container: $container, contactVcardService: $contactVcardService, logger: $logger);
		$this->sources = new IdentitySourceRecordWriter(appConfig: $appConfig, store: $store, logger: $logger);
	}//end __construct()

	/**
	 * Resolve every client of a collection.
	 *
	 * @param IdentityCollection $clients The client collection.
	 * @param IdentityTally      $tally   The tally of this migrate() call.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) IdentityKind's named constructors are the only way to build one.
	 */
	public function resolveClients(IdentityCollection $clients, IdentityTally $tally): void {
		$this->resolveCollection(pass: new IdentityPass(collection: $clients, kind: IdentityKind::client()), tally: $tally);
	}//end resolveClients()

	/**
	 * Resolve every contact of a collection.
	 *
	 * @param IdentityCollection $contacts The contact collection.
	 * @param IdentityTally      $tally    The tally of this migrate() call.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) IdentityKind's named constructors are the only way to build one.
	 */
	public function resolveContacts(IdentityCollection $contacts, IdentityTally $tally): void {
		$this->resolveCollection(pass: new IdentityPass(collection: $contacts, kind: IdentityKind::contact()), tally: $tally);
	}//end resolveContacts()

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
		if ($pass->collection->schema === '') {
			return;
		}

		foreach ($this->store->readAll(collection: $pass->collection) as $object) {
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
	 * Every reference under which a client may be linked by contactmoment.client
	 * (id, uuid, slug) is returned, so the re-key lookup hits regardless of which
	 * form was stored.
	 *
	 * @param IdentityPass        $pass   The collection and its kind.
	 * @param array<string,mixed> $object The object.
	 *
	 * @return array<int,string> The non-empty reference values.
	 */
	private function clientRefsOf(IdentityPass $pass, array $object): array {
		if ($pass->kind->isClient() === false) {
			return [];
		}

		$refs = [
			(string)($object['id'] ?? ''),
			(string)($object['uuid'] ?? ''),
			(string)($object['@self']['id'] ?? ''),
			(string)($object['@self']['uuid'] ?? ''),
			(string)($object['@self']['slug'] ?? ''),
		];

		return array_values(array_unique(array_filter($refs, static fn ($r) => $r !== '')));
	}//end clientRefsOf()

	/**
	 * Resolve (or create) the NC contact for one client/contact and persist its contactsUid.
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

		if (self::objectIdOf(object: $object) === '') {
			return ['status' => 'unresolved', 'contactsUid' => null];
		}

		$contactsUid = $this->resolveContactsUid(pass: $pass, object: $object);
		if ($contactsUid === null || $contactsUid === '') {
			return ['status' => 'unresolved', 'contactsUid' => null];
		}

		$this->sources->write(pass: $pass, link: new IdentityLink(object: $object, contactsUid: $contactsUid));

		return ['status' => 'linked', 'contactsUid' => $contactsUid];
	}//end resolveObject()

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
		$contactsUid = $this->matcher->matchExisting(object: $object);
		if ($contactsUid !== null) {
			$linked = $object;
			$linked['contactsUid'] = $contactsUid;
			$this->persistContactsUid(collection: $pass->collection, object: $linked);
			return $contactsUid;
		}

		// 2) No match — create one from the existing identity fields via the
		// EXISTING ContactVcardService::syncToContacts (reuse, no new engine).
		// It writes the vCard AND stores contactsUid back on the object.
		return $this->matcher->createViaSync(objectType: $pass->kind->objectType, objectId: self::objectIdOf(object: $object));
	}//end resolveContactsUid()

	/**
	 * Persist a matched contactsUid back on the object, keeping every existing
	 * identity field in place as the mirror (non-destructive). A failed save is logged.
	 *
	 * @param IdentityCollection  $collection The collection the object belongs to.
	 * @param array<string,mixed> $object     The pipelinq object carrying its resolved contactsUid.
	 *
	 * @return void
	 */
	private function persistContactsUid(IdentityCollection $collection, array $object): void {
		$objectId = self::objectIdOf(object: $object);
		$payload  = $object;
		unset($payload['@self']);

		try {
			$this->store->save(collection: $collection, record: new IdentityRecord(object: $payload, uuid: $objectId));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to persist contactsUid on object',
				['objectId' => $objectId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}
	}//end persistContactsUid()

	/**
	 * The id of a pipelinq object: its id, else its uuid, else empty.
	 *
	 * @param array<string,mixed> $object The object.
	 *
	 * @return string The id.
	 */
	private static function objectIdOf(array $object): string {
		return (string)($object['id'] ?? $object['uuid'] ?? '');
	}//end objectIdOf()
}//end class
