<?php

/**
 * Pipelinq TicketAgreementListener.
 *
 * Keeps a client-safe summary of a ticket's service agreement on the ticket,
 * so the client portal can draw how far the agreed term has run without the
 * SLA engine's envelope (policy id, breach events, escalation level) leaving
 * the server.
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
 * @spec openspec/changes/client-request-agreement/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Sla\SlaTerm;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;

/**
 * Writes `agreement` on every ticket save, in memory before the save (like
 * TicketHandlerNameListener), from the ticket's `slaStatus`: the target that
 * answers the customer (resolution, then first response, then
 * acknowledgement), as {kind, duration, progress, paused, state}. Without a
 * policy or a dated target it writes an empty array.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-request-agreement/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
 */
class TicketAgreementListener implements IEventListener {

	/**
	 * The ticket property that holds the agreement summary.
	 *
	 * @var string
	 */
	public const FIELD = 'agreement';

	/**
	 * The target states a summary may carry; anything else reads 'on-track'.
	 *
	 * @var array<int, string>
	 */
	private const STATES = ['on-track', 'at-risk', 'breached', 'met'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration (the ticket schema id).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Handle a ticket that is about to be created or updated.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-agreement/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->record(event: $event, entity: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->record(event: $event, entity: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Set `agreement` when it differs from what the ticket holds.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param mixed                                   $entity The object entity being saved.
	 *
	 * @return void
	 */
	private function record(ObjectCreatingEvent|ObjectUpdatingEvent $event, $entity): void {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$ticket  = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$summary = self::summaryOf(slaStatus: ($ticket['slaStatus'] ?? null));
		$stored  = [];
		if (is_array($ticket[self::FIELD] ?? null) === true) {
			$stored = $ticket[self::FIELD];
		}

		if ($summary === $stored) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), [self::FIELD => $summary]));
	}//end record()

	/**
	 * The client-safe summary of an slaStatus envelope, or [] without a term.
	 *
	 * @param mixed $slaStatus The ticket's slaStatus.
	 *
	 * @return array<string, mixed> {kind, duration, progress (0-100), paused, state}.
	 *
	 * @spec openspec/changes/client-request-agreement/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
	 */
	public static function summaryOf(mixed $slaStatus): array {
		if (is_array($slaStatus) === false || (string)($slaStatus['policyId'] ?? '') === '') {
			return [];
		}

		$target = self::answerTarget(targets: (array)($slaStatus['targets'] ?? []));
		if ($target === null) {
			return [];
		}

		$progress = (int)round((float)($target['consumedPercentage'] ?? 0));
		$state    = (string)($target['status'] ?? '');
		if (in_array($state, self::STATES, true) === false) {
			$state = 'on-track';
		}

		return [
			'kind' => (string)($target['kind'] ?? ''),
			'duration' => (string)($target['duration'] ?? ''),
			'progress' => max(0, min(100, $progress)),
			'paused' => (($slaStatus['pausedAt'] ?? null) !== null && (string)$slaStatus['pausedAt'] !== ''),
			'state' => $state,
		];
	}//end summaryOf()

	/**
	 * The target that answers the customer, in SlaTerm's order, or null.
	 *
	 * @param array<int|string, mixed> $targets The targets.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function answerTarget(array $targets): ?array {
		$dated = array_values(
			array_filter(
				$targets,
				static fn ($target): bool => is_array($target) === true && (string)($target['dueAt'] ?? '') !== ''
			)
		);
		foreach (SlaTerm::ANSWER_KINDS as $kind) {
			foreach ($dated as $target) {
				if (($target['kind'] ?? '') === $kind) {
					return $target;
				}
			}
		}

		return ($dated[0] ?? null);
	}//end answerTarget()
}//end class
