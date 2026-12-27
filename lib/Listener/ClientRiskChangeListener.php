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
		if ($this->contractStatusChanged(entity: $entity, before: $before) === true
			|| $this->becameDetractor(entity: $entity, before: $before) === true
		) {
			return (string) ($entity->getObject()['clientRef'] ?? '');
		}

		return '';
	}//end clientOf()

	/**
	 * Whether the object is a contract whose status changed in this save.
	 *
	 * @param ObjectEntity        $entity The saved object.
	 * @param array<string,mixed> $before The object before the save.
	 *
	 * @return bool True when the contract schema is set up, matches and the status changed.
	 */
	private function contractStatusChanged(ObjectEntity $entity, array $before): bool {
		$after = $entity->getObject();

		return $this->isSchema(entity: $entity, key: 'contract_schema') === true
			&& ($before['status'] ?? null) !== ($after['status'] ?? null);
	}//end contractStatusChanged()

	/**
	 * Whether the object is a survey answer that this save classified a detractor.
	 *
	 * @param ObjectEntity        $entity The saved object.
	 * @param array<string,mixed> $before The object before the save.
	 *
	 * @return bool True when the survey answer schema is set up, matches and the answer became a detractor.
	 */
	private function becameDetractor(ObjectEntity $entity, array $before): bool {
		$after = $entity->getObject();

		return $this->isSchema(entity: $entity, key: 'surveyResponse_schema') === true
			&& ($after['classification'] ?? null) === 'detractor'
			&& ($before['classification'] ?? null) !== 'detractor';
	}//end becameDetractor()

	/**
	 * Whether the object is of the schema configured under a key.
	 *
	 * @param ObjectEntity $entity The saved object.
	 * @param string       $key    The app config key of the schema.
	 *
	 * @return bool True when the schema is set up and the object is of it.
	 */
	private function isSchema(ObjectEntity $entity, string $key): bool {
		$configured = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');

		return $configured !== '' && (string) $entity->getSchema() === $configured;
	}//end isSchema()
}//end class
