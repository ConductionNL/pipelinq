<?php

/**
 * Pipelinq TicketBackfillStep.
 *
 * The shared start of a repair step that walks the tickets and backfills one field.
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
 * @spec exclude shared plumbing of the repair steps that extend it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\JsonSerializableToArray;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A repair step that reads the tickets in batches and saves the ones it changes.
 *
 * It holds what every such step repeated: the batch size, the ticket service,
 * the group manager that names the admin to act as, the logger, and the row
 * reading and saving of TicketBackfillRows. A step adds its own name, its run
 * and what it does to one ticket.
 *
 * @spec exclude shared plumbing of the repair steps that extend it, no spec surface of its own.
 */
abstract class TicketBackfillStep implements IRepairStep {
	use FirstAdminUser;
	use TicketBackfillRows;
	use JsonSerializableToArray;

	/**
	 * Tickets read per batch.
	 */
	public const BATCH_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface $ticketService Resolver for the unified `ticket` schema.
	 * @param IGroupManager          $groupManager  Resolves an admin to act as while saving.
	 * @param LoggerInterface        $logger        PSR logger.
	 */
	public function __construct(
		protected readonly TicketServiceInterface $ticketService,
		protected readonly IGroupManager $groupManager,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Walk the tickets, skipping the step when the ticket surface is not configured.
	 *
	 * @param IOutput                       $output     Output.
	 * @param string                        $skipNotice Said when the surface is not configured.
	 * @param array<string,int>             $tally      Outcome names, each at zero.
	 * @param callable(array<string,mixed>):string $backfill   Handles one ticket, returns its outcome name.
	 * @param callable(array<string,int>):string   $summary    Builds the closing line from the tally.
	 *
	 * @return void
	 */
	protected function backfillTickets(IOutput $output, string $skipNotice, array $tally, callable $backfill, callable $summary): void {
		if ($this->ticketService->isConfigured() === false) {
			$output->info($skipNotice);
			return;
		}

		$this->eachTicket(
			visit: function (array $row) use (&$tally, $backfill): void {
				$tally[$backfill($row)]++;
			}
		);

		$output->info($summary($tally));
	}//end backfillTickets()

	/**
	 * The uuid of a ticket row, or an empty string when it has none.
	 *
	 * @param array<string,mixed> $row The ticket.
	 *
	 * @return string
	 */
	protected function ticketUuid(array $row): string {
		return (string) ($row['id'] ?? ($row['uuid'] ?? ''));
	}//end ticketUuid()

	/**
	 * Build a ticket row and save it, logging a failure instead of throwing.
	 *
	 * @param string                        $uuid    The ticket's uuid.
	 * @param string                        $label   The step name used in the log line.
	 * @param callable():array<string,mixed> $prepare Returns the row to save; may throw.
	 *
	 * @return bool True when saved.
	 */
	protected function trySaveTicket(string $uuid, string $label, callable $prepare): bool {
		try {
			$this->saveTicket(row: $prepare(), uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->error(
				$label.': failed to save ticket',
				['uuid' => $uuid, 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end trySaveTicket()
}//end class
