<?php

/**
 * Pipelinq MarketingConnectorController.
 *
 * The two reads that sit next to the keyword and competitor pages: the Matomo
 * report, and the connection audit.
 *
 * Neither endpoint returns a secret and neither can: the Matomo token lives in
 * the credential broker and Pipelinq only ever holds a reference to it, and
 * the audit reads public follower lists.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\Contracts\ConnectionAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MatomoReportServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

/**
 * The Matomo report and the connection audit.
 *
 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
 */
class MarketingConnectorController extends Controller {

	/**
	 * The window used when the caller names none.
	 *
	 * @var int
	 */
	public const DEFAULT_WINDOW_DAYS = 28;

	/**
	 * Days per period of the sales overview's period control, as the
	 * commercial figures count them.
	 *
	 * @var array<string, int>
	 */
	public const PERIOD_DAYS = [
		'week' => 7,
		'month' => 30,
		'quarter' => 90,
		'year' => 365,
	];

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request.
	 * @param MatomoReportServiceInterface $matomo The Matomo reader.
	 * @param ConnectionAuditServiceInterface $audit The connection audit.
	 * @param ITimeFactory $time Time factory for the default window.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-matomo-is-read-through-a-source-with-the-token-as-a-credential-reference
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly MatomoReportServiceInterface $matomo,
		private readonly ConnectionAuditServiceInterface $audit,
		private readonly ITimeFactory $time,
		private readonly CrmPrivilegeCheck $privilege,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The Matomo campaign, referrer and goal reports for a window.
	 *
	 * @param string|null $from Window start `YYYY-MM-DD`.
	 * @param string|null $to Window end `YYYY-MM-DD`.
	 *
	 * @return JSONResponse `{connected, reason, from, to, campaigns[], referrerTypes[], goals}`.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-three-matomo-reports-matched-to-the-campaigns-we-already-mint
	 */
	#[NoAdminRequired]
	public function matomo(?string $from = null, ?string $to = null): JSONResponse {
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		[$start, $end] = $this->window(from: $from, to: $to);

		return new JSONResponse($this->matomo->report(from: $start, to: $end));
	}//end matomo()

	/**
	 * The site visits for one period of the sales overview, and for the period before.
	 *
	 * The window ends today and spans the period's days, so the visits stand
	 * beside the pipeline figures the same page counts for that period.
	 *
	 * @param string $period `week`, `month`, `quarter` or `year`.
	 *
	 * @return JSONResponse `{connected, reason, from, to, visits, period, previousPeriod: {from, to, visits}}`, or 400.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/marketing-analytics-connectors/spec.md#requirement-website-traffic-shows-next-to-the-pipeline-for-the-same-period
	 */
	#[NoAdminRequired]
	public function siteVisits(string $period = 'month'): JSONResponse {
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$days = (self::PERIOD_DAYS[$period] ?? null);
		if ($days === null) {
			return new JSONResponse(['message' => 'Invalid period'], Http::STATUS_BAD_REQUEST);
		}

		$today         = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone(new DateTimeZone('UTC'));
		$start         = $today->modify('-' . ($days - 1) . ' days');
		$previousEnd   = $start->modify('-1 day');
		$previousStart = $previousEnd->modify('-' . ($days - 1) . ' days');

		$current  = $this->matomo->visits(from: $start->format('Y-m-d'), to: $today->format('Y-m-d'));
		$previous = ['visits' => null, 'from' => $previousStart->format('Y-m-d'), 'to' => $previousEnd->format('Y-m-d')];
		if (($current['connected'] ?? false) === true) {
			$read     = $this->matomo->visits(from: $previous['from'], to: $previous['to']);
			$previous = ['visits' => ($read['visits'] ?? null), 'from' => $previous['from'], 'to' => $previous['to']];
		}

		return new JSONResponse($current + ['period' => $period, 'previousPeriod' => $previous]);
	}//end siteVisits()

	/**
	 * The stored connection audit, and optionally a fresh run of it.
	 *
	 * @param string $refresh `true` to re-run the audit before answering.
	 *
	 * @return JSONResponse `{rows[], summary}`.
	 *
	 * @spec openspec/specs/marketing-analytics-connectors/spec.md#requirement-the-connection-audit-page-reads-one-collection-and-renders-the-reasons
	 */
	#[NoAdminRequired]
	public function connectionAudit(string $refresh = 'false'): JSONResponse {
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$summary = null;
		if ($refresh === 'true') {
			$summary = $this->audit->run();
		}

		return new JSONResponse(['rows' => $this->audit->rows(), 'summary' => $summary]);
	}//end connectionAudit()

	/**
	 * The window: valid explicit dates win, else the last 28 days.
	 *
	 * @param string|null $from Requested start.
	 * @param string|null $to Requested end.
	 *
	 * @return array{0: string, 1: string} from, to.
	 */
	private function window(?string $from, ?string $to): array {
		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTimezone(new DateTimeZone('UTC'));
		$end = ($this->day(value: $to) ?? $today);
		$start = ($this->day(value: $from) ?? $end->modify('-' . self::DEFAULT_WINDOW_DAYS . ' days'));
		if ($start > $end) {
			$start = $end;
		}

		return [$start->format('Y-m-d'), $end->format('Y-m-d')];
	}//end window()

	/**
	 * Parse a `YYYY-MM-DD` string, or null.
	 *
	 * @param string|null $value The string.
	 *
	 * @return DateTimeImmutable|null UTC midnight, or null.
	 */
	private function day(?string $value): ?DateTimeImmutable {
		if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $matches) !== 1) {
			return null;
		}

		if (checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]) === false) {
			return null;
		}

		return new DateTimeImmutable((trim($value) . 'T00:00:00'), new DateTimeZone('UTC'));
	}//end day()
}//end class
