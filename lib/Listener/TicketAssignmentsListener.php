<?php

/**
 * Pipelinq TicketAssignmentsListener.
 *
 * Records every handler a ticket is given, by display name, with the moment.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use DateTimeInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUserManager;
use Override;

/**
 * Appends `{name, at}` to a ticket's `assignments` when it gets another handler.
 *
 * The ticket Tijdlijn (board conduction/PtTicket) reads 'Toegewezen aan Jules
 * Bakker' between the statuses, and a status history holds no handler. Written
 * in memory on the save, like TicketStatusChangesListener (ADR-078). An entry
 * holds the handler's display name and the moment only, never the user id; an
 * assignee that is no Nextcloud user, or whose display name is its uid, adds
 * nothing, so nothing the client may not read is stored.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
 */
class TicketAssignmentsListener extends TicketSaveListener {

	/**
	 * The property that holds the history.
	 *
	 * @var string
	 */
	public const FIELD = 'assignments';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig   App config, source of the ticket schema id.
	 * @param ITimeFactory $time        The clock.
	 * @param IUserManager $userManager Resolves the assignee to a display name.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * Append the new handler to the history on the event when it changed.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket = $save->object;
		$name   = $this->displayName(assignee: ($ticket['assignee'] ?? null));
		if ($name === '') {
			return;
		}

		$history = ($ticket[self::FIELD] ?? null);
		if (is_array($history) === false) {
			$history = [];
		}

		$history = array_values(
			array_filter($history, static fn (mixed $entry): bool => is_array($entry) === true && is_string($entry['name'] ?? null) === true)
		);
		$last    = end($history);
		if (is_array($last) === true && $last['name'] === $name) {
			return;
		}

		$history[] = [
			'name' => $name,
			'at'   => (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM),
		];

		$save->merge(fields: [self::FIELD => $history]);
	}//end record()

	/**
	 * The assignee's display name, or '' when it is no user or says no more than the uid.
	 *
	 * @param mixed $assignee The ticket's assignee (a Nextcloud uid, or an agent).
	 *
	 * @return string The display name.
	 */
	private function displayName(mixed $assignee): string {
		if (is_string($assignee) === false || trim($assignee) === '') {
			return '';
		}

		$user = $this->userManager->get(trim($assignee));
		if ($user === null) {
			return '';
		}

		$display = trim($user->getDisplayName());
		if ($display === $user->getUID()) {
			return '';
		}

		return $display;
	}//end displayName()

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
}//end class
