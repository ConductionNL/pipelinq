<?php

/**
 * Pipelinq IngestVendorContacts.
 *
 * Finds or creates the contact behind an ingested vendor.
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

/**
 * Finds or creates the contact behind an ingested vendor.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait IngestVendorContacts {

	/**
	 * Resolve or create a Nextcloud Contact for a shillinq vendor.
	 *
	 * Matching priority: KvK number → VAT number → email address.
	 * Creates a new contact via ContactVcardService when no match found.
	 *
	 * @param array<string,mixed> $vendor The vendor data.
	 *
	 * @return string|null The NC contact UID, or null on failure.
	 */
	private function resolveOrCreateContact(array $vendor): ?string {
		try {
			$contactsManager = $this->container->get('OCP\Contacts\IManager');
			if (method_exists($contactsManager, 'isEnabled') === true && $contactsManager->isEnabled() === false) {
				$this->logger->warning('PVM ingest: Contacts IManager not available');
				return null;
			}

			return ($this->findContactUid(contactsManager: $contactsManager, vendor: $vendor) ?? $this->createVendorContact(vendor: $vendor));
		} catch (\Throwable $e) {
			$this->logger->error('PVM ingest: contact resolution failed', ['exception' => $e->getMessage()]);
			return null;
		}//end try
	}//end resolveOrCreateContact()

	/**
	 * The UID of the first contact matching the vendor's KvK number, VAT
	 * number or e-mail address, tried in that order.
	 *
	 * @param object              $contactsManager The NC contacts manager.
	 * @param array<string,mixed> $vendor          The vendor data.
	 *
	 * @return string|null
	 */
	private function findContactUid(object $contactsManager, array $vendor): ?string {
		foreach ($this->contactSearchTerms(vendor: $vendor) as $term) {
			$uid = $this->firstResultUid(results: $contactsManager->search((string)$term, ['X-KVK', 'X-VAT', 'EMAIL', 'UID'], []));
			if ($uid !== null) {
				return $uid;
			}
		}

		return null;
	}//end findContactUid()

	/**
	 * The vendor's non-empty KvK number, VAT number and e-mail address, in
	 * matching priority.
	 *
	 * @param array<string,mixed> $vendor The vendor data.
	 *
	 * @return array<int,mixed>
	 */
	private function contactSearchTerms(array $vendor): array {
		return array_filter(
			[
				$vendor['kvkNumber'] ?? '',
				$vendor['vatNumber'] ?? '',
				$vendor['email'] ?? '',
			]
		);
	}//end contactSearchTerms()

	/**
	 * The UID of the first contact a search answered, when it has one.
	 *
	 * @param mixed $results The search results.
	 *
	 * @return string|null
	 */
	private function firstResultUid(mixed $results): ?string {
		if (empty($results) === true) {
			return null;
		}

		$first = reset($results);
		if (isset($first['UID']) === true && $first['UID'] !== '') {
			return (string)$first['UID'];
		}

		return null;
	}//end firstResultUid()

	/**
	 * Create a minimal contact for a vendor, or fall back on a generated UID.
	 *
	 * @param array<string,mixed> $vendor The vendor data.
	 *
	 * @return string
	 */
	private function createVendorContact(array $vendor): string {
		// No match found: create a minimal contact via ContactVcardService conventions.
		// We build a temporary supplier object and delegate to the writer.
		$tempSupplierId = sprintf('pvm-ingest-%s', uniqid('', true));
		$contactsUid = $this->contactVcardService->syncToContacts('contact', $tempSupplierId);
		// If the service could not create a contact, fall back to a generated UID.
		if ($contactsUid === null || $contactsUid === '') {
			return $this->generatedContactUid(vendor: $vendor);
		}

		return $contactsUid;
	}//end createVendorContact()

	/**
	 * A UID derived from the vendor's name and KvK number, used when no
	 * contact could be written.
	 *
	 * @param array<string,mixed> $vendor The vendor data.
	 *
	 * @return string
	 */
	private function generatedContactUid(array $vendor): string {
		$contactsUid = sprintf('pvm-%s', md5(($vendor['name'] ?? '') . ($vendor['kvkNumber'] ?? '')));
		$this->logger->info(
			'PVM ingest: using generated contactsUid (no Contacts write)',
			[
				'uid' => $contactsUid,
				'vendor' => $vendor['name'] ?? '',
			]
		);

		return $contactsUid;
	}//end generatedContactUid()
}//end trait
