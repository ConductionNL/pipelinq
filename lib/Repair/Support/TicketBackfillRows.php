<?php

/**
 * Pipelinq TicketBackfillRows.
 *
 * Reading and saving tickets in a repair step that backfills a field.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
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
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Throwable;

/**
 * Every ticket read in batches, and one ticket saved, with RBAC and
 * multitenancy off and as the first admin: a repair step has no session,
 * and an RBAC-filtered read would see only what an anonymous caller may.
 * The host provides a TicketServiceInterface `$ticketService`, a
 * LoggerInterface `$logger`, a `BATCH_SIZE` constant and the FirstAdminUser
 * trait (`toArray`, `actingAdmin`).
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketBackfillRows {

	/**
	 * Hand every ticket to `$visit`, one batch at a time, until a batch comes back short.
	 *
	 * @param callable(array<string, mixed>): void $visit Called once per ticket.
	 *
	 * @return void
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	protected function eachTicket(callable $visit): void {
		$offset = 0;
		do {
			$rows = $this->batch(offset: $offset);
			foreach ($rows as $row) {
				$visit($row);
			}

			$offset += self::BATCH_SIZE;
			$more    = (count($rows) === self::BATCH_SIZE);
		} while ($more === true);
	}//end eachTicket()

	/**
	 * One batch of tickets as arrays; an unreadable batch is logged and empty.
	 *
	 * @param int $offset Rows to skip.
	 *
	 * @return array<int, array<string, mixed>> The tickets.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function batch(int $offset): array {
		$batch = [];
		foreach ($this->readTickets(offset: $offset) as $row) {
			$data = $this->toArray(row: $row);
			if ($data !== null) {
				$batch[] = $data;
			}
		}

		return $batch;
	}//end batch()

	/**
	 * One batch of tickets as the register returns them; an unreadable batch is logged and empty.
	 *
	 * @param int $offset Rows to skip.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function readTickets(int $offset): array {
		$filters = ['register' => $this->ticketService->getRegisterId(), 'schema' => $this->ticketService->getSchemaId()];
		try {
			return $this->ticketService->getObjectService()->findAll(
				config: ['filters' => $filters, 'limit' => self::BATCH_SIZE, 'offset' => $offset],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->error('Ticket backfill: reading tickets failed', ['step' => self::class, 'exception' => $e->getMessage()]);
			return [];
		}
	}//end readTickets()

	/**
	 * Save one ticket as the first admin.
	 *
	 * @param array<string, mixed> $row  The ticket, with its new value.
	 * @param string               $uuid The ticket.
	 *
	 * @return void
	 *
	 * @throws Throwable When the save fails; the host logs it in its own words.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	protected function saveTicket(array $row, string $uuid): void {
		$this->ticketService->getObjectService()->saveObject(
			object: $this->ticketService->sanitizeForSave(payload: $row),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
					register: $this->ticketService->getRegisterId(),
					schema: $this->ticketService->getSchemaId()
				),
				uuid: $uuid,
				actor: new SaveActor(currentUser: $this->actingAdmin())
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveTicket()
}//end trait
