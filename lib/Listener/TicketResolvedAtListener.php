<?php

/**
 * Pipelinq TicketResolvedAtListener.
 *
 * Records when a ticket was resolved, on the ticket itself.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-it-was-resolved
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Override;

/**
 * Writes `resolvedAt` on a ticket the save brings to completed or resolved.
 *
 * Only a complaint carried the moment, by hand, so the client's agreed
 * resolution times (board conduction/PtTickets "Je afspraken": "Oplossing
 * P1 < 8 uur") had nothing to measure. This listener writes it on the save
 * itself, in memory and without reads, so every writer is covered (ADR-078).
 * A moment already stored is kept, so a repeated save never moves it.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-it-was-resolved
 */
class TicketResolvedAtListener extends TicketSaveListener {

	/**
	 * The property that holds the moment.
	 *
	 * @var string
	 */
	public const FIELD = 'resolvedAt';

	/**
	 * The statuses in which a ticket counts as resolved.
	 *
	 * @var list<string>
	 */
	public const RESOLVED = ['completed', 'resolved'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig App config, source of the ticket schema id.
	 * @param ITimeFactory $time      The clock.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Write the moment on the event when the ticket is resolved and holds none.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-it-was-resolved
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket = $save->object;
		$status = $ticket['status'] ?? null;
		if (is_string($status) === false || in_array(needle: $status, haystack: self::RESOLVED, strict: true) === false) {
			return;
		}

		$stored = $ticket[self::FIELD] ?? null;
		if (is_string($stored) === true && trim($stored) !== '') {
			return;
		}

		$save->merge(fields: [self::FIELD => (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM)]);
	}//end record()

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-it-was-resolved
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()
}//end class
