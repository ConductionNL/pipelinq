<?php

/**
 * Pipelinq ClockedTicketSaveListener.
 *
 * The shared base of the ticket save listeners that stamp a moment on the ticket.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Override;

/**
 * A ticket save listener that writes a moment of its own clock: it holds the
 * app configuration that names the ticket schema and the clock, and reads the
 * current moment in ISO 8601.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
abstract class ClockedTicketSaveListener extends TicketSaveListener {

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
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()

	/**
	 * The current moment in ISO 8601.
	 *
	 * @return string
	 */
	protected function now(): string {
		return (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM);
	}//end now()
}//end class
