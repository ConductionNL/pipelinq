<?php

/**
 * Pipelinq SlaPolicyHistory.
 *
 * The history an SLA policy keeps of its own changes: what changed between the
 * stored and the submitted policy, and the history with one new entry for a save.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Sla
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Sla;

/**
 * Compares two versions of a policy and appends a history entry.
 *
 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */
final class SlaPolicyHistory {

	/**
	 * How many entries a policy keeps; older ones are dropped.
	 */
	public const MAX_ENTRIES = 50;

	/**
	 * What changed from the stored to the submitted policy: the name, each
	 * target duration by its kind, and each escalation step added or removed.
	 *
	 * @param array<string, mixed> $before The stored policy, or [] for a new one.
	 * @param array<string, mixed> $after  The submitted policy.
	 *
	 * @return list<array{field: string, from: string, to: string}> The changes, in that order.
	 *
	 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
	 */
	public static function changes(array $before, array $after): array {
		$changes = [];

		$oldName = self::text(value: ($before['name'] ?? ''));
		$newName = self::text(value: ($after['name'] ?? $oldName));
		if ($oldName !== $newName) {
			$changes[] = ['field' => 'name', 'from' => $oldName, 'to' => $newName];
		}

		$oldTargets = self::targets(policy: $before);
		$newTargets = self::targets(policy: $after);
		foreach (array_keys($oldTargets + $newTargets) as $kind) {
			$from = ($oldTargets[$kind] ?? '');
			$to   = ($newTargets[$kind] ?? '');
			if ($from !== $to) {
				$changes[] = ['field' => (string) $kind, 'from' => $from, 'to' => $to];
			}
		}

		$oldSteps = self::steps(policy: $before);
		$newSteps = self::steps(policy: $after);
		foreach (array_diff($oldSteps, $newSteps) as $step) {
			$changes[] = ['field' => 'escalation', 'from' => $step, 'to' => ''];
		}

		foreach (array_diff($newSteps, $oldSteps) as $step) {
			$changes[] = ['field' => 'escalation', 'from' => '', 'to' => $step];
		}

		return $changes;
	}//end changes()

	/**
	 * The stored history with one entry appended for this save, the newest
	 * {@see self::MAX_ENTRIES} kept.
	 *
	 * @param array<string, mixed> $before        The stored policy, or [] for a new one.
	 * @param array<string, mixed> $after         The submitted policy.
	 * @param string               $at            When the change is saved (ISO 8601).
	 * @param string               $actor         The acting user id.
	 * @param string               $actorName     The acting user's display name.
	 * @param string               $justification The reason given.
	 *
	 * @return list<array<string, mixed>> The history to store.
	 *
	 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
	 */
	public static function append(
		array $before,
		array $after,
		string $at,
		string $actor,
		string $actorName,
		string $justification,
	): array {
		$history = [];
		$stored  = ($before['history'] ?? []);
		if (is_array($stored) === true) {
			foreach ($stored as $entry) {
				if (is_array($entry) === true) {
					$history[] = $entry;
				}
			}
		}

		$history[] = [
			'at'            => $at,
			'actor'         => $actor,
			'actorName'     => $actorName,
			'justification' => $justification,
			'changes'       => self::changes(before: $before, after: $after),
		];

		return array_slice($history, -self::MAX_ENTRIES);
	}//end append()

	/**
	 * The policy's target durations keyed by kind.
	 *
	 * @param array<string, mixed> $policy The policy.
	 *
	 * @return array<string, string> Duration per kind.
	 */
	private static function targets(array $policy): array {
		$targets = [];
		$list    = ($policy['targets'] ?? []);
		if (is_array($list) === false) {
			return $targets;
		}

		foreach ($list as $target) {
			if (is_array($target) === false || isset($target['kind']) === false) {
				continue;
			}

			$targets[self::text(value: $target['kind'])] = self::text(value: ($target['duration'] ?? ''));
		}

		return $targets;
	}//end targets()

	/**
	 * The policy's escalation steps as `notify@triggerAt`.
	 *
	 * @param array<string, mixed> $policy The policy.
	 *
	 * @return list<string> The steps.
	 */
	private static function steps(array $policy): array {
		$steps = [];
		$chain = ($policy['escalationChain'] ?? []);
		if (is_array($chain) === false) {
			return $steps;
		}

		foreach ($chain as $step) {
			if (is_array($step) === false || isset($step['notify']) === false) {
				continue;
			}

			$steps[] = self::text(value: $step['notify']).'@'.self::text(value: ($step['triggerAt'] ?? ''));
		}

		return $steps;
	}//end steps()

	/**
	 * A scalar as text; anything else as an empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '';
	}//end text()
}//end class
