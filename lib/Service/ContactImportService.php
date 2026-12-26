<?php

/**
 * Pipelinq ContactImportService.
 *
 * Service for importing Nextcloud contacts into Pipelinq as client or contact objects.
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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\ResultToArray;
use OCP\IAppConfig;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Service for importing Nextcloud contacts into Pipelinq objects.
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-write-back-sync-mvp
 */
class ContactImportService {
	use ResultToArray;
	use InjectedObjectService;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param ContactDataBuilder $dataBuilder The data builder.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContactDataBuilder $dataBuilder,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Import a Nextcloud contact as a Pipelinq client.
	 *
	 * @param array $ncContact The Nextcloud contact data.
	 * @param string $uid The contact UID.
	 *
	 * @return array The created client object data.
	 *
	 * @throws RuntimeException When `client_schema` is not configured.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function importAsClient(array $ncContact, string $uid): array {
		$data = $this->dataBuilder->buildClientImportData(
			ncContact: $ncContact,
			uid: $uid
		);
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($schemaId === '') {
			throw new RuntimeException('Pipelinq: app-config "client_schema" is not configured.');
		}

		return $this->saveAndSerialize(data: $data, schemaId: $schemaId);
	}//end importAsClient()

	/**
	 * Import a Nextcloud contact as a Pipelinq contact person.
	 *
	 * @param array $ncContact The Nextcloud contact data.
	 * @param string $uid The contact UID.
	 * @param ?string $clientId The optional client ID.
	 *
	 * @return array The created contact object data.
	 *
	 * @throws RuntimeException When `contact_schema` is not configured.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	public function importAsContact(array $ncContact, string $uid, ?string $clientId): array {
		$data = $this->dataBuilder->buildContactImportData(
			ncContact: $ncContact,
			uid: $uid,
			clientId: $clientId
		);
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		if ($schemaId === '') {
			throw new RuntimeException('Pipelinq: app-config "contact_schema" is not configured.');
		}

		return $this->saveAndSerialize(data: $data, schemaId: $schemaId);
	}//end importAsContact()

	/**
	 * Save object data and return the serialized result.
	 *
	 * Fails closed on an unconfigured register or schema. This write had no
	 * such guard: an empty id is not the same as "no id" to OpenRegister, whose
	 * ObjectService skips setRegister()/setSchema() for an empty value, so the
	 * imported contact would land in whatever register/schema context an
	 * earlier call in the same request left on the shared service instance.
	 * Throwing matches the surrounding import path, which already raises
	 * RuntimeException for unmet preconditions.
	 *
	 * @param array $data The object data to save.
	 * @param string $schemaId The schema ID.
	 *
	 * @return array The serialized result.
	 *
	 * @throws RuntimeException When the register or schema is not configured.
	 */
	private function saveAndSerialize(array $data, string $schemaId): array {
		$objectService = $this->getObjectService();
		$registerId = $this->registerResolver->resolve();
		if ($registerId === '' || $schemaId === '') {
			throw new RuntimeException('Pipelinq: register or schema is not configured for the contact import.');
		}

		// 🔴 AN IMPORT IS NOT ALWAYS A CREATE.
		//
		// This passed `null` as the uuid unconditionally, so every import
		// CREATED. Re-importing one addressbook contact — which is the normal
		// thing to do after editing it in Contacts, and what a re-run of a bulk
		// import does to every row — produced a duplicate client each time,
		// with no error and nothing in the UI to say so.
		//
		// `contactsUid` is the addressbook contact's own UID and is the
		// identity that survives both sides, so it is what an existing object
		// is found by. Found => UPDATE that object; not found => create.
		$existingUuid = $this->findExistingByContactsUid(
			objectService: $objectService,
			filters: [
				'register' => $registerId,
				'schema' => $schemaId,
				'contactsUid' => (string)($data['contactsUid'] ?? ''),
			]
		);

		$created = $objectService->saveObject(
			$data,
			new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $registerId, schema: $schemaId),
				uuid: $existingUuid
			)
		);

		return $this->serializeResult(result: $created);
	}//end saveAndSerialize()

	/**
	 * The uuid of an object already imported from this addressbook contact.
	 *
	 * Returns null when there is none, when the uid is empty, or when the
	 * lookup itself fails — all three mean "no known object", and the caller
	 * then creates. A failed lookup deliberately does NOT abort the import: the
	 * cost of that is the duplicate this method exists to avoid, which is
	 * better than losing the import outright.
	 *
	 * @param object                                                      $objectService The OpenRegister object service.
	 * @param array{register: string, schema: string, contactsUid: string} $filters       The register id, schema id and addressbook contact UID.
	 *
	 * @return string|null The existing uuid, or null to create.
	 */
	private function findExistingByContactsUid(object $objectService, array $filters): ?string {
		if ($filters['contactsUid'] === '') {
			return null;
		}

		$rows = $this->findRowsByContactsUid(objectService: $objectService, filters: $filters);
		if ($rows === null) {
			return null;
		}

		return $this->firstRowUuid(rows: $rows);
	}//end findExistingByContactsUid()

	/**
	 * Find at most one object carrying the contactsUid; null when the lookup fails.
	 *
	 * @param object                                                      $objectService The OpenRegister ObjectService.
	 * @param array{register: string, schema: string, contactsUid: string} $filters       The register id, schema id and Contacts UID.
	 *
	 * @return array<int, mixed>|null The rows.
	 */
	private function findRowsByContactsUid(object $objectService, array $filters): array|null {
		try {
			// Register/schema go INSIDE `filters`: prepareFindAllConfig() reads
			// them from there and nowhere else, and a top-level pair silently
			// resolves no context and answers [].
			$rows = $objectService->findAll(['filters' => $filters, 'limit' => 1]);
		} catch (Throwable $e) {
			// No logger on this class, and adding one for a swallowed lookup is
			// not worth the constructor change: the caller creates, which is the
			// pre-existing behaviour, so a failed lookup can only cost the
			// duplicate this method exists to avoid.
			unset($e);
			return null;
		}

		return (array)$rows;
	}//end findRowsByContactsUid()

	/**
	 * The uuid of the first row that has one.
	 *
	 * @param array<int, mixed> $rows The rows (arrays or serialisable entities).
	 *
	 * @return string|null The uuid, or null when no row has one.
	 */
	private function firstRowUuid(array $rows): string|null {
		foreach ($rows as $row) {
			$array = $this->serialisedRow(row: $row);
			if (is_array($array) === false) {
				continue;
			}

			$uuid = (string)($array['@self']['id'] ?? $array['id'] ?? '');
			if ($uuid !== '') {
				return $uuid;
			}
		}

		return null;
	}//end firstRowUuid()

	/**
	 * A row as returned, or its jsonSerialize() output for a serialisable entity.
	 *
	 * @param mixed $row The row.
	 *
	 * @return mixed The serialised row.
	 */
	private function serialisedRow(mixed $row): mixed {
		$array = $row;
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$array = $row->jsonSerialize();
		}

		return $array;
	}//end serialisedRow()
}//end class
