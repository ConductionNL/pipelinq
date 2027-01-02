<?php

/**
 * Pipelinq ContactVcardWriterService.
 *
 * Service for writing vCard data to Nextcloud addressbooks.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contacts-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Service\Support\WritableAddressBook;
use OCP\Contacts\IManager as IContactsManager;
use OCP\IAddressBook;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Service for writing vCard data to Nextcloud addressbooks.
 *
 * @spec openspec/specs/contacts-sync/spec.md
 */
class ContactVcardWriterService {
	use InjectedObjectService;
	use WritableAddressBook;

	/**
	 * Constructor.
	 *
	 * @param IContactsManager $contactsManager The contacts manager.
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverService $registerResolver The register resolver.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private IContactsManager $contactsManager,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private RegisterResolverService $registerResolver,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Write vCard properties to the user's default addressbook.
	 *
	 * @param array $properties The vCard properties.
	 * @param array $objData The Pipelinq object data.
	 * @param string $objectType The object type (client or contact).
	 *
	 * @return ?string The contacts UID or null.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function writeToAddressBook(array $properties, array $objData, string $objectType): ?string {
		$existingUid = $objData['contactsUid'] ?? null;
		$mintKey = (string)($objData['id'] ?? $objData['@self']['id'] ?? '');
		if ($mintKey === '') {
			$mintKey = null;
		}

		$write = new VcardWrite(properties: $properties, existingUid: $existingUid, mintKey: $mintKey);
		$target = $this->writableTarget(write: $write, noBooksMessage: 'Pipelinq: No addressbooks available for sync');
		if ($target === null) {
			return null;
		}

		$created = $this->createOrUpdateCard(target: $target, failureMessage: 'Pipelinq: Failed to sync contact to addressbook');
		if ($created === null) {
			return null;
		}

		$contactsUid = $this->extractContactsUid(result: $created['result'], existingUid: $target[1]['UID'] ?? null);

		if ($contactsUid !== null && $contactsUid !== $existingUid) {
			$this->storeContactsUidOnObject(updateData: array_replace($objData, ['contactsUid' => $contactsUid]), objectType: $objectType);
		}

		return $contactsUid;
	}//end writeToAddressBook()

	/**
	 * Resolve the addressbook to write to; null (logged at debug) when the user has none.
	 *
	 * @param VcardWrite $write          The properties and the linked card UID.
	 * @param string     $noBooksMessage The debug message when there are no addressbooks.
	 *
	 * @return array{0: mixed, 1: array<string, mixed>}|null The addressbook and properties.
	 */
	private function writableTarget(VcardWrite $write, string $noBooksMessage): array|null {
		$addressBooks = $this->contactsManager->getUserAddressBooks();
		if (empty($addressBooks) === true) {
			$this->logger->debug($noBooksMessage);
			return null;
		}

		return $this->resolveTarget(addressBooks: $addressBooks, write: $write);
	}//end writableTarget()

	/**
	 * Create or update the card; null (logged) when the addressbook throws.
	 *
	 * @param array{0: mixed, 1: array<string, mixed>} $target The addressbook and properties.
	 * @param string $failureMessage The error message to log on failure.
	 *
	 * @return array{result: mixed}|null The createOrUpdate result.
	 */
	private function createOrUpdateCard(array $target, string $failureMessage): array|null {
		[$addressBook, $properties] = $target;

		try {
			$result = $addressBook->createOrUpdate($properties);
		} catch (\Exception $e) {
			$this->logger->error(
				$failureMessage,
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return ['result' => $result];
	}//end createOrUpdateCard()

	/**
	 * Write a vCard to the user's default addressbook WITHOUT touching any
	 * Pipelinq object. Used by the contact-FIRST create orchestration, where the
	 * Nextcloud contact must exist (so its UID can satisfy the required
	 * `contactsUid`) BEFORE the client/contact object is saved — there is no
	 * object yet to store the UID back on.
	 *
	 * @param array $properties The vCard properties (FN/EMAIL/TEL/...).
	 * @param ?string $existingUid An existing UID to update in place, or null to create.
	 *
	 * @return ?string The created/updated contact UID, or null when no addressbook
	 *                 is available or the write failed.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function writeVcard(array $properties, ?string $existingUid = null): ?string {
		$noBooksMessage = 'Pipelinq: No addressbooks available for contact provisioning';
		$target = $this->writableTarget(write: new VcardWrite(properties: $properties, existingUid: $existingUid), noBooksMessage: $noBooksMessage);
		if ($target === null) {
			return null;
		}

		$created = $this->createOrUpdateCard(target: $target, failureMessage: 'Pipelinq: Failed to provision contact in addressbook');
		if ($created === null) {
			return null;
		}

		return $this->extractContactsUid(
			result: $created['result'],
			existingUid: $existingUid
		);
	}//end writeVcard()

	/**
	 * Pick the addressbook and the properties for a create or an update.
	 *
	 * 🔴 A UID ALONE DOES NOT UPDATE A CARD. Nextcloud's
	 * AddressBookImpl::createOrUpdate() updates only when the properties carry
	 * the card's `URI`; without it the call creates a new card, and
	 * CardDavBackend::createCard() refuses a second card with the same UID
	 * ("VCard object with uid already exists in this addressbook collection").
	 * Every edit of a client that already had a contact failed that way, so the
	 * contact kept its old name, email and phone.
	 *
	 * So for a known UID this looks the card up in each addressbook and updates
	 * it where it lives, by its URI. Only when no addressbook holds the UID
	 * (the card was deleted) is a new card made under that UID, in the first
	 * writable addressbook that is not the system addressbook.
	 *
	 * @param array      $addressBooks The user's addressbooks (IAddressBook[]).
	 * @param VcardWrite $write        The vCard properties and the linked contact UID, if any.
	 *
	 * @return ?array{0: IAddressBook, 1: array} The addressbook and the properties
	 *                                     to write, or null when the card is
	 *                                     read-only or no addressbook can take it.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#requirement-write-back-updates-the-existing-card
	 */
	private function resolveTarget(array $addressBooks, VcardWrite $write): ?array {
		if ($write->isLinked() === true) {
			return $this->linkedOrWritableTarget(addressBooks: $addressBooks, write: $write);
		}

		return $this->firstWritableTarget(addressBooks: $addressBooks, properties: $write->properties);
	}//end resolveTarget()

	/**
	 * The addressbook holding the linked card (null when it is read-only), else the first writable one.
	 *
	 * @param array<int, mixed> $addressBooks The user's addressbooks.
	 * @param VcardWrite        $write        The vCard properties and the linked card UID.
	 *
	 * @return array{0: mixed, 1: array<string, mixed>}|null The addressbook and properties, carrying the UID.
	 */
	private function linkedOrWritableTarget(array $addressBooks, VcardWrite $write): array|null {
		$existingUid = (string)$write->existingUid;
		$properties = $write->properties;
		$properties['UID'] = $existingUid;
		foreach ($addressBooks as $book) {
			$uri = $this->findCardUri(addressBook: $book, uid: $existingUid);
			if ($uri === null) {
				continue;
			}

			if ($this->isWritable(addressBook: $book) === false) {
				$this->logger->warning('Pipelinq: linked contact lives in a read-only addressbook, write-back skipped', ['uid' => $existingUid]);
				return null;
			}

			$properties['URI'] = $uri;
			return [$book, $properties];
		}

		if ($write->mintKey !== null) {
			return $this->mintedTarget(addressBooks: $addressBooks, write: $write);
		}

		return $this->firstWritableTarget(addressBooks: $addressBooks, properties: $properties);
	}//end linkedOrWritableTarget()

	/**
	 * The target for a linked card that is gone: a fresh UID, never the deleted one.
	 *
	 * The fresh UID is derived from the object id and the stale UID, so a save whose
	 * store-back failed finds the card it made (by URI) instead of making a second one.
	 *
	 * @param array<int, mixed> $addressBooks The user's addressbooks.
	 * @param VcardWrite        $write        The vCard properties, the stale UID and the object id.
	 *
	 * @return array{0: mixed, 1: array<string, mixed>}|null The addressbook and properties, carrying the fresh UID.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	private function mintedTarget(array $addressBooks, VcardWrite $write): array|null {
		$fresh = $this->freshUid(objectId: (string)$write->mintKey, staleUid: (string)$write->existingUid);
		$properties = $write->properties;
		$properties['UID'] = $fresh;
		foreach ($addressBooks as $book) {
			$uri = $this->findCardUri(addressBook: $book, uid: $fresh);
			if ($uri !== null && $this->isWritable(addressBook: $book) === true) {
				$properties['URI'] = $uri;
				return [$book, $properties];
			}
		}

		return $this->firstWritableTarget(addressBooks: $addressBooks, properties: $properties);
	}//end mintedTarget()

	/**
	 * A UID (name-based, version 5 layout) for the replacement of a deleted card.
	 *
	 * @param string $objectId The Pipelinq object id.
	 * @param string $staleUid The UID of the card that is gone.
	 *
	 * @return string The new UID, different from the stale one.
	 */
	private function freshUid(string $objectId, string $staleUid): string {
		$hex = substr(sha1('pipelinq-contact:'.$objectId.':'.$staleUid), 0, 32);
		$variant = dechex((hexdec($hex[16]) & 0x3) | 0x8);
		return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-5'.substr($hex, 13, 3).'-'.$variant.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
	}//end freshUid()

	/**
	 * The first writable addressbook; null (logged) when there is none.
	 *
	 * @param array<int, mixed> $addressBooks The user's addressbooks.
	 * @param array<string, mixed> $properties The vCard properties.
	 *
	 * @return array{0: mixed, 1: array<string, mixed>}|null The addressbook and properties.
	 */
	private function firstWritableTarget(array $addressBooks, array $properties): array|null {
		foreach ($addressBooks as $book) {
			if ($this->isWritable(addressBook: $book) === true) {
				return [$book, $properties];
			}
		}

		$this->logger->warning('Pipelinq: no writable addressbook for contact sync');
		return null;
	}//end firstWritableTarget()

	/**
	 * The URI of the card with this UID in an addressbook, or null.
	 *
	 * @param IAddressBook $addressBook The addressbook.
	 * @param string $uid         The vCard UID.
	 *
	 * @return ?string The card URI, or null when the addressbook does not hold it.
	 */
	private function findCardUri(IAddressBook $addressBook, string $uid): ?string {
		try {
			$hits = $addressBook->search($uid, ['UID'], ['limit' => 5, 'wildcard' => false]);
		} catch (\Exception $e) {
			$this->logger->warning(
				'Pipelinq: contact lookup by UID failed',
				['uid' => $uid, 'exception' => $e->getMessage()]
			);
			return null;
		}

		foreach ($hits as $hit) {
			$uri = $this->uriOfHit(hit: $hit, uid: $uid);
			if ($uri !== null) {
				return $uri;
			}
		}

		return null;
	}//end findCardUri()

	/**
	 * The card URI of a search hit, when the hit really carries the given UID.
	 *
	 * The UID search property matches the stored UID; compare it anyway, since
	 * a backend may still answer a partial match.
	 *
	 * @param array<string, mixed> $hit The search hit.
	 * @param string               $uid The wanted UID.
	 *
	 * @return string|null The URI, or null.
	 */
	private function uriOfHit(array $hit, string $uid): ?string {
		$hitUid = ($hit['UID'] ?? null);
		if (is_array($hitUid) === true) {
			$hitUid = reset($hitUid);
		}

		if ((string)$hitUid === $uid && isset($hit['URI']) === true && $hit['URI'] !== '') {
			return (string)$hit['URI'];
		}

		return null;
	}//end uriOfHit()

	/**
	 * The display name of the addressbook a new card goes to: the first
	 * writable addressbook that is not the system one.
	 *
	 * @return string The name, or '' when the user has none.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function newCardAddressBookName(): string {
		foreach ($this->contactsManager->getUserAddressBooks() as $book) {
			if ($this->isWritable(addressBook: $book) === true) {
				return $book->getDisplayName();
			}
		}

		return '';
	}//end newCardAddressBookName()

	/**
	 * Extract the contacts UID from an addressbook create/update result.
	 *
	 * @param mixed $result The result from createOrUpdate.
	 * @param ?string $existingUid The existing UID if any.
	 *
	 * @return ?string The extracted contacts UID or null.
	 */
	private function extractContactsUid(mixed $result, ?string $existingUid): ?string {
		if (is_array($result) === true && isset($result['UID']) === true) {
			return $result['UID'];
		}

		if (is_string($result) === true) {
			return $result;
		}

		if ($existingUid !== null && $existingUid !== '') {
			return $existingUid;
		}

		return null;
	}//end extractContactsUid()

	/**
	 * Store the contactsUid back on the Pipelinq object.
	 *
	 * @param array  $updateData The object data, carrying the contacts UID to store.
	 * @param string $objectType The object type (client or contact).
	 *
	 * @return void
	 */
	private function storeContactsUidOnObject(array $updateData, string $objectType): void {
		try {
			$objectService = $this->getObjectService();
			$registerId = $this->registerResolver->resolve('contact');
			$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, "{$objectType}_schema", '');

			// Fail closed on an unconfigured register or schema. This write had
			// no such guard: an empty id is not the same as "no id" to
			// OpenRegister, whose ObjectService skips setRegister()/setSchema()
			// for an empty value, so the object would be written into whatever
			// register/schema context an earlier call in the same request left
			// on the shared service instance. `$objectType` also reaches the
			// config key by interpolation, so an unexpected type resolves to a
			// key that does not exist and yields the same empty id.
			if ($registerId === '' || $schemaId === '') {
				$this->logger->warning(
					'Pipelinq: refusing to store contactsUid — register or schema is not configured',
					['objectType' => $objectType]
				);
				return;
			}

			$objectService->saveObject(
				$updateData,
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schemaId))
			);
		} catch (\Exception $e) {
			$this->logger->warning(
				'Pipelinq: Failed to store contactsUid back on object',
				['exception' => $e->getMessage(), 'id' => ($updateData['id'] ?? $updateData['@self']['id'] ?? null)]
			);
		}//end try
	}//end storeContactsUidOnObject()
}//end class
