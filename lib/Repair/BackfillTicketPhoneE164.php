<?php

/**
 * Pipelinq BackfillTicketPhoneE164 repair step.
 *
 * Fills `phoneE164` on tickets stored before the field existed.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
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
 * @spec openspec/changes/contact-moments-phone-lookup/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\Contracts\TicketPhoneNumberInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Repair\Support\TicketBackfillStep;
use OCP\IGroupManager;
use OCP\Migration\IOutput;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Walks the tickets in batches and stores the number each is about in E.164
 * (design D2). Idempotent: a ticket whose `phoneE164` already holds that
 * number, or that names no number that normalises, is left alone, so a second
 * run writes nothing.
 *
 * @spec openspec/changes/contact-moments-phone-lookup/tasks.md#task-1.3
 */
class BackfillTicketPhoneE164 extends TicketBackfillStep {
	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface     $ticketService Resolver for the unified `ticket` schema.
	 * @param TicketPhoneNumberInterface $phoneNumber   Reads and normalises a ticket's number.
	 * @param IGroupManager     $groupManager  Resolves an admin to act as while saving.
	 * @param LoggerInterface   $logger        PSR logger.
	 */
	public function __construct(
		TicketServiceInterface $ticketService,
		private readonly TicketPhoneNumberInterface $phoneNumber,
		IGroupManager $groupManager,
		LoggerInterface $logger,
	) {
		parent::__construct(ticketService: $ticketService, groupManager: $groupManager, logger: $logger);
	}//end __construct()

	/**
	 * Get the repair step name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/contact-moments-phone-lookup/tasks.md#task-1.3
	 */
	#[Override]
	public function getName(): string {
		return 'Store the phone number of every ticket in E.164 for the phone search';
	}//end getName()

	/**
	 * Run the repair.
	 *
	 * @param IOutput $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contact-moments-phone-lookup/tasks.md#task-1.3
	 */
	#[Override]
	public function run(IOutput $output): void {
		$this->backfillTickets(
			output: $output,
			skipNotice: 'Ticket surface not configured — skipping the ticket phone backfill.',
			tally: ['updated' => 0, 'unchanged' => 0],
			backfill: fn (array $row): string => $this->backfill(row: $row),
			summary: static fn (array $tally): string => sprintf(
				'Ticket phone numbers: %d stored in E.164, %d unchanged.',
				$tally['updated'],
				$tally['unchanged']
			)
		);
	}//end run()

	/**
	 * Store one ticket's number when it differs from what is stored.
	 *
	 * @param array<string,mixed> $row The ticket.
	 *
	 * @return string `updated` or `unchanged`.
	 */
	private function backfill(array $row): string {
		$e164 = $this->phoneNumber->e164(ticket: $row);
		$uuid = $this->ticketUuid(row: $row);
		if ($e164 === null || $uuid === '' || ($row[TicketPhoneNumberInterface::FIELD] ?? null) === $e164) {
			return 'unchanged';
		}

		$row[TicketPhoneNumberInterface::FIELD] = $e164;

		if ($this->trySaveTicket(uuid: $uuid, label: 'BackfillTicketPhoneE164', prepare: static fn (): array => $row) === false) {
			return 'unchanged';
		}

		return 'updated';
	}//end backfill()
}//end class
