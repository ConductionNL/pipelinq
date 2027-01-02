<?php

/**
 * Pipelinq LoyaltyReportingController.
 *
 * Read-only REST API for the loyalty reporting dashboard. Requires authenticated
 * user (admin-only by NC SecurityMiddleware default unless overridden).
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-009
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyReportingServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Loyalty reporting REST controller.
 *
 * Endpoints require an authenticated user. To surface KPIs to programme managers
 * who are not Nextcloud admins, the methods bypass the admin requirement and
 * are gated by the userSession; constructor takes no action.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008
 */
class LoyaltyReportingController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param LoyaltyReportingServiceInterface $reportingService The reporting service.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 */
	public function __construct(
		IRequest $request,
		private LoyaltyReportingServiceInterface $reportingService,
		private CrmPrivilegeCheck $privilege,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET KPIs for a programme.
	 *
	 * The query holds `from` and `to` (ISO-8601 date bounds), `days` (without `from`: the last this
	 * many days, ending today) and `format` (`csv` downloads the KPIs as a CSV file; `xlsx`, `ods`,
	 * `html` or `pdf` download the report engine's file).
	 *
	 * @param string $programmeId The programme UUID.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	#[NoAdminRequired]
	public function kpis(string $programmeId): JSONResponse|DataDownloadResponse {
		// Loyalty reporting is a CRM capability, not an any-authenticated-user
		// one. Admins bypass; see ObjectOwnerAccessPolicy.
		return $this->privilege->refusal() ?? $this->kpisResponse(
			query: ['programmeId' => $programmeId] + $this->requestedWindow(),
			format: (string)$this->request->getParam('format', 'json')
		);
	}//end kpis()

	/**
	 * The window the query asks for: `from` and `to`, or the last `days` days.
	 *
	 * @return array{from: string|null, to: string|null} The window start and end.
	 */
	private function requestedWindow(): array {
		$days = $this->queryText(key: 'days');

		return $this->reportingWindow(
			window: ['from' => $this->queryText(key: 'from'), 'to' => $this->queryText(key: 'to')],
			days: $this->daysOrNull(days: $days)
		);
	}//end requestedWindow()

	/**
	 * The trailing days as a number, or null when the query gave none.
	 *
	 * @param string|null $days The `days` query value.
	 *
	 * @return int|null The number of days.
	 */
	private function daysOrNull(?string $days): ?int {
		if ($days === null) {
			return null;
		}

		return (int)$days;
	}//end daysOrNull()

	/**
	 * A query value as text, or null when the query leaves it out.
	 *
	 * @param string $key The query key.
	 *
	 * @return string|null The value.
	 */
	private function queryText(string $key): ?string {
		$value = $this->request->getParam($key);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end queryText()

	/**
	 * The requested window, or the last `days` days when no start is given.
	 *
	 * @param array{from: string|null, to: string|null} $window The requested window start and end.
	 * @param int|null $days The number of trailing days.
	 *
	 * @return array{from: string|null, to: string|null} The window start and end.
	 */
	private function reportingWindow(array $window, ?int $days): array {
		if (($window['from'] === null || $window['from'] === '') && $days !== null && $days > 0) {
			['from' => $from, 'to' => $to] = $this->reportingService->lastDaysWindow(days: $days);
			return ['from' => $from, 'to' => $to];
		}

		return $window;
	}//end reportingWindow()

	/**
	 * The KPIs as JSON, or as a CSV download.
	 *
	 * @param array{programmeId: string, from: string|null, to: string|null} $query The loyalty programme id and window.
	 * @param string $format `json` or `csv`.
	 *
	 * @return JSONResponse|DataDownloadResponse The KPIs.
	 */
	private function kpisResponse(array $query, string $format): JSONResponse|DataDownloadResponse {
		if ($this->isEngineFile(format: $format) === true) {
			return $this->engineFile(query: $query, format: $format);
		}

		$kpis = $this->reportingService->getKpis(programmeId: $query['programmeId'], from: $query['from'], to: $query['to']);
		if (strtolower($format) === 'csv') {
			return new DataDownloadResponse(
				data: $this->reportingService->kpisToCsv(kpis: $kpis),
				filename: 'loyalty-kpis.csv',
				contentType: 'text/csv; charset=UTF-8'
			);
		}

		return new JSONResponse($kpis);
	}//end kpisResponse()

	/**
	 * Whether the format is a file the report engine writes. CSV stays on the route until
	 * the engine can compute the liability lines (ConductionNL/openregister#22703).
	 *
	 * @param string $format The requested format.
	 *
	 * @return bool
	 */
	private function isEngineFile(string $format): bool {
		$format = strtolower($format);

		return $format !== 'csv' && in_array($format, LoyaltyKpiReader::EXPORT_FORMATS, true) === true;
	}//end isEngineFile()

	/**
	 * The loyalty report as a download from the report engine's own writer.
	 *
	 * @param array{programmeId: string, from: string|null, to: string|null} $query The loyalty programme id and window.
	 * @param string $format One of the engine's file formats.
	 *
	 * @return DataDownloadResponse
	 */
	private function engineFile(array $query, string $format): DataDownloadResponse {
		$file = $this->reportingService->export(query: $query, format: strtolower($format));

		return new DataDownloadResponse(data: $file['bytes'], filename: $file['filename'], contentType: $file['mime']);
	}//end engineFile()

	/**
	 * GET liability snapshot (IFRS 15 / RJ 270).
	 *
	 * @param string $programmeId The programme UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-009-01
	 */
	#[NoAdminRequired]
	public function liability(string $programmeId): JSONResponse {
		// Loyalty reporting is a CRM capability, not an any-authenticated-user
		// one. Admins bypass; see ObjectOwnerAccessPolicy.
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse($this->reportingService->getLiabilitySnapshot(programmeId: $programmeId));
	}//end liability()

	/**
	 * GET tier distribution.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $format `csv` downloads the tiers as a CSV file; `xlsx`, `ods`, `html` or `pdf` download the report engine's file.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @spec exclude Same reason as expiryForecast() below: this app has no
	 *  canonical loyalty spec. The requirements lived only in a change
	 *  directory that is now archived, the file's other @spec tags name a
	 *  pre-archive path that no longer exists, and neither reporting method
	 *  appears in the archived requirements. Testable:
	 *  `ls openspec/specs/ | grep -i loyal` returns nothing.
	 */
	#[NoAdminRequired]
	public function tierDistribution(string $programmeId, string $format = 'json'): JSONResponse|DataDownloadResponse {
		// Loyalty reporting is a CRM capability, not an any-authenticated-user
		// one. Admins bypass; see ObjectOwnerAccessPolicy.
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->tiersResponse(programmeId: $programmeId, format: $format);
	}//end tierDistribution()

	/**
	 * The tier report as JSON, as a CSV download or as a file from the report engine.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $format `json`, `csv` or one of the engine's file formats.
	 *
	 * @return JSONResponse|DataDownloadResponse The tier report.
	 */
	private function tiersResponse(string $programmeId, string $format): JSONResponse|DataDownloadResponse {
		if ($this->isEngineFile(format: $format) === true) {
			return $this->engineFile(query: ['programmeId' => $programmeId, 'from' => null, 'to' => null], format: $format);
		}

		$tiers = $this->reportingService->getTierReport(programmeId: $programmeId);
		if (strtolower($format) === 'csv') {
			return new DataDownloadResponse(
				data: $this->reportingService->tiersToCsv(tiers: $tiers),
				filename: 'loyalty-tiers.csv',
				contentType: 'text/csv; charset=UTF-8'
			);
		}

		return new JSONResponse(['tiers' => $tiers]);
	}//end tiersResponse()

	/**
	 * GET expiry forecast.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param int $days Window in days (default 30).
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude This app has NO canonical loyalty spec to point at. The
	 *  loyalty requirements only ever existed in a change directory, which was
	 *  archived to openspec/specs/loyalty-program/spec.md — and
	 *  the four @spec tags elsewhere in this file still name the pre-archive
	 *  path openspec/specs/loyalty-program/spec.md, which no longer exists.
	 *  Neither expiryForecast nor tierDistribution appears in the archived
	 *  requirements either, so there is no anchor that would resolve. Writing
	 *  one here would be authoring the spec this tag is supposed to check
	 *  against. Testable: `ls openspec/specs/ | grep -i loyal` returns nothing.
	 */
	#[NoAdminRequired]
	public function expiryForecast(string $programmeId, int $days = 30): JSONResponse {
		// Loyalty reporting is a CRM capability, not an any-authenticated-user
		// one. Admins bypass; see ObjectOwnerAccessPolicy.
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(
			$this->reportingService->getExpiryForecast(programmeId: $programmeId, days: $days)
		);
	}//end expiryForecast()
}//end class
