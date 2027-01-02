<?php

/**
 * Pipelinq demo seed ticket mapping.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;


/**
 * Maps the demo seed file's legacy request and contactmoment field names onto the
 * unified ticket fields. The host class provides the SECTIONS, TICKET_FIELD_MAP and
 * OUTCOME_STATUS constants.
 *
 * @spec exclude shared plumbing of the service that uses it, no spec surface of its own.
 */
trait MapsDemoTickets {

	/**
	 * Rewrite the ticket sections of the seed definitions onto ticket fields.
	 *
	 * The shipped seed file still carries the pre-unification field names; this
	 * renames them (self::TICKET_FIELD_MAP), derives the contactmoment `status`
	 * from its `outcome`, and stamps the `ticketType` discriminator so both the
	 * seed and the removal lookup see one ticket-shaped payload.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $definitions Raw seed definitions.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Ticket-shaped definitions.
	 */
	private function mapDefinitionsToTickets(array $definitions): array {
		foreach (self::SECTIONS as $section => [, , $ticketType]) {
			if ($ticketType === null || isset($definitions[$section]) === false) {
				continue;
			}

			foreach ($definitions[$section] as $i => $definition) {
				$definitions[$section][$i]['data'] = $this->toTicketData(
					data: ($definition['data'] ?? []),
					ticketType: $ticketType,
				);
			}
		}

		return $definitions;
	}//end mapDefinitionsToTickets()

	/**
	 * Map one legacy seed payload onto the ticket supertype fields.
	 *
	 * @param array<string, mixed> $data Raw definition data (legacy field names).
	 * @param string $ticketType One of the TicketService TYPE_* values.
	 *
	 * @return array<string, mixed> Ticket-shaped payload.
	 */
	private function toTicketData(array $data, string $ticketType): array {
		foreach ((self::TICKET_FIELD_MAP[$ticketType] ?? []) as $legacy => $field) {
			if (array_key_exists($legacy, $data) === false) {
				continue;
			}

			$data[$field] = $data[$legacy];
			unset($data[$legacy]);
		}

		// The legacy contactmoment had no status; the ticket supertype does.
		if ($ticketType === TicketServiceInterface::TYPE_CONTACTMOMENT && isset($data['status']) === false) {
			$outcome = (string)($data['outcome'] ?? '');
			$data['status'] = (self::OUTCOME_STATUS[$outcome] ?? 'new');
		}

		$data['ticketType'] = $ticketType;

		return $data;
	}//end toTicketData()
}//end trait
