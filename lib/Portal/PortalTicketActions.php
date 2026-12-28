<?php

/**
 * Pipelinq PortalTicketActions.
 *
 * The client actions on one organisation ticket, in manifest order.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The actions a client takes on one organisation ticket: reply, mark it
 * resolved, approve it, and answer a question on it. Gathered here so the
 * contribution provider names one list instead of four declarations.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */
final class PortalTicketActions {

	/**
	 * The four ticket actions, in the order the client manifest declares them.
	 *
	 * @return array<int, array<string, mixed>> The action declarations.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	public static function all(): array {
		return [
			PortalTicketReply::ACTION,
			PortalTicketResolve::ACTION,
			PortalTicketApprove::ACTION,
			PortalTicketAnswer::ACTION,
		];
	}//end all()
}//end class
