<?php

/**
 * Pipelinq SlaEscalationRun.
 *
 * What an escalation pass looks at: the tracked object, its re-evaluated targets and the level already fired.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Sla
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Sla;

/**
 * The tracked object, its targets after re-evaluation and the escalation level already fired.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */
class SlaEscalationRun {
	/**
	 * Constructor.
	 *
	 * @param SlaTrackedObject                 $object       The tracked object.
	 * @param array<int, array<string, mixed>> $targets      Targets after re-evaluation.
	 * @param int                              $alreadyFired The current escalation level.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly SlaTrackedObject $object,
		public readonly array $targets,
		public readonly int $alreadyFired,
	) {
	}//end __construct()
}//end class
