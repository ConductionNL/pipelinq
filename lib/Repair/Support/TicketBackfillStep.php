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
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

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
}//end class
