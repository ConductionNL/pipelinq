<?php

/**
 * Pipelinq BlastController.
 *
 * REST surface for the marketing-segmentation-and-blast chain's Blast
 * entity. Exposes CRUD + lifecycle endpoints (send / cancel) and the
 * BlastDelivery sub-list, all delegated to BlastService (member 04) so
 * the controller stays thin. `createdBy` is ALWAYS sourced from
 * IUserSession — request bodies are not trusted for identity (ADR-005).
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
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AttributionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastPerformanceOverviewInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\CampaignPerformanceServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST controller for Blast entities.
 *
 * Every endpoint declares NoAdminRequired — Blasts are operator content,
 * not admin settings — and resolves the acting user via IUserSession so
 * the `createdBy` field is always server-authoritative.
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
 */
class BlastController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param BlastServiceInterface $blastService Blast orchestration service.
	 * @param AttributionServiceInterface $attributionService Attribution roll-up service (member 04).
	 * @param IUserSession $userSession Current user session.
	 * @param ObjectOwnerAccessPolicy $policy Per-object owner access policy.
	 * @param CampaignPerformanceServiceInterface $performanceService Mailbox plus site numbers per blast (marketing-campaign-attribution).
	 * @param BlastPerformanceOverviewInterface $performanceOverview The Blast performance page in one read.
	 */
	public function __construct(
		IRequest $request,
		private readonly BlastServiceInterface $blastService,
		private readonly AttributionServiceInterface $attributionService,
		private readonly IUserSession $userSession,
		private readonly ObjectOwnerAccessPolicy $policy,
		private readonly CampaignPerformanceServiceInterface $performanceService,
		private readonly BlastPerformanceOverviewInterface $performanceOverview,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/blasts — paginated list, optionally filtered by status.
	 *
	 * @param string|null $status Status filter (draft/scheduled/sending/sent/...).
	 * @param int $page 1-based page number.
	 * @param int $limit Page size.
	 *
	 * @return JSONResponse `{data[], pagination}`.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function index(?string $status = null, int $page = 1, int $limit = 20): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$envelope = $this->blastService->listBlasts(status: $status, page: $page, limit: $limit);
		return new JSONResponse($envelope);
	}//end index()

	/**
	 * POST /api/blasts — create a draft Blast.
	 *
	 * @return JSONResponse 201 with the new Blast, 400 on invalid input.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$user = $this->crmGate()->requirePrivilegedUserId();
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$payload = $this->collectBlastBody();
		$result = $this->blastService->createDraftBlast(payload: $payload, createdByUid: $user);
		return $this->renderCreate(result: $result);
	}//end create()

	/**
	 * GET /api/blasts/:id — fetch one Blast.
	 *
	 * @param string $id Blast UUID or slug.
	 *
	 * @return JSONResponse 200 with the Blast or 404 generic.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $id): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$blast = $this->blastService->getBlastById(blastId: $id);
		if ($blast === null) {
			return $this->notFound();
		}

		return new JSONResponse($blast);
	}//end show()

	/**
	 * PATCH /api/blasts/:id — rename a Blast (name field only).
	 *
	 * @param string $id Blast UUID or slug.
	 *
	 * @return JSONResponse 200 with the patched Blast, 400/404 on failure.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$name = trim((string)$this->request->getParam('name', ''));
		if ($name === '') {
			return new JSONResponse(['error' => 'Invalid name'], Http::STATUS_BAD_REQUEST);
		}

		$blast = $this->blastService->patchBlastName(blastId: $id, name: $name);
		if ($blast === null) {
			return $this->notFound();
		}

		return new JSONResponse($blast);
	}//end update()

	/**
	 * POST /api/blasts/:id/send — queue + transition the Blast.
	 *
	 * @param string $id Blast UUID or slug.
	 *
	 * @return JSONResponse 200 with the send-summary envelope, 404 for an unknown blast.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function send(string $id): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$summary = $this->blastService->sendBlast(blastId: $id);
		return $this->summaryResponse(summary: $summary);
	}//end send()

	/**
	 * POST /api/blasts/:id/cancel — abort a queued/scheduled Blast.
	 *
	 * @param string $id Blast UUID or slug.
	 *
	 * @return JSONResponse 200 with the cancel summary, 404 for an unknown blast.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function cancel(string $id): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$summary = $this->blastService->cancelBlast(blastId: $id);
		return $this->summaryResponse(summary: $summary);
	}//end cancel()

	/**
	 * A send or cancel summary as a response: 404 when the blast does not exist, 200 otherwise.
	 *
	 * @param array<string, mixed> $summary The summary from BlastService.
	 *
	 * @return JSONResponse
	 */
	private function summaryResponse(array $summary): JSONResponse {
		if (($summary['status'] ?? null) === 'not-found') {
			return new JSONResponse($summary, Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($summary);
	}//end summaryResponse()

	/**
	 * GET /api/blasts/:id/deliveries — paginated BlastDelivery rows.
	 *
	 * @param string $id Blast UUID or slug.
	 * @param int $page 1-based page number.
	 * @param int $limit Page size.
	 *
	 * @return JSONResponse `{data[], pagination}` scoped to the supplied Blast.
	 *
	 * @spec openspec/specs/marketing-api/spec.md
	 */
	#[NoAdminRequired]
	public function deliveries(string $id, int $page = 1, int $limit = 20): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$envelope = $this->blastService->listDeliveriesForBlast(blastId: $id, page: $page, limit: $limit);
		return new JSONResponse($envelope);
	}//end deliveries()

	/**
	 * GET /api/blasts/:id/attribution — attributed deal count + summed
	 * value (EUR) for one Blast, surfaced by the Performance Dashboard
	 * Attribution tab (member 08).
	 *
	 * @param string $id Blast UUID or slug.
	 *
	 * @return JSONResponse 200 with `{blastId, dealCount, attributedValue, currency}`, 404 on unknown Blast.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-08-performance-dashboard/tasks.md#performancedashboard-vue-task-3-4-of-giant
	 */
	#[NoAdminRequired]
	public function attribution(string $id): JSONResponse {
		// Authentication is not authorization. Blasts reach customer contact
		// data and send on the organisation's behalf — a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$blast = $this->blastService->getBlastById(blastId: $id);
		if ($blast === null) {
			return $this->notFound();
		}

		$summary = $this->attributionService->getBlastAttributionSummary(blastId: $id);
		return new JSONResponse($summary);
	}//end attribution()

	/**
	 * GET /api/blasts/:id/performance: the blast's opens, clicks and
	 * attributed deals next to the site sessions Portaliq attributed to
	 * its campaign over a window. `connected` is false, with a `reason`,
	 * when no portal is configured or Portaliq is not installed.
	 *
	 * @param string $id Blast UUID or slug.
	 * @param string|null $from Window start `YYYY-MM-DD`; defaults to the blast's send date.
	 * @param string|null $to Window end `YYYY-MM-DD`; defaults to today.
	 *
	 * @return JSONResponse The performance record, or 401/403/404.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-campaign-performance-joins-site-sessions-to-a-blast
	 */
	#[NoAdminRequired]
	public function performance(string $id, ?string $from = null, ?string $to = null): JSONResponse {
		// Same posture as attribution(): blasts are a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		$record = $this->performanceService->forBlast(blastId: $id, from: $from, to: $to);
		if ($record === null) {
			return $this->notFound();
		}

		return new JSONResponse($record);
	}//end performance()

	/**
	 * GET /api/blasts/performance: the Blast performance page in one read.
	 * `overview` has one row per blast sent in the period, `abTests` one row
	 * per A/B pair with its chi-square verdict, and `attribution` the deals
	 * attributed per blast and in total. Only blasts the caller may read count.
	 *
	 * @param string|null $from Period start `YYYY-MM-DD`; open when empty.
	 * @param string|null $to   Period end `YYYY-MM-DD`, inclusive; open when empty.
	 *
	 * @return JSONResponse The overview, or 401/403.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	#[NoAdminRequired]
	public function performanceOverview(?string $from = null, ?string $to = null): JSONResponse {
		// Same posture as performance(): blasts are a CRM capability.
		// Admins bypass via the policy.
		$uid = $this->crmGate()->requirePrivilegedUserId();
		if ($uid instanceof JSONResponse) {
			return $uid;
		}

		return new JSONResponse($this->performanceOverview->forPeriod(from: $from, to: $to));
	}//end performanceOverview()

	/**
	 * Collect a sanitised draft-blast body from the request.
	 *
	 * Any frontend-supplied `createdBy` is dropped here — it's only set
	 * server-side from the IUserSession UID (ADR-005).
	 *
	 * @return array<string, mixed> Sanitised payload.
	 */
	private function collectBlastBody(): array {
		return [
			'name' => (string)$this->request->getParam('name', ''),
			'segmentId' => (string)$this->request->getParam('segmentId', ''),
			'templateId' => (string)$this->request->getParam('templateId', ''),
			'channel' => (string)$this->request->getParam('channel', ''),
			'connectorSourceId' => (string)$this->request->getParam('connectorSourceId', ''),
			'scheduledFor' => (string)$this->request->getParam('scheduledFor', ''),
		];
	}//end collectBlastBody()

	/**
	 * Render the create result as a JSONResponse with the right status.
	 *
	 * @param array{blast?: array<string, mixed>, error?: string} $result Service result.
	 *
	 * @return JSONResponse
	 */
	private function renderCreate(array $result): JSONResponse {
		if (isset($result['error']) === true) {
			return new JSONResponse(['error' => $result['error']], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($result['blast'] ?? null, Http::STATUS_CREATED);
	}//end renderCreate()

	/**
	 * Generic 404 response.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
	}//end notFound()

	/**
	 * The caller check shared by the marketing controllers.
	 *
	 * @return CrmCallerGate The gate.
	 */
	private function crmGate(): CrmCallerGate {
		return new CrmCallerGate(userSession: $this->userSession, policy: $this->policy);
	}//end crmGate()
}//end class
