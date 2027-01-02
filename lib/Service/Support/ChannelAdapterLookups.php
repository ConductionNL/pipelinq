<?php

/**
 * Pipelinq ChannelAdapterLookups.
 *
 * Lookups shared by the SMS and WhatsApp channel adapters.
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
use OCA\Pipelinq\Service\ContactmomentService;
use OCA\Pipelinq\Util\ConfiguredSchemaSlug;
use OCA\Pipelinq\Util\ConfiguredTenantId;
use Throwable;

/**
 * Contact-moment service, phone, tenant and schema-slug reads and the message
 * save of a channel adapter. The host class provides IAppConfig `$appConfig`,
 * ContainerInterface `$container` and LoggerInterface `$logger` properties,
 * getObjectService(), getRegisterSlug(), toArray(), extractId() and
 * openConversation() steps and DEFAULT_MESSAGE_SCHEMA_SLUG constant.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ChannelAdapterLookups {
	use ConfiguredTenantId;
	use ConfiguredSchemaSlug;

	/**
	 * Default conversation schema slug.
	 */
	private const DEFAULT_CONVERSATION_SCHEMA_SLUG = 'channelConversation';

	/**
	 * The contact moment service, resolved lazily; null when it is absent.
	 *
	 * @return ContactmomentService|null The service or null.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function contactmoments(): ?ContactmomentService {
		try {
			$service = $this->container->get('OCA\\Pipelinq\\Service\\ContactmomentService');
		} catch (Throwable $e) {
			return null;
		}

		if (($service instanceof ContactmomentService) === false) {
			return null;
		}

		return $service;
	}//end contactmoments()

	/**
	 * Extract a phone number from a contact row.
	 *
	 * @param array<string, mixed> $contact Contact row.
	 *
	 * @return string Phone number or empty.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function extractPhone(array $contact): string {
		foreach (['phoneNumber', 'mobile', 'telephone', 'phone'] as $key) {
			$value = ($contact[$key] ?? null);
			if (is_string($value) === true && $value !== '') {
				return $value;
			}
		}

		return '';
	}//end extractPhone()

	/**
	 * Persist a message payload via OpenRegister.
	 *
	 * @param array<string, mixed> $payload Payload.
	 *
	 * @return array<string, mixed>|null Saved row.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function persistMessage(array $payload): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$saved = $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(
						register: $this->getRegisterSlug(),
						schema: $this->resolveSchemaSlug(key: 'message_schema', default: self::DEFAULT_MESSAGE_SCHEMA_SLUG)
					))
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				substr(strrchr(self::class, '\\'), 1).'.persistMessage: save failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(value: $saved);
	}//end persistMessage()

	/**
	 * Look up the open conversation for (contact, provider, channel)
	 * or open a new one.
	 *
	 * @param array{contactId: string, providerId: string, channel: string} $identity The contact, provider and channel.
	 * @param array<string, bool>                                         $scope    OpenRegister access scope for the lookup
	 *                                                                              (LOOKUP_SCOPE from the webhook); the open
	 *                                                                              runs as the caller.
	 *
	 * @return string Conversation UUID.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function findOrOpenConversation(array $identity, array $scope = []): string {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return '';
		}

		$schema = $this->resolveSchemaSlug(key: 'conversation_schema', default: self::DEFAULT_CONVERSATION_SCHEMA_SLUG);
		$conversation = $identity + ['status' => 'open'];
		$filters = $conversation + ['register' => $this->getRegisterSlug(), 'schema' => $schema];
		$existingId = $this->findOpenConversation(objectService: $objectService, lookup: ['filters' => $filters, 'scope' => $scope]);
		if ($existingId !== null) {
			return $existingId;
		}

		return $this->openConversation(objectService: $objectService, conversation: $conversation, schema: $schema);
	}//end findOrOpenConversation()

	/**
	 * The id of the first open conversation matching the identity, or null when there is none.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param array{filters: array<string, string>, scope: array<string, bool>} $lookup The conversation
	 *                                                                                  filters and the OpenRegister access scope.
	 *
	 * @return string|null The conversation id, or null when none is open.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function findOpenConversation(object $objectService, array $lookup): string|null {
		$rows = $this->openConversationRows(objectService: $objectService, lookup: $lookup);
		if (is_array($rows) === true && $rows !== []) {
			return $this->extractId(payload: $this->toArray(value: $rows[0]));
		}

		return null;
	}//end findOpenConversation()

	/**
	 * The open conversations matching the lookup; none when the read fails (logged).
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param array{filters: array<string, string>, scope: array<string, bool>} $lookup The conversation
	 *                                                                                  filters and the OpenRegister access scope.
	 *
	 * @return mixed The matching rows as ObjectService returns them; [] when the read fails.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function openConversationRows(object $objectService, array $lookup): mixed {
		try {
			$rows = $objectService->findAll(
				config: ['filters' => $lookup['filters']],
				_rbac: ($lookup['scope']['_rbac'] ?? true),
				_multitenancy: ($lookup['scope']['_multitenancy'] ?? true),
			);
		} catch (Throwable $e) {
			$this->warnAdapterStep(step: 'findOrOpenConversation: findAll failed', error: $e);
			return [];
		}

		return $rows;
	}//end openConversationRows()

	/**
	 * Log a failed step as a warning, prefixed with the adapter's short class name.
	 *
	 * @param string    $step  The method and what failed, e.g. "persistMessage: save failed".
	 * @param Throwable $error The failure.
	 *
	 * @return void
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function warnAdapterStep(string $step, Throwable $error): void {
		$this->logger->warning(substr(strrchr(self::class, '\\'), 1).'.'.$step, ['exception' => $error->getMessage()]);
	}//end warnAdapterStep()
}//end trait
