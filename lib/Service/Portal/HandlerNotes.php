<?php

/**
 * Pipelinq HandlerNotes.
 *
 * The handler's answers on a request ticket, as the notes a resident reads.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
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
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

/**
 * Reads the handler's answers from a request ticket.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */
final class HandlerNotes {

	/**
	 * Every answer the handler sent the customer, oldest first, as notes:
	 * the dated `portalAnswers` the ticket's answer section appends, and the
	 * latest answer (`customerMessage`) when no dated entry holds it yet (a
	 * ticket answered before answers were kept, or one answered elsewhere).
	 *
	 * @param array<string, mixed> $request The request ticket.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function fromRequest(array $request): array {
		$kept = self::datedAnswers(request: $request);

		$latest = trim((string)($request['customerMessage'] ?? ''));
		if ($latest !== '' && in_array($latest, array_column($kept, 'message'), true) === false) {
			$kept[] = [
				'author' => 'handler',
				'message' => $latest,
				'createdAt' => ($request['@self']['updated'] ?? null),
			];
		}

		return $kept;
	}//end fromRequest()

	/**
	 * The ticket's dated `portalAnswers` with a message, as handler notes.
	 *
	 * @param array<string, mixed> $request The request ticket.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function datedAnswers(array $request): array {
		$answers = ($request['portalAnswers'] ?? null);
		if (is_array($answers) === false) {
			return [];
		}

		$kept = [];
		foreach ($answers as $answer) {
			$note = self::datedNote(answer: $answer);
			if ($note !== null) {
				$kept[] = $note;
			}
		}

		return $kept;
	}//end datedAnswers()

	/**
	 * One portal answer as a handler note, or null when it carries no message.
	 *
	 * @param mixed $answer One entry of the ticket's `portalAnswers`.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function datedNote(mixed $answer): ?array {
		if (is_array($answer) === false) {
			return null;
		}

		$message = trim((string)($answer['message'] ?? ''));
		if ($message === '') {
			return null;
		}

		return ['author' => 'handler', 'message' => $message, 'createdAt' => ($answer['createdAt'] ?? null)];
	}//end datedNote()
}//end class
