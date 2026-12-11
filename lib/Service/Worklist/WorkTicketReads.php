<?php

/**
 * Pipelinq WorkTicketReads.
 *
 * Reads the tickets of several subtypes for My work in one OpenRegister
 * query instead of one query per subtype.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Worklist;

use JsonSerializable;
use OCA\Pipelinq\Service\TicketService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The tickets of several subtypes from one read, grouped by subtype.
 *
 * The answer is what one TicketService::findByType() call per subtype
 * answers: each subtype capped at the limit, in the store's order. The one
 * query asks for the list of subtypes with the limit times their number;
 * only when it fills that whole cap could a busy subtype have pushed another
 * out, and then each subtype is read on its own, as before.
 *
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
 */
class WorkTicketReads {

	/**
	 * Constructor.
	 *
	 * @param TicketService   $tickets The resolver of the unified ticket schema.
	 * @param LoggerInterface $logger  The logger.
	 */
	public function __construct(
		private readonly TicketService $tickets,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The tickets of the given subtypes, per subtype in the given order.
	 *
	 * Fail-soft like findByType(): an unprovisioned ticket schema or an
	 * unreachable OpenRegister answers every subtype with no rows.
	 *
	 * @param array<int, string>   $ticketTypes  TicketService::TYPE_* constants.
	 * @param array<string, mixed> $extraFilters Additional equality filters.
	 * @param int                  $limit        Max rows per subtype.
	 *
	 * @return array<string, array<int, mixed>> The rows per subtype; [] for a subtype without any.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-ticket-supertype-schema
	 */
	public function byTypes(array $ticketTypes, array $extraFilters, int $limit): array {
		$grouped = array_fill_keys($ticketTypes, []);
		if ($grouped === [] || $this->tickets->isConfigured() === false) {
			return $grouped;
		}

		$cap = ($limit * count($grouped));
		$rows = $this->readAll(
			filters: array_merge(
				[
					'register'   => $this->tickets->getRegisterId(),
					'schema'     => $this->tickets->getSchemaId(),
					'ticketType' => array_keys($grouped),
				],
				$extraFilters
			),
			cap: $cap
		);
		if (count($rows) >= $cap) {
			foreach (array_keys($grouped) as $ticketType) {
				$grouped[$ticketType] = $this->tickets->findByType(ticketType: (string)$ticketType, extraFilters: $extraFilters, limit: $limit);
			}

			return $grouped;
		}

		foreach ($rows as $row) {
			$ticketType = $this->ticketTypeOf(row: $row);
			if (isset($grouped[$ticketType]) === true && count($grouped[$ticketType]) < $limit) {
				$grouped[$ticketType][] = $row;
			}
		}

		return $grouped;
	}//end byTypes()

	/**
	 * The one read; no rows (logged) when OpenRegister fails.
	 *
	 * @param array<string, mixed> $filters The filters, the subtype list included.
	 * @param int                  $cap     The row limit.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function readAll(array $filters, int $cap): array {
		try {
			return array_values($this->tickets->getObjectService()->findAll(config: ['filters' => $filters, 'limit' => $cap]));
		} catch (Throwable $e) {
			$this->logger->warning(
				'WorkTicketReads: the tickets could not be read',
				['ticketTypes' => $filters['ticketType'], 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end readAll()

	/**
	 * The subtype a ticket row names; '' when it names none.
	 *
	 * @param mixed $row The row: an entity or an array.
	 *
	 * @return string The ticketType.
	 */
	private function ticketTypeOf(mixed $row): string {
		if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return '';
		}

		return (string)($row['ticketType'] ?? '');
	}//end ticketTypeOf()
}//end class
