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
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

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
	 * @param IRequest                          $request     The request.
	 * @param BlastPerformanceOverviewInterface $overview    The Blast performance page in one read.
	 * @param IUserSession                      $userSession Current user session.
	 * @param ObjectOwnerAccessPolicy           $policy      Per-object owner access policy.
	 */
	public function __construct(
		IRequest $request,
		private readonly BlastPerformanceOverviewInterface $overview,
		private readonly IUserSession $userSession,
		private readonly ObjectOwnerAccessPolicy $policy,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/blasts/performance: `overview` has one row per blast sent in
	 * the period, `abTests` one row per A/B pair with its chi-square verdict,
	 * and `attribution` the deals attributed per blast and in total. Only
	 * blasts the caller may read count.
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
		$gate = new CrmCallerGate(userSession: $this->userSession, policy: $this->policy);
		$uid  = $gate->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		return new JSONResponse($this->overview->forPeriod(from: $from, to: $to));
	}//end overview()
}//end class
