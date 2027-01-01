<?php

/**
 * Contract of Customer360ReportService
 *
 * The public surface of Customer360ReportService that other components call, so they depend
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
 * Contract of Customer360ReportService.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface Customer360ReportServiceInterface {

	/**
	 * The trends the engine answers.
	 *
	 * @var array<int, string>
	 */
	/**
	 * The period a request without one asks for.
	 */
	public const DEFAULT_PERIOD = 'month';

	public const TREND_METRICS = [
		'leads',
		'pipeline-value',
		'pipeline-by-stage',
		'requests-by-category',
		'revenue',
		'top-customers',
		'revenue-by-product-category',
	];

	/**
	 * The customer 360 overview for a period and the period before it, read from the engine.
	 *
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array<string, mixed> The four overview figures, the period and previousPeriod.
	 *
	 * @throws \InvalidArgumentException When the period is not recognised.
	 * @throws \RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function overview(string $period): array;

	/**
	 * A trend (leads, pipeline-value or requests-by-category) for a period, read from the engine.
	 *
	 * @param string $metric leads, pipeline-value or requests-by-category.
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array{metric: string, period: string, series: array<int, array{date: string, value: int|float}>}
	 *
	 * @throws \InvalidArgumentException When the metric or the period is not recognised.
	 * @throws \RuntimeException When the template is not installed or lacks the section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function trend(string $metric, string $period): array;

	/**
	 * The lead and request funnels over all time, read from the engine.
	 *
	 * @return array{leadFunnel: array<string, int|float|null>, requestFunnel: array<string, int|float|null>}
	 *
	 * @throws \RuntimeException When the template is not installed or lacks a funnel section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function funnels(): array;
	/**
	 * The realised commercial figures for a period and the period before it, read from the engine:
	 * revenue, wonValue, winRate, avgDealSize, wonCount and lostCount.
	 *
	 * @param string $period week, month, quarter or year.
	 *
	 * @return array<string, mixed> The six figures and previousPeriod with the same six.
	 *
	 * @throws \InvalidArgumentException When the period is not recognised.
	 * @throws \RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function realisedCommercial(string $period): array;
	/**
	 * The open pipeline's value, lead count, scored count and weighted forecast over all time, narrowed by the list's filter, read from the engine.
	 *
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match; other keys are ignored.
	 *
	 * @return array{weightedForecast: float, openPipelineValue: float, openCount: int, scoredOpenCount: int}
	 *
	 * @throws \RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function openPipeline(array $leadFilter): array;
	/**
	 * The commercial overview's engine figures: realised for the period and the one before, the open
	 * pipeline narrowed by the list's filter, wonShareOfOpen, targetRemaining and pipelineCover.
	 *
	 * @param string               $period     week, month, quarter or year.
	 * @param array<string, mixed> $leadFilter Field => value or values the open leads must match.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \InvalidArgumentException When the period is not recognised.
	 * @throws \RuntimeException When the template is not installed or lacks a section.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function commercial(string $period, array $leadFilter): array;

	/**
	 * The customer-360 template rendered by the engine's own writer for a period.
	 *
	 * @param string $period week, month, quarter or year.
	 * @param string $format csv or pdf.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws \InvalidArgumentException When the period or the format is not recognised.
	 * @throws \RuntimeException When the template is not installed.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function export(string $period, string $format): array;
}//end interface
