<?php

/**
 * Contract of BlastPerformanceOverview
 *
 * The public surface of BlastPerformanceOverview that other components call, so they depend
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
 * Contract of BlastPerformanceOverview.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BlastPerformanceOverviewInterface {

	/**
	 * The overview, A/B verdicts and attribution of the blasts sent in a period.
	 *
	 * @param string|null $from Period start `YYYY-MM-DD`, inclusive; open when null.
	 * @param string|null $to   Period end `YYYY-MM-DD`, inclusive; open when null.
	 *
	 * @return array{overview: list<array<string, mixed>>, abTests: list<array<string, mixed>>, attribution: array<string, mixed>}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function forPeriod(?string $from, ?string $to): array;
}//end interface
