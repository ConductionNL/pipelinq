<?php

/**
 * Contract of AgentPanelReader
 *
 * The public surface of AgentPanelReader that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Contract of AgentPanelReader.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface AgentPanelReaderInterface {

	/**
	 * What the agent panel shows for an agent: their open mirrored calls and the focused one.
	 *
	 * @param string $userId The agent's Nextcloud uid.
	 * @param string|null $callId The call a link asked to focus; null focuses the newest.
	 * @param int|null $now Unix time to measure a call's age against; null is the clock.
	 *
	 * @return array{enabled: bool, calls: array<int, array<string, string>>, call: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	public function forAgent(string $userId, ?string $callId = null, ?int $now = null): array;
}//end interface
