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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Service\Sla\SlaTerm;
use OCP\IAppConfig;
use Override;

/**
 * Writes `agreement` on every ticket save, in memory before the save (like
 * TicketHandlerNameListener), from the ticket's `slaStatus`: the target that
 * answers the customer (resolution, then first response, then
 * acknowledgement), as {kind, duration, progress, paused, state}, plus dueAt
 * (the ticket's slaDeadline, the moment the answer is due) when the ticket
 * has one. Without a policy or a dated target it writes an empty array.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
 */
class TicketAgreementListener extends TicketSaveListener {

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
	 * Set `agreement` when it differs from what the ticket holds.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket  = $save->object;
		$summary = self::summaryOf(
			slaStatus: ($ticket['slaStatus'] ?? null),
			deadline: ($ticket['slaDeadline'] ?? null)
		);
		$stored  = [];
		if (is_array($ticket[self::FIELD] ?? null) === true) {
			$stored = $ticket[self::FIELD];
		}

		if ($summary === $stored) {
			return;
		}

		$save->merge(fields: [self::FIELD => $summary]);
	}//end record()

	/**
	 * The client-safe summary of an slaStatus envelope, or [] without a term.
	 *
	 * @param mixed $slaStatus The ticket's slaStatus.
	 * @param mixed $deadline  The ticket's slaDeadline: a moment, no actor.
	 *
	 * @return array<string, mixed> {kind, duration, progress (0-100), paused, state, dueAt when there is a deadline}.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
	 */
	public static function summaryOf(mixed $slaStatus, mixed $deadline = null): array {
		$target = self::policyTargetOf(slaStatus: $slaStatus);
		if ($target === null) {
			return [];
		}

		$summary = [
			'kind' => (string)($target['kind'] ?? ''),
			'duration' => (string)($target['duration'] ?? ''),
			'progress' => self::progressOf(target: $target),
			'paused' => self::isPaused(slaStatus: (array)$slaStatus),
			'state' => self::stateOf(target: $target),
		];

		return $summary + self::dueAtOf(deadline: $deadline);
	}//end summaryOf()

	/**
	 * The answer target of an SLA status that names a policy, or null.
	 *
	 * @param mixed $slaStatus The ticket's slaStatus.
	 *
	 * @return array<string, mixed>|null The target.
	 */
	private static function policyTargetOf(mixed $slaStatus): ?array {
		if (is_array($slaStatus) === false || (string)($slaStatus['policyId'] ?? '') === '') {
			return null;
		}

		return self::answerTarget(targets: (array)($slaStatus['targets'] ?? []));
	}//end policyTargetOf()

	/**
	 * The share of the target used, rounded and held between 0 and 100.
	 *
	 * @param array<string, mixed> $target The target.
	 *
	 * @return int The progress.
	 */
	private static function progressOf(array $target): int {
		$progress = (int)round((float)($target['consumedPercentage'] ?? 0));

		return max(0, min(100, $progress));
	}//end progressOf()

	/**
	 * The target's state when it is a known one, else on-track.
	 *
	 * @param array<string, mixed> $target The target.
	 *
	 * @return string The state.
	 */
	private static function stateOf(array $target): string {
		$state = (string)($target['status'] ?? '');
		if (in_array($state, self::STATES, true) === false) {
			return 'on-track';
		}

		return $state;
	}//end stateOf()

	/**
	 * Whether the agreement is paused: a pausedAt that is set and not empty.
	 *
	 * @param array<string, mixed> $slaStatus The ticket's slaStatus.
	 *
	 * @return bool True when paused.
	 */
	private static function isPaused(array $slaStatus): bool {
		return ($slaStatus['pausedAt'] ?? null) !== null && (string)$slaStatus['pausedAt'] !== '';
	}//end isPaused()

	/**
	 * The `dueAt` entry for a deadline that is a non-empty string, or nothing.
	 *
	 * @param mixed $deadline The ticket's deadline.
	 *
	 * @return array<string, string> The entry.
	 */
	private static function dueAtOf(mixed $deadline): array {
		if (is_string($deadline) === true && trim($deadline) !== '') {
			return ['dueAt' => trim($deadline)];
		}

		return [];
	}//end dueAtOf()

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

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()
}//end class
