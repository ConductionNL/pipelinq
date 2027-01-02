<?php

/**
 * Pipelinq Customer360SummaryService.
 *
 * Consolidated 360 summary for a single client — the one piece of the
 * customer-360 MVP the declarative layer cannot express (klantbeeld-360-activation).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/changes/archive/2026-07-12-klantbeeld-360-activation/design.md#decisions
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\Customer360SummaryServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Support\CastingSerialisedToArray;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Aggregates a client's open tickets (all `ticketType`s), SLA status,
 * open leads, last activity and the tickets waiting on the client into one summary payload.
 *
 * ADR-031 exception (2): this is a legitimate service concern, not a
 * declarative `summaryAggregates`/`stats-block` chip, because it spans
 * ticket types and statuses (an OR over `ticketType`, an OR over open
 * statuses) and does a per-row time comparison (SLA deadline vs now) —
 * neither of which is a single-object calculation or a single-equality
 * aggregation. See
 * `openspec/changes/klantbeeld-360-activation/design.md` for the full
 * declarative-vs-imperative table. The service reads RBAC-visible objects
 * and reduces; it persists nothing.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Aggregates across ticket/lead/activity reads.
 *
 * @spec openspec/specs/customer-360/spec.md#requirement-consolidated-customer-360-summary
 */
class Customer360SummaryService implements Customer360SummaryServiceInterface {
	use CastingSerialisedToArray;

	/**
	 * Ticket statuses considered "open" (mirrors KccWerkplekService::OPEN_REQUEST_STATUSES
	 * and the ticket schema's `x-openregister-lifecycle` non-final states).
	 *
	 * @var array<int, string>
	 */
	private const OPEN_TICKET_STATUSES = ['new', 'in_progress'];

	/**
	 * The status of a ticket that waits for the client to answer.
	 *
	 * @var string
	 */
	private const AWAITING_CUSTOMER_STATUS = 'awaiting_customer';

	/**
	 * Ticket types whose `awaiting_customer` rows are work waiting on the client.
	 * A contact moment is a logged interaction, never something that waits.
	 *
	 * @var array<int, string>
	 */
	private const AWAITING_TICKET_TYPES = [
		TicketServiceInterface::TYPE_REQUEST,
		TicketServiceInterface::TYPE_COMPLAINT,
		TicketServiceInterface::TYPE_MELDING,
	];

	/**
	 * SLA "at-risk" lookahead window in hours.
	 *
	 * The ticket schema carries only a flat `slaDeadline` instant — it has no
	 * `startedAt` / policy pair, so `SlaEngineService::evaluateTargets()`'s
	 * consumed-percentage definition (>=80% of elapsed business time) cannot be
	 * evaluated here without re-deriving a policy resolution this service does
	 * not own. Per design.md's provisional resolution ("reuse the SLA engine's
	 * definition when present, else 24h"), this service uses a documented fixed
	 * window: an open ticket whose `slaDeadline` falls within this many hours of
	 * now (and has not already passed) is "at-risk"; a `slaDeadline` already in
	 * the past is "breached" — the same on-track -> at-risk -> breached
	 * vocabulary `SlaEngineService::STATUS_AT_RISK` / `STATUS_BREACHED` use.
	 *
	 * @var int
	 */
	private const AT_RISK_WINDOW_HOURS = 24;

	/**
	 * Constructor.
	 *
	 * @param RegisterResolverService $registerResolver Resolves the pipelinq register id.
	 * @param IAppConfig $appConfig App config (schema slugs).
	 * @param TicketServiceInterface $ticketService Unified ticket resolver (unify-ticket-supertype).
	 * @param ActivityTimelineService $activityTimeline Merged activity timeline (last-activity lookup).
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 */
	public function __construct(
		private readonly RegisterResolverService $registerResolver,
		private readonly IAppConfig $appConfig,
		private readonly TicketServiceInterface $ticketService,
		private readonly ActivityTimelineService $activityTimeline,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Build the consolidated customer 360 summary for one client.
	 *
	 * All reads go through OpenRegister's `ObjectService` (via {@see TicketService}
	 * for tickets, directly for leads), which applies the caller's RBAC —
	 * an object the caller may not read never contributes to any count or total.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return array<string, mixed> The summary payload (see class docblock).
	 *
	 * @spec openspec/specs/customer-360/spec.md#requirement-consolidated-customer-360-summary
	 */
	#[Override]
	public function getSummary(string $clientId): array {
		$now = new DateTimeImmutable('now');

		[$openTicketsByType, $slaBreached, $slaAtRisk] = $this->collectOpenTickets(clientId: $clientId, now: $now);

		$openLeads = $this->findLeadsSafe(filters: ['client' => $clientId, 'status' => 'open']);
		$openLeadValue = 0.0;
		foreach ($openLeads as $lead) {
			$openLeadValue += (float)($lead['value'] ?? 0);
		}

		return [
			'clientId' => $clientId,
			'openTicketCount' => array_sum($openTicketsByType),
			'openTicketsByType' => $openTicketsByType,
			'sla' => [
				'breached' => $slaBreached,
				'atRisk' => $slaAtRisk,
			],
			'openLeadCount' => count($openLeads),
			'openLeadValue' => $openLeadValue,
			'lastActivityAt' => $this->resolveLastActivity(clientId: $clientId),
			'awaitingCustomerCount' => $this->countAwaitingCustomer(clientId: $clientId),
		];
	}//end getSummary()

	/**
	 * How many of the client's requests, complaints and meldingen wait for the client.
	 *
	 * Each row's status and client are checked again here: a store that
	 * ignored a filter would otherwise count another client's ticket, or an
	 * open one, as waiting.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return int The number of tickets in status `awaiting_customer`.
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-2.3
	 */
	private function countAwaitingCustomer(string $clientId): int {
		$count = 0;
		foreach (self::AWAITING_TICKET_TYPES as $ticketType) {
			$tickets = $this->ticketService->findByType(
				ticketType: $ticketType,
				extraFilters: ['client' => $clientId, 'status' => self::AWAITING_CUSTOMER_STATUS]
			);
			foreach ($tickets as $rawTicket) {
				$ticket = $this->toArray(object: $rawTicket);
				if (($ticket['status'] ?? null) === self::AWAITING_CUSTOMER_STATUS && ($ticket['client'] ?? null) === $clientId) {
					$count++;
				}
			}
		}

		return $count;
	}//end countAwaitingCustomer()

	/**
	 * Read the client's open tickets across all `ticketType`s and reduce them
	 * into a per-type count and SLA breached/at-risk counts in one pass.
	 *
	 * @param string $clientId The client UUID.
	 * @param DateTimeImmutable $now Evaluation instant (SLA comparison).
	 *
	 * @return array{0: array<string,int>, 1: int, 2: int} [openTicketsByType, slaBreached, slaAtRisk].
	 */
	private function collectOpenTickets(string $clientId, DateTimeImmutable $now): array {
		$atRiskThreshold = $now->modify('+' . self::AT_RISK_WINDOW_HOURS . ' hours');

		$openTicketsByType = [];
		$slaBreached = 0;
		$slaAtRisk = 0;

		foreach (TicketServiceInterface::TYPES as $ticketType) {
			$tickets = $this->ticketService->findByType($ticketType, ['client' => $clientId, 'status' => self::OPEN_TICKET_STATUSES]);
			$openTicketsByType[$ticketType] = count($tickets);

			[$breached, $atRisk] = $this->slaCounts(tickets: $tickets, now: $now, atRiskThreshold: $atRiskThreshold);
			$slaBreached += $breached;
			$slaAtRisk += $atRisk;
		}//end foreach

		return [$openTicketsByType, $slaBreached, $slaAtRisk];
	}//end collectOpenTickets()

	/**
	 * How many of the tickets breached their SLA deadline, and how many are at risk.
	 *
	 * @param iterable<mixed>   $tickets         The tickets.
	 * @param DateTimeImmutable $now             Evaluation instant.
	 * @param DateTimeImmutable $atRiskThreshold The end of the at-risk window.
	 *
	 * @return array{0: int, 1: int} [breached, atRisk].
	 */
	private function slaCounts(iterable $tickets, DateTimeImmutable $now, DateTimeImmutable $atRiskThreshold): array {
		$slaBreached = 0;
		$slaAtRisk = 0;
		foreach ($tickets as $rawTicket) {
			$ticket = $this->toArray(object: $rawTicket);

			$deadline = $this->parseDeadline(raw: (string)($ticket['slaDeadline'] ?? ''));
			if ($deadline !== null) {
				if ($deadline < $now) {
					$slaBreached++;
				} elseif ($deadline <= $atRiskThreshold) {
					$slaAtRisk++;
				}
			}
		}

		return [$slaBreached, $slaAtRisk];
	}//end slaCounts()

	/**
	 * Parse a ticket's `slaDeadline` into an instant, or null when absent/unparsable.
	 *
	 * @param string $raw The raw `slaDeadline` field value.
	 *
	 * @return DateTimeImmutable|null The parsed instant, or null.
	 */
	private function parseDeadline(string $raw): ?DateTimeImmutable {
		if ($raw === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($raw);
		} catch (Exception $e) {
			return null;
		}
	}//end parseDeadline()

	/**
	 * Resolve the client's most recent activity timestamp via the merged
	 * activity timeline (reuses {@see ActivityTimelineService} rather than
	 * re-deriving a max-over-schemas scan).
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return string|null ISO-8601 timestamp of the most recent activity, or null.
	 */
	private function resolveLastActivity(string $clientId): ?string {
		try {
			$timeline = $this->activityTimeline->getTimeline(
				entityType: 'client',
				entityId: $clientId,
				params: ['_page' => 1, '_limit' => 1]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Customer360SummaryService: last-activity lookup failed',
				['clientId' => $clientId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		$date = ($timeline['items'][0]['date'] ?? null);
		if (is_string($date) === true && $date !== '') {
			return $date;
		}

		return null;
	}//end resolveLastActivity()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface The OpenRegister object service.
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end getObjectService()

	/**
	 * Read the pipelinq register id.
	 *
	 * @return string Register id, or empty string when unconfigured.
	 */
	private function getRegister(): string {
		return $this->registerResolver->resolve('customer-360');
	}//end getRegister()

	/**
	 * Read a schema slug from the app config.
	 *
	 * @param string $schemaKey App config key (e.g. `lead_schema`).
	 *
	 * @return string Resolved schema slug, or empty string when missing.
	 */
	private function getSchema(string $schemaKey): string {
		return $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
	}//end getSchema()

	/**
	 * Find leads matching the given equality filters, scoped to the pipelinq
	 * register + lead schema. Swallows OR outages so a partial summary still renders.
	 *
	 * @param array<string, mixed> $filters Field criteria (eq).
	 *
	 * @return array<int, array<string, mixed>> Plain object arrays.
	 */
	private function findLeadsSafe(array $filters): array {
		$register = $this->getRegister();
		$schema = $this->getSchema(schemaKey: 'lead_schema');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$results = $this->getObjectService()->findAll(
				['filters' => array_merge(['register' => $register, 'schema' => $schema], $filters)]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Customer360SummaryService: lead findAll failed',
				['error' => $e->getMessage()]
			);
			return [];
		}

		return $this->resultsToArrays(results: $results);
	}//end findLeadsSafe()
}//end class
