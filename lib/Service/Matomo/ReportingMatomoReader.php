<?php

/**
 * Pipelinq ReportingMatomoReader.
 *
 * Reads the Matomo reports for the page and tells integriq's `matomo`
 * connection row how the read went, so the Integrations page can show a
 * refused token with Matomo's own reason next to the connections that work.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Matomo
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
 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Matomo;

use OCA\Pipelinq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MatomoReportServiceInterface;
use Override;

/**
 * The Matomo reader the controllers get: the reports, plus the row's report.
 *
 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
 */
class ReportingMatomoReader implements MatomoReportServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param MatomoReportService $reader Reads the reports out of Matomo.
	 * @param ConnectionReportServiceInterface $connections Tells integriq's `matomo` row how a read went.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
	 */
	public function __construct(
		private readonly MatomoReportService $reader,
		private readonly ConnectionReportServiceInterface $connections,
	) {
	}//end __construct()

	/**
	 * The three reports for a window; how the read went goes to the connection row.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, mixed> `{connected, reason, from, to, campaigns[], referrerTypes[], goals}`.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/prometheus-metrics/spec.md#requirement-one-check-reports-the-state-of-every-configured-connection
	 */
	#[Override]
	public function report(string $from, string $to): array {
		$read = $this->reader->read(from: $from, to: $to);
		$this->connections->reportMatomoRead(outcome: $read['outcome']);

		return $read['report'];
	}//end report()

	/**
	 * The site visits for a window; how the read went goes to the connection row.
	 *
	 * @param string $from Window start `YYYY-MM-DD`.
	 * @param string $to Window end `YYYY-MM-DD`, inclusive.
	 *
	 * @return array<string, mixed> `{connected, reason, from, to, visits}`.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/marketing-analytics-connectors/spec.md#requirement-website-traffic-shows-next-to-the-pipeline-for-the-same-period
	 */
	#[Override]
	public function visits(string $from, string $to): array {
		$read = $this->reader->readVisits(from: $from, to: $to);
		$this->connections->reportMatomoRead(outcome: $read['outcome']);

		return $read['report'];
	}//end visits()
}//end class
