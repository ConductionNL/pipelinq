<?php

/**
 * Taking a ticket on puts the person who takes it on it.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-taking-a-ticket-on-assigns-it-req-mtl-006
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCP\IAppConfig;
use OCP\IUserSession;
use Override;

/**
 * When a request or complaint moves into in_progress and nobody is on it yet,
 * the signed-in user who moved it becomes its assignee. An assignee already set
 * stays; a new ticket, and a save without a signed-in user (a flow, a
 * background job), assigns nobody.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-taking-a-ticket-on-assigns-it-req-mtl-006
 */
class TicketTakeOnListener extends TicketSaveListener {

	/**
	 * The status a ticket is in while someone works on it.
	 *
	 * @var string
	 */
	public const IN_PROGRESS = 'in_progress';

	/**
	 * @param IAppConfig   $appConfig   Names the ticket schema.
	 * @param IUserSession $userSession The person taking the ticket on.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Assign the ticket to the signed-in user when it is taken on unassigned.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-taking-a-ticket-on-assigns-it-req-mtl-006
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket = $save->object;
		$old    = $save->old();
		if (self::isUnassignedTakeOn(ticket: $ticket, old: $old) === false) {
			return;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$save->merge(fields: ['assignee' => $user->getUID()]);
	}//end record()

	/**
	 * Whether this save takes an unassigned ticket in progress: it existed, moved into
	 * in progress just now, is not an interaction and has no assignee yet.
	 *
	 * @param array<string, mixed> $ticket The ticket after the save.
	 * @param array<string, mixed> $old    The ticket before the save; empty for a new one.
	 *
	 * @return bool True when the saving user should become the assignee.
	 */
	private static function isUnassignedTakeOn(array $ticket, array $old): bool {
		return $old !== []
			&& (string)($ticket['status'] ?? '') === self::IN_PROGRESS
			&& (string)($old['status'] ?? '') !== self::IN_PROGRESS
			&& ($ticket['ticketType'] ?? null) !== 'interaction'
			&& trim((string)($ticket['assignee'] ?? '')) === '';
	}//end isUnassignedTakeOn()

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-taking-a-ticket-on-assigns-it-req-mtl-006
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()
}//end class
