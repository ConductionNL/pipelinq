<?php

/**
 * Pipelinq SlaTerm.
 *
 * The answer term of a new ticket, as New request names it: which SLA type a
 * kind of ticket is tracked as, and which target of the matched policy is
 * its answer term.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Sla
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Sla;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;

/**
 * The term a new ticket of a kind gets now, resolved and computed by the
 * SLA engine as it does for a ticket it tracks.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
class SlaTerm {

	/**
	 * The kinds of ticket the SLA engine tracks by policy, and the type it
	 * tracks them as (as the sweeper does). A complaint's answer term comes
	 * from its category or the law, not from a policy, so it is not here.
	 */
	public const TRACKED = ['request' => 'request'];

	/**
	 * The targets that answer the customer, most telling first.
	 */
	public const ANSWER_KINDS = ['resolution', 'firstResponse', 'acknowledgement'];

	/**
	 * Constructor.
	 *
	 * @param SlaEngineServiceInterface $engine Resolves the policy and computes its deadlines.
	 */
	public function __construct(
		private SlaEngineServiceInterface $engine,
	) {
	}//end __construct()

	/**
	 * The term a new ticket of the kind gets now, or null when the kind is
	 * not tracked by policy or no policy matches.
	 *
	 * @param string $ticketType The kind of ticket.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
	 */
	public function termFor(string $ticketType): ?array {
		$slaType = $this->slaTypeOf(ticketType: $ticketType);
		if ($slaType === null) {
			return null;
		}

		$policy = $this->engine->resolvePolicyForObject(objectType: $slaType, objectId: '', metadata: []);
		if ($policy === null) {
			return null;
		}

		$status = $this->engine->initialiseStatus(policy: $policy, startTime: new DateTimeImmutable('now', new DateTimeZone('UTC')));
		return $this->termOf(policy: $policy, targets: (array)($status['targets'] ?? []));
	}//end termFor()

	/**
	 * The SLA type a kind of ticket is tracked as, or null when it is not.
	 *
	 * @param string $ticketType The kind of ticket (request, melding, complaint, interaction).
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
	 */
	public function slaTypeOf(string $ticketType): ?string {
		return self::TRACKED[$ticketType] ?? null;
	}//end slaTypeOf()

	/**
	 * The term: the policy's name and its answer target (kind, duration,
	 * calendar, due instant), or null when the policy has no target.
	 *
	 * @param array<string, mixed>             $policy  The matched policy.
	 * @param array<int, array<string, mixed>> $targets Its targets with their deadlines.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
	 */
	public function termOf(array $policy, array $targets): ?array {
		$target = $this->answerTarget(targets: $targets);
		if ($target === null) {
			return null;
		}

		return [
			'policy' => (string)($policy['name'] ?? ''),
			'kind' => (string)($target['kind'] ?? ''),
			'duration' => (string)($target['duration'] ?? ''),
			'calendar' => (string)($target['calendar'] ?? ''),
			'dueAt' => (string)($target['dueAt'] ?? ''),
		];
	}//end termOf()

	/**
	 * The target that answers the customer: resolution first, then first
	 * response, then acknowledgement, else the first target with a due date.
	 *
	 * @param array<int, array<string, mixed>> $targets The targets.
	 *
	 * @return array<string, mixed>|null
	 */
	private function answerTarget(array $targets): ?array {
		$dated = array_values(array_filter($targets, static fn ($target): bool => is_array($target) === true && (string)($target['dueAt'] ?? '') !== ''));
		foreach (self::ANSWER_KINDS as $kind) {
			$found = self::firstOfKind(targets: $dated, kind: $kind);
			if ($found !== null) {
				return $found;
			}
		}

		return ($dated[0] ?? null);
	}//end answerTarget()

	/**
	 * The first target of a kind, or null when there is none.
	 *
	 * @param array<int, array<string, mixed>> $targets The targets.
	 * @param string                           $kind    The kind.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function firstOfKind(array $targets, string $kind): ?array {
		foreach ($targets as $target) {
			if (($target['kind'] ?? '') === $kind) {
				return $target;
			}
		}

		return null;
	}//end firstOfKind()
}//end class
