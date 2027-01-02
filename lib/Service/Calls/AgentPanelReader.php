<?php

/**
 * Pipelinq AgentPanelReader.
 *
 * Answers the contact-centre agent panel: the agent's open calls and who is on the line.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Calls
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Calls;

use OCA\Pipelinq\Kernel\Contracts\AgentPanelReaderInterface;
use Override;

/**
 * The agent panel's answer for one agent.
 *
 * The calls come from the call mirror, read as the background service account
 * and only the agent's own ({@see MirroredCallReader}). Who the caller is in
 * pipelinq is NOT taken from the mirror, which resolved it without access
 * checks: the focused call's number is looked up again as the signed-in agent,
 * so the panel never shows a client or ticket the agent may not read.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
class AgentPanelReader implements AgentPanelReaderInterface {
	/**
	 * Constructor.
	 *
	 * @param MirroredCallReader $mirror Reads the agent's open calls from the call mirror.
	 * @param CallerResolver $resolver Looks the caller's number up in pipelinq.
	 * @param AgentPanelRows $rows Builds the panel rows of the focused call.
	 */
	public function __construct(
		private MirroredCallReader $mirror,
		private CallerResolver $resolver,
		private AgentPanelRows $rows = new AgentPanelRows(),
	) {
	}//end __construct()

	/**
	 * What the agent panel shows for an agent: their open mirrored calls and the focused one.
	 *
	 * A `callId` that names one of the agent's open calls focuses it; any other
	 * value, or none, focuses the newest. A colleague's call id focuses nothing
	 * of theirs: only the agent's own calls are in the list.
	 *
	 * @param string $userId The agent's Nextcloud uid.
	 * @param string|null $callId The call a link asked to focus; null focuses the newest.
	 * @param int|null $now Unix time to measure a call's age against; null is the clock.
	 *
	 * @return array{enabled: bool, calls: array<int, array<string, string>>, call: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	#[Override]
	public function forAgent(string $userId, ?string $callId = null, ?int $now = null): array {
		if ($this->mirror->isActive() === false) {
			$panel = $this->rows->forCall(call: null, absence: AgentPanelRows::ABSENT_UNMIRRORED);
			return ['enabled' => false, 'calls' => [], 'call' => null, 'panel' => $panel];
		}

		$calls = $this->mirror->openCallsFor(agentId: $userId, now: $now);
		if ($calls === []) {
			return ['enabled' => true, 'calls' => [], 'call' => null, 'panel' => $this->rows->forCall(call: null)];
		}

		$focused = $this->focusedCall(calls: $calls, callId: $callId);
		$focused['inPipelinq'] = $this->resolver->inPipelinqForSignedInUser(e164: $focused['fromNumber']);

		return [
			'enabled' => true,
			'calls' => $this->callSummaries(calls: $calls),
			'call' => $focused,
			'panel' => $this->rows->forCall(call: $focused),
		];
	}//end forAgent()

	/**
	 * The open calls as the id, number and start the panel lists.
	 *
	 * @param array<int, array<string, mixed>> $calls The agent's open calls.
	 *
	 * @return array<int, array<string, string>> The summaries.
	 */
	private function callSummaries(array $calls): array {
		return array_map(
			static fn (array $call): array => ['callId' => $call['callId'], 'fromNumber' => $call['fromNumber'], 'startedAt' => $call['startedAt']],
			$calls
		);
	}//end callSummaries()

	/**
	 * The open call a link asked to focus, or the newest when the id names none of the agent's calls.
	 *
	 * @param array<int, array<string, mixed>> $calls  The agent's open calls, newest first (never empty).
	 * @param string|null                      $callId The call id a link asked for, or null.
	 *
	 * @return array<string, mixed> The focused call.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	private function focusedCall(array $calls, ?string $callId): array {
		if ($callId === null || $callId === '') {
			return $calls[0];
		}

		foreach ($calls as $call) {
			if ($call['callId'] === $callId) {
				return $call;
			}
		}

		return $calls[0];
	}//end focusedCall()
}//end class
