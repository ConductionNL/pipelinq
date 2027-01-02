<?php

/**
 * Pipelinq PortalCustomerUpsert.
 *
 * Find-or-create of the customer behind a portal booking. The host class provides the OpenRegister object service and register id.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * Find-or-create of the customer behind a portal booking. The host class provides the OpenRegister object service and register id.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait PortalCustomerUpsert {

	/**
	 * Upsert a customer contact by email.
	 *
	 * Looks up an existing contact by email; mints one when missing. Returns
	 * the contact UUID, which the BookingService stores on the Booking.
	 *
	 * @param array{name: string, email: string, phone: string} $customer Display name, email (the lookup key) and optional phone.
	 *
	 * @return string The contact UUID (empty when the schema is unconfigured).
	 *
	 * @throws RuntimeException If OpenRegister is unavailable.
	 */
	private function upsertCustomer(array $customer): string {
		$email = $customer['email'];
		$register = $this->registerId();
		$schema = $this->schemaId(key: 'contact_schema');
		if ($register === '' || $schema === '') {
			// Without a customer mirror the booking still records the email
			// verbatim via the customerId field as a fallback. The BookingService
			// does not require a real OR entity, only a non-empty id token.
			return $this->emailToken(email: $email);
		}

		$where = ['register' => $register, 'schema' => $schema];
		$id = $this->findCustomerId(where: $where, email: $email);
		if ($id !== '') {
			return $id;
		}

		$object = $this->customerObject(customer: $customer);
		return $this->createCustomer(object: $object, where: $where);
	}//end upsertCustomer()

	/**
	 * The id token that stands in for a customer contact: the email itself.
	 *
	 * @param string $email The customer's email.
	 *
	 * @return string
	 */
	private function emailToken(string $email): string {
		return ('email:' . substr($email, 0, 240));
	}//end emailToken()

	/**
	 * The id of the contact with this email, or '' when none is found or the lookup fails.
	 *
	 * @param array{register: string, schema: string} $where The register id and contact schema id.
	 * @param string                                  $email Lookup key.
	 *
	 * @return string
	 */
	private function findCustomerId(array $where, string $email): string {
		try {
			$rows = $this->getObjectService()->findAll(
				config: [
					'filters' => $where + ['email' => $email],
					'limit' => 1,
				]
			);
			return $this->firstCustomerId(rows: $rows);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq portal: customer lookup failed');
		}//end try

		return '';
	}//end findCustomerId()

	/**
	 * The id of the first found contact, or '' when there is none.
	 *
	 * @param mixed $rows The findAll answer.
	 *
	 * @return string
	 */
	private function firstCustomerId(mixed $rows): string {
		$results = ($rows['results'] ?? $rows);
		if (is_array($results) === false || $results === []) {
			return '';
		}

		$existing = $this->toArray(object: $results[0]);
		if ($existing === null) {
			return '';
		}

		return $this->idOf(object: $existing);
	}//end firstCustomerId()

	/**
	 * The contact object minted for a new portal customer.
	 *
	 * @param array{name: string, email: string, phone: string} $customer Display name, email and optional phone.
	 *
	 * @return array<string, string>
	 */
	private function customerObject(array $customer): array {
		return [
			'name' => substr($customer['name'], 0, 255),
			'email' => $customer['email'],
			'phone' => substr($customer['phone'], 0, 64),
			'source' => 'portal',
		];
	}//end customerObject()

	/**
	 * Save a new contact and return its id, or the email token when that fails.
	 *
	 * @param array<string, string>                   $object The contact object.
	 * @param array{register: string, schema: string} $where  The register id and contact schema id.
	 *
	 * @return string
	 *
	 * @throws RuntimeException If OpenRegister is unavailable.
	 */
	private function createCustomer(array $object, array $where): string {
		try {
			$saved = $this->getObjectService()->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $where['register'], schema: $where['schema']))
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq portal: customer save failed');
			return $this->emailToken(email: $object['email']);
		}

		$id = $this->savedCustomerId(saved: $saved);
		if ($id === '') {
			return $this->emailToken(email: $object['email']);
		}

		return $id;
	}//end createCustomer()

	/**
	 * The id of a saved contact, or '' when the save answered nothing usable.
	 *
	 * @param mixed $saved The saveObject answer.
	 *
	 * @return string
	 */
	private function savedCustomerId(mixed $saved): string {
		$data = $this->toArray(object: $saved);
		if ($data === null) {
			return '';
		}

		return $this->idOf(object: $data);
	}//end savedCustomerId()
}//end trait
