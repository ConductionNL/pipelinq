<?php

/**
 * Pipelinq BlastPerformanceController.
 *
 * The Blast performance page in one read: overview rows, A/B verdicts and
 * attributed deals of the blasts sent in a period.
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
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BlastPerformanceOverviewInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers GET /api/blasts/performance behind the same CRM check as the
 * per-blast performance and attribution reads.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
class BlastPerformanceController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request    The request.
	 * @param BlastPerformanceOverviewInterface $overview   The Blast performance page in one read.
	 * @param CrmCallerGate                     $callerGate The CRM check the marketing controllers share.
	 */
	public function __construct(
		IRequest $request,
		private readonly BlastPerformanceOverviewInterface $overview,
		private readonly CrmCallerGate $callerGate,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/blasts/performance: `overview` has one row per blast sent in
	 * the period, `abTests` one row per A/B pair with its chi-square verdict,
	 * and `attribution` the deals attributed per blast and in total. Only
	 * blasts the caller may read count. The query parameter `days`, how many
	 * days back from today the period starts, stands in for an empty `from`.
	 *
	 * @param string|null $from Period start `YYYY-MM-DD`; open when empty.
	 * @param string|null $to   Period end `YYYY-MM-DD`, inclusive; open when empty.
	 *
	 * @return JSONResponse The overview, or 401/403.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	#[NoAdminRequired]
	public function overview(?string $from=null, ?string $to=null): JSONResponse {
		// Blasts are a CRM capability; admins bypass via the policy.
		$uid = $this->callerGate->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		return new JSONResponse($this->overview->forPeriod(from: $this->periodStart(from: $from), to: $to));
	}//end overview()

	/**
	 * The period start: `from` when given, else `days` back from today, else open.
	 *
	 * @param string|null $from The `from` parameter.
	 *
	 * @return string|null The day `YYYY-MM-DD`, or null when open.
	 *
	 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
	 */
	private function periodStart(?string $from): ?string {
		if ($from !== null && $from !== '') {
			return $from;
		}

		$days = (int)$this->request->getParam('days', 0);
		if ($days > 0) {
			return gmdate('Y-m-d', (time() - ($days * 86400)));
		}

		return $from;
	}//end periodStart()
}//end class
