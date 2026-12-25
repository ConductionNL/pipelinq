<?php

/**
 * Pipelinq TicketTransitions.
 *
 * The lifecycle transition helpers of the ticket MCP tools.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Mcp\McpRecordUpdate;

/**
 * The lifecycle transition helpers of the ticket MCP tools.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketTransitions {

	/**
	 * The steps the ticket tools share with the other curated update tools.
	 *
	 * @return McpRecordUpdate
	 */
	private function records(): McpRecordUpdate {
		return new McpRecordUpdate(mcp: $this->mcp);
	}//end records()

	/**
	 * Run one of the ticket's declared transitions.
	 *
	 * @param string $id     The ticket uuid.
	 * @param string $action The transition.
	 *
	 * @return array<string, mixed> `['ticket' => ...]`, or an MCP error envelope.
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
	 */
	private function transition(string $id, string $action): array {
		if ($this->transitions === null) {
			return $this->mcp->error(code: 'not_configured', message: 'Ticket transitions are not available on this instance.');
		}

		return $this->transitions->run(objectId: $id, action: $action, subject: 'ticket');
	}//end transition()
}//end trait
