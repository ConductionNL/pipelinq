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
	 * @param IAppConfig    $appConfig App config, source of the ticket schema id.
	 * @param ITimeFactory  $time      The clock.
	 * @param AssigneeNames $names     Resolves the assignee to the name a client may read.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
		private readonly AssigneeNames $names,
	) {
	}//end __construct()

	/**
	 * Append the ticket's handler to its history when it is another one.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-the-status-timeline-of-one-organisation-ticket
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$name    = $this->names->displayName(assignee: ($save->object['assignee'] ?? null));
		$history = self::history(value: ($save->object[self::FIELD] ?? null));
		$last    = end($history);
		if ($name === '' || (is_array($last) === true && $last['name'] === $name)) {
			return;
		}

		$history[] = [
			'name' => $name,
			'at'   => (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM),
		];

		$save->merge(fields: [self::FIELD => $history]);
	}//end record()

	/**
	 * The stored history, keeping only entries that name someone.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function history(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(
			array_filter($value, static fn (mixed $entry): bool => is_array($entry) === true && is_string($entry['name'] ?? null) === true)
		);
	}//end history()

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
