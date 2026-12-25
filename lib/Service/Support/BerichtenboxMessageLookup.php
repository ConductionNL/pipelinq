<?php

/**
 * Pipelinq BerichtenboxMessageLookup.
 *
 * Finds dispatchable, unread and templated Berichtenbox messages.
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
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Berichtenbox\CaseStatusMessage;
use OCA\Pipelinq\Service\Berichtenbox\MessageOptions;

/**
 * Finds dispatchable, unread and templated Berichtenbox messages.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BerichtenboxMessageLookup {

	/**
	 * Find queued messages eligible for dispatch.
	 *
	 * @param int $limit Maximum rows.
	 *
	 * @return array<int, array>
	 */
	private function findDispatchableMessages(int $limit): array {
		[$register, $schema] = $this->messageConfig();
		$rows = $this->findMessageRows(
			config: ['filters' => ['register' => $register, 'schema' => $schema, 'deliveryStatus' => 'queued'], 'limit' => $limit],
			failure: 'BerichtenboxService findDispatchable failed.'
		);

		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$result = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			if ($data !== null && $this->isDueForRetry(data: $data, now: $now) === true) {
				$result[] = $data;
			}
		}

		return $result;
	}//end findDispatchableMessages()

	/**
	 * Find message rows; a failed lookup is logged and yields no rows.
	 *
	 * @param array  $config  The findAll config.
	 * @param string $failure The warning logged when the lookup fails.
	 *
	 * @return iterable<mixed>
	 */
	private function findMessageRows(array $config, string $failure): iterable {
		try {
			return $this->getObjectService()->findAll(config: $config);
		} catch (\Throwable $e) {
			$this->logger->warning($failure, ['exception' => $e->getMessage()]);
			return [];
		}
	}//end findMessageRows()

	/**
	 * Whether a queued message's nextRetryAt has passed (unset or unparseable counts as due).
	 *
	 * @param array             $data The message.
	 * @param DateTimeImmutable $now  The current time.
	 *
	 * @return bool
	 */
	private function isDueForRetry(array $data, DateTimeImmutable $now): bool {
		$nextRetryAt = ($data['nextRetryAt'] ?? '');
		if (is_string($nextRetryAt) === false || $nextRetryAt === '') {
			return true;
		}

		try {
			return (new DateTimeImmutable($nextRetryAt) > $now) === false;
		} catch (\Throwable) {
			// Treat unparseable as eligible.
			return true;
		}
	}//end isDueForRetry()

	/**
	 * Find unread sent messages for the 5-day fallback pass.
	 *
	 * @return array<int, array>
	 */
	private function findUnreadSentMessages(): array {
		[$register, $schema] = $this->messageConfig();
		$rows = $this->findMessageRows(
			config: ['filters' => ['register' => $register, 'schema' => $schema, 'deliveryStatus' => 'sent']],
			failure: 'BerichtenboxService findUnreadSent failed.'
		);

		$unread = [];
		foreach ($rows as $row) {
			$data = $this->toArray(object: $row);
			if ($data !== null && $this->isUnread(data: $data) === true) {
				$unread[] = $data;
			}
		}

		return $unread;
	}//end findUnreadSentMessages()

	/**
	 * Whether a sent message has no readAt.
	 *
	 * @param array $data The message.
	 *
	 * @return bool
	 */
	private function isUnread(array $data): bool {
		return ($data['readAt'] ?? '') === '';
	}//end isUnread()

	/**
	 * Find a message by logiusMessageId.
	 *
	 * @param string $logiusMessageId Logius id.
	 *
	 * @return array|null
	 */
	private function findMessageByLogiusId(string $logiusMessageId): ?array {
		[$register, $schema] = $this->messageConfig();
		try {
			$rows = $this->getObjectService()->findAll(
				config: [
					'filters' => [
						'register' => $register,
						'schema' => $schema,
						'logiusMessageId' => $logiusMessageId,
					],
					'limit' => 1,
				]
			);
		} catch (\Throwable $e) {
			return null;
		}

		foreach ($rows as $row) {
			return $this->toArray(object: $row);
		}

		return null;
	}//end findMessageByLogiusId()

	/**
	 * Find a message by uuid.
	 *
	 * @param string $uuid Message uuid.
	 *
	 * @return array|null
	 */
	private function findMessageByUuid(string $uuid): ?array {
		[$register, $schema] = $this->messageConfig();
		try {
			$row = $this->getObjectService()->find(id: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			return null;
		}

		return $this->toArray(object: $row);
	}//end findMessageByUuid()

	/**
	 * Look up the registry template for a message's case type, status and
	 * language; none when the template store is not configured, has no
	 * match, or the lookup fails.
	 *
	 * @param CaseStatusMessage $message The message, for its status.
	 * @param MessageOptions    $options Its options, for the case type and language.
	 *
	 * @return array|null The template, or null.
	 */
	private function findTemplate(CaseStatusMessage $message, MessageOptions $options): ?array {
		$scope = $this->templateScope();
		if ($scope === null) {
			return null;
		}

		return $this->firstTemplate(
			filters: $scope + [
				'caseType' => $options->caseType(),
				'status' => $message->status,
				'language' => $options->language(),
			]
		);
	}//end findTemplate()

	/**
	 * The register and template schema the templates are kept in, or null
	 * when either is not configured.
	 *
	 * @return array{register: string, schema: string}|null The scope.
	 */
	private function templateScope(): ?array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'berichtenboxTemplate_schema',
			''
		);
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end templateScope()

	/**
	 * The first template matching the filters, or null when none matches
	 * or the lookup fails.
	 *
	 * @param array<string, string> $filters The template filters.
	 *
	 * @return array|null The template, or null.
	 */
	private function firstTemplate(array $filters): ?array {
		try {
			$rows = $this->getObjectService()->findAll(config: ['filters' => $filters, 'limit' => 1]);
		} catch (\Throwable $e) {
			return null;
		}

		foreach ($rows as $row) {
			return $this->toArray(object: $row);
		}

		return null;
	}//end firstTemplate()

	/**
	 * Return a minimal default template when no match is configured.
	 *
	 * The template body uses mustache placeholders ({{zaakId}}, {{status}},
	 * {{gemeente}}) that are filled at render time by TemplateRenderer::render().
	 * No zaakId/status parameters needed here — they come from the render context.
	 *
	 * @return array
	 */
	private function fallbackTemplate(): array {
		return [
			'id' => 'fallback',
			'subject' => 'Status update voor zaak {{zaakId}}',
			'body' => '<p>Geachte burger,</p>'
				. '<p>De status van uw zaak {{zaakId}} is nu: <strong>{{status}}</strong>.</p>'
				. '<p>Met vriendelijke groet,<br/>{{gemeente}}</p>',
			'requiresDeepLink' => false,
		];
	}//end fallbackTemplate()
}//end trait
