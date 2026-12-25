<?php

/**
 * Pipelinq TicketContactmoment.
 *
 * The contact-moment write path of the ticket service.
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

/**
 * The contact-moment write path of the ticket service.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketContactmoment {

	/**
	 * Save a contactmoment and answer with its id, or the MCP error.
	 *
	 * @param array<string, mixed> $payload The contactmoment fields.
	 *
	 * @return array<string, mixed>
	 */
	private function saveContactmoment(array $payload): array {
		try {
			$saved = $this->save(ticketType: self::TYPE_CONTACTMOMENT, payload: $payload);
		} catch (\Exception $e) {
			return $this->mcp->fromException(operation: 'log contactmoment', exception: $e);
		}

		$data = $this->mcp->toArray(item: $saved);

		return [
			'ticketId' => (string)($data['id'] ?? $data['uuid'] ?? ''),
		];
	}//end saveContactmoment()

	/**
	 * The refusal for an invalid logContactmoment() argument or an unconfigured app.
	 *
	 * @param array{client: string, channel: string, title: string, direction: string} $fields The trimmed required arguments.
	 *
	 * @return array<string, mixed>|null The error envelope, or null when the contactmoment may be saved.
	 */
	private function contactmomentRefusal(array $fields): ?array {
		$refusal = $this->contactmomentArgumentError(fields: $fields);
		if ($refusal !== null || $this->isConfigured() === true) {
			return $refusal;
		}

		return $this->mcp->error(
			code: 'not_configured',
			message: 'Pipelinq is not fully configured: the OpenRegister register or ticket schema is missing.'
		);
	}//end contactmomentRefusal()

	/**
	 * The refusal for the first missing or invalid logContactmoment() argument.
	 *
	 * Direction is required on a contactmoment (REQ-CMD-001) and is
	 * deliberately NOT defaulted: a tool that guessed `inbound` would assert
	 * who reached out to whom, silently and often wrongly. The parameter is
	 * optional in the SIGNATURE only, so an existing caller gets a named
	 * refusal instead of a TypeError.
	 *
	 * @param array{client: string, channel: string, title: string, direction: string} $fields The trimmed required arguments.
	 *
	 * @return array<string, mixed>|null The error envelope, or null when every argument is valid.
	 */
	private function contactmomentArgumentError(array $fields): ?array {
		foreach ($fields as $name => $value) {
			if ($value === '') {
				return $this->mcp->error(code: 'invalid_arguments', message: 'Required argument ' . $name . ' is missing.');
			}
		}

		if (in_array($fields['direction'], self::DIRECTIONS, true) === false) {
			return $this->mcp->error(
				code: 'invalid_arguments',
				message: 'Argument direction must be one of ' . implode(', ', self::DIRECTIONS) . '.'
			);
		}

		return null;
	}//end contactmomentArgumentError()

	/**
	 * The contactmoment ticket payload; empty optional fields are left out.
	 *
	 * @param array<string, string>      $fields   The trimmed required arguments.
	 * @param array<string, string|null> $optional The outcome and the notes (as `description`).
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function contactmomentPayload(array $fields, array $optional): array {
		$payload = $fields;
		$payload['occurredAt'] = (new DateTimeImmutable())->format(DATE_ATOM);

		foreach ($optional as $name => $value) {
			if ($value !== null && $value !== '') {
				$payload[$name] = $value;
			}
		}

		return $payload;
	}//end contactmomentPayload()
}//end trait
