<?php

/**
 * Pipelinq AnalyticsController.
 *
 * Thin REST controller exposing the cross-module analytics summary
 * (Klantbeeld 360 dashboard) for authenticated users.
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-klantbeeld-360/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use InvalidArgumentException;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AnalyticsServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\Customer360ReportServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for the Klantbeeld 360 cross-module analytics summary plus
 * the dashboard analytics overview/trends/funnels endpoints.
 *
 * @spec openspec/changes/archive/2026-06-14-klantbeeld-360/tasks.md#task-1.2
 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-21-create-analyticscontroller
 */
class AnalyticsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param AnalyticsServiceInterface $analyticsService Analytics summary service.
	 * @param Customer360ReportServiceInterface $customer360 The overview, read from the report engine.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	public function __construct(
		IRequest $request,
		private AnalyticsServiceInterface $analyticsService,
		private Customer360ReportServiceInterface $customer360,
		private CrmPrivilegeCheck $privilege,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/analytics/overview.
	 *
	 * Cross-module KPI snapshot for the unified analytics widget, rendered by
	 * OpenRegister's report engine from the template customer-360. Period
	 * defaults to "month" when omitted. Invalid period -> 400. OpenRegister
	 * outage -> 500 with a static message.
	 *
	 * @return JSONResponse The overview payload, or an error envelope.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-21-create-analyticscontroller
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[NoAdminRequired]
	public function overview(): JSONResponse {
		$period = $this->privilegedPeriod();
		if ($period instanceof JSONResponse) {
			return $period;
		}

		try {
			return new JSONResponse($this->customer360->overview(period: $period));
		} catch (InvalidArgumentException) {
			return new JSONResponse(['message' => 'Invalid period'], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return $this->unavailable(action: 'overview', error: $e);
		}
	}//end overview()

	/**
	 * GET /api/analytics/export.
	 *
	 * The customer-360 report for the chosen period, written by the report engine as csv or pdf.
	 * Period defaults to "month", format to "csv". Invalid period or format -> 400.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or an error envelope.
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	#[NoAdminRequired]
	public function export(): DataDownloadResponse|JSONResponse {
		$period = $this->privilegedPeriod();
		if ($period instanceof JSONResponse) {
			return $period;
		}

		try {
			$format = (string)$this->request->getParam('format', 'csv');
			$file = $this->customer360->export(period: $period, format: $format);
			return new DataDownloadResponse($file['bytes'], $file['filename'], $file['mime']);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return $this->unavailable(action: 'export', error: $e);
		}
	}//end export()

	/**
	 * GET /api/analytics/commercial.
	 *
	 * Commercial KPI snapshot (revenue, won value, win rate, average deal
	 * size, weighted forecast, open pipeline value) for the Commercial
	 * dashboard. Period defaults to "month". Invalid period -> 400.
	 * OpenRegister outage -> 500 with a static message.
	 *
	 * @return JSONResponse The commercial overview payload, or an error envelope.
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md
	 */
	#[NoAdminRequired]
	public function commercial(): JSONResponse {
		$period = $this->privilegedPeriod();
		if ($period instanceof JSONResponse) {
			return $period;
		}

		try {
			$overview = $this->customer360->commercial(period: $period, leadFilter: $this->leadFilter());

			return new JSONResponse(self::withPeriod(overview: $overview, period: $period));
		} catch (InvalidArgumentException) {
			return new JSONResponse(['message' => 'Invalid period'], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return $this->unavailable(action: 'commercial', error: $e);
		}
	}//end commercial()

	/**
	 * GET /api/analytics/trends.
	 *
	 * Time-series data for the unified analytics charts. Unsupported metric
	 * -> 400 with `Unsupported metric`. Invalid period -> 400 with
	 * `Invalid period`. OpenRegister outage -> 500 (static message).
	 *
	 * @return JSONResponse The trend payload, or an error envelope.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-21-create-analyticscontroller
	 */
	#[NoAdminRequired]
	public function trends(): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$metric = (string)$this->request->getParam('metric', '');
		$period = (string)$this->request->getParam('period', AnalyticsServiceInterface::DEFAULT_PERIOD);

		try {
			return new JSONResponse($this->trendPayload(metric: $metric, period: $period));
		} catch (InvalidArgumentException $e) {
			// Map the (static) service exception text onto a controller-owned
			// static label so the response envelope never carries through any
			// value derived from $e->getMessage() — both branches return one of
			// two constant strings.
			$label = 'Unsupported metric';
			if ($e->getMessage() === 'Invalid period') {
				$label = 'Invalid period';
			}

			return new JSONResponse(['message' => $label], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			return $this->unavailable(action: 'trends', error: $e);
		}
	}//end trends()

	/**
	 * The list's `filter` request parameter, or none when it is not a map.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function leadFilter(): array {
		$filter = $this->request->getParam('filter', []);

		if (is_array($filter) === true) {
			return $filter;
		}

		return [];
	}//end leadFilter()

	/**
	 * The overview with its period, and the period before last in the answer.
	 *
	 * @param array<string, mixed> $overview The commercial overview.
	 * @param string               $period   The period asked for.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private static function withPeriod(array $overview, string $period): array {
		$previous = ($overview['previousPeriod'] ?? []);
		unset($overview['previousPeriod']);

		return $overview + ['period' => $period, 'previousPeriod' => $previous];
	}//end withPeriod()

	/**
	 * A trend from the engine when the report template has it, else from the analytics service.
	 *
	 * @param string $metric The trend metric.
	 * @param string $period The period.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function trendPayload(string $metric, string $period): array {
		if (in_array($metric, Customer360ReportServiceInterface::TREND_METRICS, true) === true) {
			return $this->customer360->trend(metric: $metric, period: $period);
		}

		return $this->analyticsService->getTrends(metric: $metric, period: $period);
	}//end trendPayload()

	/**
	 * GET /api/analytics/funnels.
	 *
	 * Lead-to-close and request-to-resolved funnel counts.
	 *
	 * @return JSONResponse The funnel payload, or an error envelope.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard/tasks.md#task-21-create-analyticscontroller
	 */
	#[NoAdminRequired]
	public function funnels(): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse($this->customer360->funnels());
		} catch (\Throwable $e) {
			return $this->unavailable(action: 'funnels', error: $e);
		}
	}//end funnels()

	/**
	 * The 401/403 for a caller who may not see analytics, or null.
	 *
	 * These endpoints take NO object selector — they aggregate across the
	 * whole instance and never pass a user to the service, so there is no
	 * object to own and nothing to scope. The question is therefore not
	 * "may this caller see THIS record" but "may this caller see
	 * company-wide CRM analytics at all", which is exactly what
	 * ObjectOwnerAccessPolicy::isPrivileged answers. Admins bypass.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function refusal(): ?JSONResponse {
		return $this->privilege->refusalWith(['message' => 'Unauthorized'], ['message' => 'Forbidden']);
	}//end refusal()

	/**
	 * The requested period for a caller who may see analytics, or the refusal.
	 *
	 * @return string|JSONResponse
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function privilegedPeriod(): string|JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		return (string)$this->request->getParam('period', AnalyticsServiceInterface::DEFAULT_PERIOD);
	}//end privilegedPeriod()

	/**
	 * Log a failed read and answer with the static 500.
	 *
	 * @param string     $action The failed endpoint, for the log.
	 * @param \Throwable $error  The failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/customer-360-template/specs/dashboard/spec.md#requirement-the-customer-360-analytics-are-an-engine-report-template
	 */
	private function unavailable(string $action, \Throwable $error): JSONResponse {
		$this->logger->warning(
			message: '[AnalyticsController] ' . $action . ' failed',
			context: ['error' => $error->getMessage()]
		);
		return new JSONResponse(['message' => 'Analytics unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end unavailable()
}//end class
