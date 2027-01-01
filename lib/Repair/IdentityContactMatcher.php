<?php

/**
 * Pipelinq IdentityContactMatcher.
 *
 * Finds or makes the Nextcloud contact of a client or contact.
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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds the Nextcloud contact of a client or contact, or makes one.
 *
 * Matching uses the Contacts IManager search (positional args) the same way
 * the existing contact-sync/import flow does. The OR `contacts-actions`
 * integration provider fronts the same IManager surface; this resolution stays
 * inside that boundary and never issues a hard-coded cross-app HTTP call
 * (ADR-022). Making a contact reuses ContactVcardService::syncToContacts.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityContactMatcher {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface           $container           The DI container (Contacts IManager).
	 * @param ContactVcardServiceInterface $contactVcardService The existing vCard sync service (reused, no new engine).
	 * @param LoggerInterface              $logger              The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ContactVcardServiceInterface $contactVcardService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Match an existing Nextcloud Contact for an object by email first, then by
	 * KvK/ORG for organisations.
	 *
	 * @param array<string,mixed> $object The pipelinq object.
	 *
	 * @return string|null The matched contactsUid, or null when none matches.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function matchExisting(array $object): ?string {
		$contactsManager = $this->enabledContactsManager();
		if ($contactsManager === null) {
			return null;
		}

		return $this->firstMatchingUid(contactsManager: $contactsManager, searchTerms: $this->contactSearchTerms(object: $object));
	}//end matchExisting()

	/**
	 * Create a Nextcloud Contact from the object's existing identity fields by
	 * delegating to the EXISTING ContactVcardService::syncToContacts, which
	 * writes the vCard and stores the new contactsUid back on the object.
	 *
	 * @param string $objectType The object type ('client' or 'contact').
	 * @param string $objectId   The OR object id/uuid.
	 *
	 * @return string|null The new contactsUid, or null on failure.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function createViaSync(string $objectType, string $objectId): ?string {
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
	}//end createViaSync()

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
	 * @param mixed                                                      $contactsManager The Contacts manager.
	 * @param array<int, array{term: string, props: array<int, string>}> $searchTerms     The searches.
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
	 * @param mixed                                          $contactsManager The Contacts manager.
	 * @param array{term: string, props: array<int, string>} $search          The search.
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
		$uids = array_filter(
			array: array_map(callback: static fn ($hit): string => (string)($hit['UID'] ?? ''), array: (array)($results ?? [])),
			callback: static fn (string $uid): bool => $uid !== ''
		);

		return array_values(array: $uids)[0] ?? null;
	}//end firstHitUid()
}//end class
