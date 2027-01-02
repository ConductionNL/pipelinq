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
use OCA\Pipelinq\Service\Loyalty\LoyaltyExpiryForecast;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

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
	 * @param LoyaltyExpiryForecast $forecastReader The expiry forecast, from the report engine.
	 */
	public function __construct(
		IRequest $request,
		private LoyaltyReportingServiceInterface $reportingService,
		private CrmPrivilegeCheck $privilege,
		private LoyaltyExpiryForecast $forecastReader,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET KPIs for a programme.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param ?string $from ISO-8601 date lower bound.
	 * @param ?string $to ISO-8601 date upper bound.
	 * @param ?int $days Without `from`: the last this many days, ending today.
	 * @param string $format `csv`, `xlsx`, `ods`, `html` or `pdf` download the report engine's file.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-008-01
	 */
	#[NoAdminRequired]
	public function kpis(
		string $programmeId,
		?string $from = null,
		?string $to = null,
		?int $days = null,
		string $format = 'json',
	): JSONResponse|DataDownloadResponse {
		// Loyalty reporting is a CRM capability, not an any-authenticated-user
		// one. Admins bypass; see ObjectOwnerAccessPolicy.
		return $this->privilege->refusal() ?? $this->answeredByEngine(
			answer: fn (): JSONResponse|DataDownloadResponse => $this->kpisResponse(
				query: ['programmeId' => $programmeId] + $this->reportingWindow(window: ['from' => $from, 'to' => $to], days: $days),
				format: $format
			)
		);
	}//end kpis()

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
	 * The KPIs as JSON, or as a file from the report engine.
	 *
	 * @param array{programmeId: string, from: string|null, to: string|null} $query The loyalty programme id and window.
	 * @param string $format `json` or one of the engine's file formats.
	 *
	 * @return JSONResponse|DataDownloadResponse The KPIs.
	 */
	private function kpisResponse(array $query, string $format): JSONResponse|DataDownloadResponse {
		if ($this->isEngineFile(format: $format) === true) {
			return $this->engineFile(query: $query, format: $format);
		}

		return new JSONResponse($this->reportingService->getKpis(programmeId: $query['programmeId'], from: $query['from'], to: $query['to']));
	}//end kpisResponse()

	/**
	 * Whether the format is a file the report engine writes (csv, xlsx, ods, html or pdf).
	 *
	 * @param string $format The requested format.
	 *
	 * @return bool
	 */
	private function isEngineFile(string $format): bool {
		return in_array(strtolower($format), LoyaltyKpiReader::EXPORT_FORMATS, true) === true;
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

		return $this->answeredByEngine(
			answer: fn (): JSONResponse => new JSONResponse($this->reportingService->getLiabilitySnapshot(programmeId: $programmeId))
		);
	}//end liability()

	/**
	 * GET tier distribution.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $format `csv`, `xlsx`, `ods`, `html` or `pdf` download the report engine's file.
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

		return $this->answeredByEngine(
			answer: fn (): JSONResponse|DataDownloadResponse => $this->tiersResponse(programmeId: $programmeId, format: $format)
		);
	}//end tierDistribution()

	/**
	 * Run a read of the report engine and answer 503 when the engine cannot render.
	 *
	 * @param callable $answer The read, returning the response.
	 *
	 * @return JSONResponse|DataDownloadResponse The read's response, or 503 with a message.
	 */
	private function answeredByEngine(callable $answer): JSONResponse|DataDownloadResponse {
		try {
			return $answer();
		} catch (RuntimeException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end answeredByEngine()

	/**
	 * The tier report as JSON, or as a file from the report engine.
	 *
	 * @param string $programmeId The programme UUID.
	 * @param string $format `json` or one of the engine's file formats.
	 *
	 * @return JSONResponse|DataDownloadResponse The tier report.
	 */
	private function tiersResponse(string $programmeId, string $format): JSONResponse|DataDownloadResponse {
		if ($this->isEngineFile(format: $format) === true) {
			return $this->engineFile(query: ['programmeId' => $programmeId, 'from' => null, 'to' => null], format: $format);
		}

		return new JSONResponse(['tiers' => $this->reportingService->getTierReport(programmeId: $programmeId)]);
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
			$this->forecastReader->forecast(programmeId: $programmeId, days: $days)
		);
	}//end expiryForecast()
}//end class
