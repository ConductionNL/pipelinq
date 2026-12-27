<?php

/**
 * Pipelinq ClientRiskChangeListener.
 *
 * Recomputes a client's churn risk the moment one of its contracts changes
 * status or one of its survey answers is classified a detractor.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 *
 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ClientRiskServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Design D2: a client does not wait a day to turn red.
 *
 * Listens after the save rather than in the services that write contracts and
 * survey answers, because both are also written through OpenRegister's API
 * and only the save sees every writer. A recompute that fails is logged; the
 * daily job catches it up.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
 */
class ClientRiskChangeListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                 $appConfig App config: the contract and survey answer schemas.
	 * @param ClientRiskServiceInterface $risk      Scores and stores a client's risk.
	 * @param LoggerInterface            $logger    PSR logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ClientRiskServiceInterface $risk,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an object-created or object-updated event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/clients-history-summary-and-risk/tasks.md#task-1.3
	 */
	public function handle(Event $event): void {
		$change = self::changeOf(event: $event);
		if ($change === null) {
			return;
		}

		[$entity, $before] = $change;
		$clientId = $this->clientOf(entity: $entity, before: $before);
		if ($clientId === '') {
			return;
		}

		try {
			$this->risk->recompute(clientId: $clientId);
		} catch (Throwable $e) {
			$this->logger->warning('ClientRiskChangeListener: the client risk was not recomputed', ['clientId' => $clientId, 'exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The saved object and its data before the save, for a created or updated object event.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: ObjectEntity, 1: array<string, mixed>}|null Null for any other event, or when it carries no object.
	 */
	private static function changeOf(Event $event): ?array {
		$change = null;
		if ($event instanceof ObjectUpdatedEvent) {
			$change = [$event->getNewObject(), ($event->getOldObject()?->getObject() ?? [])];
		}

		if ($event instanceof ObjectCreatedEvent) {
			$change = [$event->getObject(), []];
		}

		if ($change === null || $change[0] === null) {
			return null;
		}

		return $change;
	}//end changeOf()

	/**
	 * The client to recompute: a contract's whose status changed, or a survey
	 * answer's that became a detractor; '' for anything else.
	 *
	 * @param ObjectEntity        $entity The saved object.
	 * @param array<string,mixed> $before The object before the save.
	 *
	 * @return string
	 */
	private function clientOf(ObjectEntity $entity, array $before): string {
		$after  = $entity->getObject();
		$schema = (string) $entity->getSchema();
		$contractSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contract_schema', '');
		$surveySchema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'surveyResponse_schema', '');

		$statusChanged = ($before['status'] ?? null) !== ($after['status'] ?? null);
		$becameDetractor = ($after['classification'] ?? null) === 'detractor' && ($before['classification'] ?? null) !== 'detractor';

		if (self::changedOn(schema: $schema, configured: $contractSchema, changed: $statusChanged) === true
			|| self::changedOn(schema: $schema, configured: $surveySchema, changed: $becameDetractor) === true
		) {
			return (string) ($after['clientRef'] ?? '');
		}

		return '';
	}//end clientOf()

	/**
	 * Whether the object is of the configured schema and the change that matters for it happened.
	 *
	 * @param string $schema     The object's schema id.
	 * @param string $configured The configured schema id; empty when not set up.
	 * @param bool   $changed    Whether the relevant change happened.
	 *
	 * @return bool True when the schema is set up, matches and changed.
	 */
	private static function changedOn(string $schema, string $configured, bool $changed): bool {
		return $configured !== '' && $schema === $configured && $changed === true;
	}//end changedOn()
}//end class
