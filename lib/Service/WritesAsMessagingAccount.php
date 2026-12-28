<?php

/**
 * Pipelinq WritesAsMessagingAccount.
 *
 * Shared by the SMS and WhatsApp adapters: the part of a provider webhook
 * that writes runs as the messaging service account, with OpenRegister's
 * checks on, and answers serviceUnavailable (503) without writing anything
 * when there is no usable account. The sender's contact lookup lives here
 * too: a read without RBAC, never a write.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-005-consent-gating-and-recording
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs a webhook's writes as the messaging service account.
 *
 * The host class carries `$container` (ContainerInterface), `$logger`, the
 * LOOKUP_SCOPE constant, and the
 * getObjectService(), getRegisterSlug(), resolveSchemaSlug(), extractId() and
 * toArray() helpers.
 *
 * @property ContainerInterface $container
 * @property LoggerInterface    $logger
 *
 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-005-consent-gating-and-recording
 */
trait WritesAsMessagingAccount {
	/**
	 * Default contact schema slug (in the pipelinq register; the
	 * client-management register may also expose it under a
	 * different namespace).
	 */
	private const DEFAULT_CONTACT_SCHEMA_SLUG = 'contact';

	/**
	 * Run the webhook's writes as the messaging service account.
	 *
	 * @param callable(): array<string, mixed> $writes The writes; they answer the outcome envelope.
	 *
	 * @return array<string, mixed> The envelope, or `serviceUnavailable` when nothing ran.
	 */
	private function asMessagingAccount(callable $writes): array {
		try {
			$account = $this->container->get(MessagingServiceAccount::class);
		} catch (Throwable $e) {
			$account = null;
		}

		if (($account instanceof MessagingServiceAccount) === false) {
			$this->logger->error('Pipelinq messaging: no messaging service account resolves; the webhook writes nothing');
			return ['status' => 'serviceUnavailable'];
		}

		try {
			return $account->runAs(operation: $writes);
		} catch (ServiceAccountUnavailableException $e) {
			return ['status' => 'serviceUnavailable'];
		}
	}//end asMessagingAccount()

	/**
	 * The contact behind a phone number, '' when none: a read without RBAC (LOOKUP_SCOPE).
	 *
	 * @param string $phone Sender phone number (E.164).
	 *
	 * @return string Contact UUID, or '' when no contact has this number.
	 */
	private function findContactByPhone(string $phone): string {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return '';
		}

		$exactConfig = ['filters' => $this->contactPhoneFilters(phone: $phone)];
		$exact = $this->firstIdIn(rows: $this->contactRows(objectService: $objectService, config: $exactConfig));
		if ($exact !== '') {
			return $exact;
		}

		return $this->contactWithPhoneTail(objectService: $objectService, phone: $phone);
	}//end findContactByPhone()

	/**
	 * A contact whose stored number ends in the same nine digits as the sender.
	 *
	 * The sender arrives in E.164 (+31786123341) while a contact may hold the
	 * number as it was typed (078 612 33 41), which the exact filter misses: a
	 * STOP from a known resident then stayed an unknown sender (found live,
	 * opt-out-before-send 8.1). The last nine digits are what every format of
	 * a Dutch number shares, as in CtiContactMatcher; the scan reads at most
	 * 500 contacts.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $phone         The sender in E.164.
	 *
	 * @return string The contact id, or '' when none matches.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-005-consent-gating-and-recording
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PhoneNeedles::tail is a pure stateless helper.
	 */
	private function contactWithPhoneTail(object $objectService, string $phone): string {
		$tail = PhoneNeedles::tail(number: $phone);
		if ($tail === null) {
			return '';
		}

		$filters = $this->contactPhoneFilters(phone: $phone);
		unset($filters['phone']);
		$rows = $this->contactRows(objectService: $objectService, config: ['filters' => $filters, 'limit' => 500]);
		foreach ($rows as $row) {
			$contact = $this->toArray(value: $row);
			if (PhoneNeedles::tail(number: (string)($contact['phone'] ?? '')) === $tail) {
				return $this->extractId(payload: $contact);
			}
		}

		return '';
	}//end contactWithPhoneTail()

	/**
	 * Contact rows for a lookup, read with the webhook's lookup scope.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string, mixed> $config        The findAll configuration.
	 *
	 * @return array<int, mixed>
	 */
	private function contactRows(object $objectService, array $config): array {
		try {
			$rows = $objectService->findAll(
				config: $config,
				_rbac: self::LOOKUP_SCOPE['_rbac'],
				_multitenancy: self::LOOKUP_SCOPE['_multitenancy'],
			);
		} catch (Throwable $e) {
			return [];
		}

		if (is_array($rows) === false) {
			return [];
		}

		return array_values($rows);
	}//end contactRows()

	/**
	 * The filters that find a contact by number. The contact schema stores
	 * the number under `phone`.
	 *
	 * @param string $phone The number.
	 *
	 * @return array<string, string>
	 */
	private function contactPhoneFilters(string $phone): array {
		return [
			'phone' => $phone,
			'register' => $this->getRegisterSlug(),
			'schema' => $this->resolveSchemaSlug(key: 'contact_schema', default: self::DEFAULT_CONTACT_SCHEMA_SLUG),
		];
	}//end contactPhoneFilters()

	/**
	 * The id of the first row read; '' when nothing was read.
	 *
	 * @param mixed $rows The rows read.
	 *
	 * @return string
	 */
	private function firstIdIn($rows): string {
		if (is_array($rows) === false || $rows === []) {
			return '';
		}

		return $this->extractId(payload: $this->toArray(value: $rows[0]));
	}//end firstIdIn()
}//end trait
