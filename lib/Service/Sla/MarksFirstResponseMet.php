<?php

/**
 * Pipelinq MarksFirstResponseMet.
 *
 * Marks a ticket's SLA firstResponse target met from its firstResponseAt.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Sla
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
 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Sla;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * The ticket's first answer (`firstResponseAt`, written once by
 * TicketFirstResponseListener) meets its `firstResponse` target at that
 * moment. An answer after the target's due moment meets nothing: the
 * evaluation that follows reports the target breached.
 *
 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
 */
trait MarksFirstResponseMet {
	/**
	 * The SLA status with its open firstResponse targets met at the ticket's
	 * first answer, when that answer came in time.
	 *
	 * @param array<string, mixed> $slaStatus The ticket's slaStatus.
	 * @param mixed                $answered  The ticket's firstResponseAt.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-the-first-answer-meets-the-sla-first-response-target
	 */
	private function withFirstResponseMet(array $slaStatus, mixed $answered): array {
		$answeredAt = self::firstResponseMoment(value: $answered);
		if ($answeredAt === null || is_array($slaStatus['targets'] ?? null) === false) {
			return $slaStatus;
		}

		foreach ($slaStatus['targets'] as $idx => $target) {
			if (self::answersInTime(target: (array) $target, answeredAt: $answeredAt) === true) {
				$slaStatus['targets'][$idx]['status'] = 'met';
				$slaStatus['targets'][$idx]['withAt'] = $answeredAt->format(DateTimeInterface::ATOM);
			}
		}

		return $slaStatus;
	}//end withFirstResponseMet()

	/**
	 * Whether the answer meets this target: an open firstResponse target whose
	 * due moment (if any) the answer did not pass.
	 *
	 * @param array<string, mixed> $target     One SLA target.
	 * @param DateTimeImmutable    $answeredAt The first answer.
	 *
	 * @return bool
	 */
	private static function answersInTime(array $target, DateTimeImmutable $answeredAt): bool {
		if (($target['kind'] ?? '') !== 'firstResponse' || in_array(($target['status'] ?? ''), ['met', 'breached'], true) === true) {
			return false;
		}

		$due = self::firstResponseMoment(value: ($target['dueAt'] ?? null));
		return $due === null || $answeredAt <= $due;
	}//end answersInTime()

	/**
	 * An ISO 8601 moment, or null for anything else.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function firstResponseMoment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end firstResponseMoment()
}//end trait
