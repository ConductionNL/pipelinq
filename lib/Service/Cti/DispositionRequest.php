<?php

/**
 * Pipelinq DispositionRequest: what an agent submits when wrapping up a call.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Cti;

/**
 * The contactmoment, subject, outcome, notes and chosen queue of one call disposition.
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
 */
final class DispositionRequest {
	/**
	 * Constructor.
	 *
	 * @param string $interactionId The contactmoment UUID.
	 * @param string $subject       Disposition subject (free text).
	 * @param string $outcome       One of CtiDispositionService::OUTCOMES.
	 * @param string $notes         Free-text notes from the agent.
	 * @param string $queue         The escalation queue id the agent chose; '' for the first queue.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $interactionId,
		public readonly string $subject,
		public readonly string $outcome,
		public readonly string $notes,
		public readonly string $queue = '',
	) {
	}//end __construct()
}//end class
