<?php

/**
 * Contract of the segment signals
 *
 * The derived fields a segment rule may use, and whether the bookkeeping
 * behind them can be read, for the segment builder. Split from
 * SegmentServiceInterface so the builder's signal list does not widen the
 * segment contract.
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
 * The segment signals: the catalogue and its availability.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface SegmentSignalsInterface {

	/**
	 * Whether the bookkeeping behind the shillinq signals can be read.
	 *
	 * @return array{shillinq: bool, reason: string} The availability report.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-an-unresolved-signal-shrinks-the-audience
	 */
	public function signalAvailability(): array;

	/**
	 * The derived fields a rule may use next to the schema's own properties.
	 *
	 * @return array<string, array{type: string, title: string, source: string, description: string}>
	 *         The signal catalogue, as {@see SegmentSignalService::catalogue()} publishes it.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-segment-builder-lists-the-signals-and-validates-a-rule-on-one
	 */
	public function signalCatalogue(): array;
}//end interface
