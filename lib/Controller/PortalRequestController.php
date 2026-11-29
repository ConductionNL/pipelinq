<?php

/**
 * Pipelinq PortalRequestController.
 *
 * The customer request surface: list own requests, read one request's
 * customer-safe detail (internal notes stripped), submit a new request, and add
 * a reply that unpauses an awaiting-customer request. Identity always comes from
 * the bearer token; the request service enforces per-customer scoping, the
 * customer-exposed category check, the 25 MB attachment limit and the 5/hour
 * submission rate limit (ADR-005, REQ-004 / REQ-006).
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
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-006
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Portal request list/submit/reply endpoints.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-005
 */
class PortalRequestController extends PortalApiController {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param PortalRequestGuardInterface $guard The portal guard.
	 * @param LoggerInterface $logger The logger.
	 * @param PortalRequestServiceInterface $requests The request service.
	 * @param PortalTenantServiceInterface $tenant The tenant service.
	 * @param PortalRequestAttachmentsInterface $attachments Stores a client's file on their request.
	 */
	public function __construct(
		IRequest $request,
		PortalRequestGuardInterface $guard,
		LoggerInterface $logger,
		private PortalRequestServiceInterface $requests,
		private PortalTenantServiceInterface $tenant,
		private PortalRequestAttachmentsInterface $attachments,
	) {
		parent::__construct(request: $request, guard: $guard, logger: $logger);
	}//end __construct()

	/**
	 * The categories a client may file a request under.
	 *
	 * @return JSONResponse `{categories: [{key, name, description}]}`.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	public function categories(): JSONResponse {
		return $this->guarded(
			handler: function (): array {
				$this->requireSession();
				return [['categories' => $this->requests->openCategories()], Http::STATUS_OK];
			}
		);
	}//end categories()

	/**
	 * List the customer's requests.
	 *
	 * @return JSONResponse The paginated requests.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	public function index(): JSONResponse {
		return $this->guarded(
			handler: function (): array {
				$ctx = $this->requireSession();
				$page = $this->requests->getForAccount(
					$ctx['account'],
					$this->intParam(name: 'page', default: 1),
					$this->intParam(name: 'perPage', default: 10)
				);
				return [$page, Http::STATUS_OK];
			}
		);
	}//end index()

	/**
	 * Get one request's customer-safe detail.
	 *
	 * @param string $id The request id.
	 *
	 * @return JSONResponse The detail, or 404.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $id): JSONResponse {
		return $this->guarded(
			handler: function () use ($id): array {
				$ctx = $this->requireSession();
				$expose = ($this->tenant->getConfig($ctx['tenantId'])['exposeAssigneeName'] ?? false) === true;
				$detail = $this->requests->getDetailForAccount(account: $ctx['account'], requestId: $id, exposeAssigneeName: $expose);
				if ($detail === null) {
					return [['errorCode' => 'notFound', 'message' => 'Niet gevonden.'], Http::STATUS_NOT_FOUND];
				}

				return [$detail, Http::STATUS_OK];
			}
		);
	}//end show()

	/**
	 * Submit a new request.
	 *
	 * @return JSONResponse The created request summary + ETA.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	public function create(): JSONResponse {
		return $this->guarded(
			handler: function (): array {
				$ctx = $this->requireSession();
				$attachments = $this->request->getParam('attachments', []);
				if (is_array($attachments) === false) {
					$attachments = [];
				}

				$result = $this->requests->submit(
					account: $ctx['account'],
					tenantId: $ctx['tenantId'],
					subject: $this->strParam(name: 'subject'),
					body: $this->strParam(name: 'body'),
					attachments: $attachments,
					categoryId: $this->strParam(name: 'categoryId')
				);
				return [$result, Http::STATUS_CREATED];
			}
		);
	}//end create()

	/**
	 * Add a customer reply to a request.
	 *
	 * @param string $id The request id.
	 *
	 * @return JSONResponse The updated detail.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	public function reply(string $id): JSONResponse {
		return $this->guarded(
			handler: function () use ($id): array {
				$ctx = $this->requireSession();
				$detail = $this->requests->addReply(
					account: $ctx['account'],
					tenantId: $ctx['tenantId'],
					requestId: $id,
					message: $this->strParam(name: 'message')
				);
				return [$detail, Http::STATUS_OK];
			}
		);
	}//end reply()

	/**
	 * Attach one file (multipart field `file`) to a request of the client's own.
	 *
	 * @param string $id The request id.
	 *
	 * @return JSONResponse `{id, name, size, attachmentCount}`, 201.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	public function attach(string $id): JSONResponse {
		return $this->guarded(
			handler: function () use ($id): array {
				$ctx = $this->requireSession();
				$upload = $this->request->getUploadedFile('file');
				if (is_array($upload) === false) {
					$upload = [];
				}

				$stored = $this->attachments->attach(account: $ctx['account'], requestId: $id, upload: $upload);
				return [$stored, Http::STATUS_CREATED];
			}
		);
	}//end attach()
}//end class
