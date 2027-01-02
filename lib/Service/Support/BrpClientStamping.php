<?php

/**
 * Pipelinq BrpClientStamping.
 *
 * Stamps a looked-up person's verified identity on the linked client and contact. The host class provides the OpenRegister object service and logger.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use Throwable;

/**
 * Stamps a looked-up person's verified identity on the linked client and contact. The host class provides the OpenRegister object service and logger.
 *
 * The host class provides a `$registerResolver` property that finds the configured register.
 *
 * @property-read \OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface $registerResolver
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BrpClientStamping {

	/**
	 * Record on a client that its identity was verified in the BRP: when, via
	 * what, and what the employee checked with the customer.
	 *
	 * @param LookupLinks       $links      The client UUID and what the employee checked ('' keeps the earlier one).
	 * @param DateTimeImmutable $verifiedAt When the lookup ran.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/brp-lookup/spec.md#requirement-a-brp-lookup-can-verify-a-clients-identity
	 */
	private function stampClientIdentity(LookupLinks $links, DateTimeImmutable $verifiedAt): void {
		$clientId = $links->clientId;
		$identityCheck = $links->identityCheck;
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			return;
		}

		try {
			$existing = $this->getObjectService()->find(id: $clientId, options: new ObjectFindOptions(register: $register, schema: $schema));
			$client = $this->clientAsArray(existing: $existing);

			if ($client === []) {
				return;
			}

			$client = $this->withIdentityStamp(client: $client, verifiedAt: $verifiedAt, identityCheck: $identityCheck);

			$this->getObjectService()->saveObject(
				object: $client,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $clientId)
			);
		} catch (Throwable $e) {
			$this->logger->error('client identity stamp failed', ['clientId' => $clientId, 'error' => $e->getMessage()]);
		}//end try
	}//end stampClientIdentity()

	/**
	 * A found client as an array ([] when it has no array shape).
	 *
	 * @param mixed $existing The object service's return value.
	 *
	 * @return array<string,mixed>
	 */
	private function clientAsArray(mixed $existing): array {
		$client = [];
		if (is_array($existing) === true) {
			$client = $existing;
		} else if (is_object($existing) === true && method_exists($existing, 'jsonSerialize') === true) {
			$client = (array)$existing->jsonSerialize();
		}

		return $client;
	}//end clientAsArray()

	/**
	 * Set the BRP identity-verification fields on a client.
	 *
	 * @param array<string,mixed> $client        The client.
	 * @param DateTimeImmutable   $verifiedAt    When the lookup ran.
	 * @param string              $identityCheck What the employee checked ('' keeps the earlier one).
	 *
	 * @return array<string,mixed>
	 */
	private function withIdentityStamp(array $client, DateTimeImmutable $verifiedAt, string $identityCheck): array {
		$client['identityVerifiedAt'] = $verifiedAt->format(DATE_ATOM);
		$client['identityVerifiedVia'] = 'BRP';
		if ($identityCheck !== '') {
			$client['identityCheck'] = $identityCheck;
		}

		return $client;
	}//end withIdentityStamp()

	/**
	 * Stamp the Pipelinq contact with verifiedBSN/brpPersoonId/geheimhouding.
	 *
	 * @param string      $contactId Contact UUID.
	 * @param PersonFetch $fetch     The fetch whose person is stamped on the contact.
	 *
	 * @return void
	 */
	private function stampContactWithVerifiedBsn(string $contactId, PersonFetch $fetch): void {
		$brpPersonId = (string)($fetch->person['@self']['id'] ?? $fetch->person['id'] ?? '');
		$secrecy = $fetch->isSecret();
		if ($contactId === '' || $brpPersonId === '') {
			return;
		}

		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		if ($register === '' || $schema === '') {
			return;
		}

		$this->stampContact(
			target: ['id' => $contactId, 'register' => $register, 'schema' => $schema],
			stamp: ['verifiedBSN' => true, 'brpPersonId' => $brpPersonId, 'secrecy' => $secrecy]
		);
	}//end stampContactWithVerifiedBsn()

	/**
	 * Mark a stored contact BSN-verified and link its BRP person.
	 *
	 * @param array<string,string> $target Keys: id (the contact UUID), register, schema.
	 * @param array<string,mixed>  $stamp  Keys: verifiedBSN, brpPersonId and secrecy (the geheimhouding flag).
	 *
	 * @return void
	 */
	private function stampContact(array $target, array $stamp): void {
		try {
			$existing = $this->getObjectService()->find(
				id: $target['id'],
				options: new ObjectFindOptions(register: $target['register'], schema: $target['schema'])
			);
			$existingArr = $this->savedOrFallback(saved: $existing, fallback: []);

			if (empty($existingArr) === true) {
				return;
			}

			$this->getObjectService()->saveObject(
				object: array_replace($existingArr, $stamp),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
					uuid: $target['id']
				)
			);
		} catch (Throwable $e) {
			$this->logger->error('contact stamp with verifiedBSN failed', ['contactId' => $target['id'], 'error' => $e->getMessage()]);
		}//end try
	}//end stampContact()

	/**
	 * Find the most recent BrpPersoon linked to a contact (or null).
	 *
	 * @param string $contactId Contact UUID.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findLatestPersonForContact(string $contactId): ?array {
		$filters = $this->linkedPersonFilters(contactId: $contactId);
		if ($filters === null) {
			return null;
		}

		try {
			return $this->latestFetched(results: $this->getObjectService()->findAll(config: ['filters' => $filters]));
		} catch (Throwable $e) {
			$this->logger->error('findLatestPersoonForContact failed', ['error' => $e->getMessage()]);
			return null;
		}//end try
	}//end findLatestPersoonForContact()

	/**
	 * The filters for the BrpPersoon objects linked to a contact; null when
	 * the register or schema is unconfigured.
	 *
	 * @param string $contactId Contact UUID.
	 *
	 * @return array<string, string>|null
	 */
	private function linkedPersonFilters(string $contactId): ?array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [
			'gekoppeldContact' => $contactId,
			'register' => $register,
			'schema' => $schema,
		];
	}//end linkedPersonFilters()

	/**
	 * The person with the latest `fetchedOn`; the first one wins a tie.
	 *
	 * @param mixed $results The stored BrpPersoon objects.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latestFetched(mixed $results): ?array {
		$latest = null;
		foreach (($results ?? []) as $object) {
			$arr = $this->personRow(object: $object);
			if ($latest === null || (string)($arr['fetchedOn'] ?? '') > (string)($latest['fetchedOn'] ?? '')) {
				$latest = $arr;
			}
		}

		return $latest;
	}//end latestFetched()

	/**
	 * A stored person as an array: as is, serialised, or empty.
	 *
	 * @param mixed $object A stored BrpPersoon.
	 *
	 * @return array<string, mixed>
	 */
	private function personRow(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end personRow()
}//end trait
