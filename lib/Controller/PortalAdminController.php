<?php

/**
 * Pipelinq PortalAdminController.
 *
 * Tenant administration for Nextcloud admins (DPO workflow): save tenant config
 * with WCAG AA contrast validation, list a tenant's portal accounts, and read
 * the full tenant audit trail. These endpoints carry no `@PublicPage` /
 * `@NoAdminRequired` annotation, so Nextcloud's SecurityMiddleware enforces
 * admin-only access by default; the controller additionally asserts admin in the
 * body as defence in depth. They are NOT part of the public portal auth domain
 * (ADR-005, REQ-002 / REQ-010).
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
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PortalAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalObjectRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalServiceAccount;
use OCA\Pipelinq\Service\Support\PortalTenantDefaults;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Admin/DPO tenant management endpoints (Nextcloud admin only).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Aggregates the tenant, audit and
 *  account stores plus the admin gate this management surface needs.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalAdminController extends Controller {
	/**
	 * How many audit events the all-tenant overview answers by default.
	 *
	 * @var int
	 */
	private const RECENT_EVENT_LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param PortalTenantServiceInterface $tenant The tenant service.
	 * @param PortalAuditServiceInterface $audit The audit service.
	 * @param PortalObjectRepositoryInterface $repository The portal object repository.
	 * @param IUserSession $userSession The user session.
	 * @param IGroupManager $groupManager The group manager.
	 * @param LoggerInterface $logger The logger.
	 * @param PortalServiceAccount $serviceAccount The account portal writes run as.
	 */
	public function __construct(
		IRequest $request,
		private PortalTenantServiceInterface $tenant,
		private PortalAuditServiceInterface $audit,
		private PortalObjectRepositoryInterface $repository,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private LoggerInterface $logger,
		private PortalServiceAccount $serviceAccount,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Read the full tenant config for the admin screen (stored record or defaults).
	 *
	 * @auth admin-only Returns admin-only tenant fields (MFA, widget origins, domains); the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse `{config, configured}`, or an error.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function getConfig(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				return [$this->tenant->getAdminConfig(tenantId: $this->tenantId()), Http::STATUS_OK];
			}
		);
	}//end getConfig()

	/**
	 * Save tenant config (contrast-validated).
	 *
	 * @auth admin-only Writes tenant-wide portal configuration; the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse The saved config, or an error.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function saveConfig(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				$tenantId = $this->tenantId();
				$config = $this->request->getParam('config', []);
				if (is_array($config) === false) {
					return [['errorCode' => 'badRequest', 'message' => 'Ongeldige configuratie.'], Http::STATUS_BAD_REQUEST];
				}

				$saved = $this->tenant->saveConfig($tenantId, $config);
				return [$saved, Http::STATUS_OK];
			}
		);
	}//end saveConfig()

	/**
	 * List all portal accounts for a tenant (no secrets).
	 *
	 * @auth admin-only Enumerates every portal account on the tenant; the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse The accounts.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function accounts(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				$accounts = $this->repository->findAll('crmPortalAccount', ['tenantId' => $this->tenantId()]);
				$safe = array_map(
					static fn (array $account): array => [
						'id' => ($account['@self']['id'] ?? $account['id'] ?? null),
						'email' => ($account['email'] ?? null),
						'displayName' => ($account['displayName'] ?? null),
						'accountType' => ($account['accountType'] ?? null),
						'status' => ($account['status'] ?? null),
						'lastLoginAt' => ($account['lastLoginAt'] ?? null),
					],
					$accounts
				);
				return [['accounts' => $safe], Http::STATUS_OK];
			}
		);
	}//end accounts()

	/**
	 * List all audit events for a tenant (DPO).
	 *
	 * @auth admin-only Returns the tenant-wide audit trail used for DPO reporting; the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse The events.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function auditEvents(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				if ((string)$this->request->getParam('all', '') === '1') {
					$limit = (int)$this->request->getParam('limit', self::RECENT_EVENT_LIMIT);
					return [$this->audit->getRecent(limit: $limit), Http::STATUS_OK];
				}

				return [['events' => $this->audit->getForTenant(tenantId: $this->tenantId())], Http::STATUS_OK];
			}
		);
	}//end auditEvents()

	/**
	 * Every stored portal tenant, for the admin overview.
	 *
	 * @auth admin-only Lists every portal's admin config (domains, status); the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse `{tenants}`, or an error.
		 * @spec openspec/changes/archive/2026-11-29-portal-tenants-on-one-admin-tab/specs/customer-portal/spec.md#requirement-the-admin-tab-lists-every-portal-tenant
	 */
	public function tenants(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				return [['tenants' => $this->tenant->listConfigs()], Http::STATUS_OK];
			}
		);
	}//end tenants()

	/**
	 * The tenant id from the request (admin endpoints may target any tenant).
	 *
	 * @return string The tenant id.
	 */
	private function tenantId(): string {
		$value = $this->request->getParam('tenantId', PortalTenantDefaults::DEFAULT_TENANT);
		if (is_string($value) === true && trim($value) !== '') {
			return trim($value);
		}

		return PortalTenantDefaults::DEFAULT_TENANT;
	}//end tenantId()

	/**
	 * Which account portal writes run as, and whether it can be used.
	 *
	 * @auth admin-only Names the account every portal write runs as; the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse `{userId, usable, reason, group}`.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function getServiceAccount(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				return [$this->serviceAccountBody(status: $this->serviceAccount->status()), Http::STATUS_OK];
			}
		);
	}//end getServiceAccount()

	/**
	 * Pick the account portal writes run as. It must exist and be enabled; it
	 * joins the portal service group.
	 *
	 * @auth admin-only Chooses the identity every portal write runs as; the body additionally enforces it through adminGuarded().
	 *
	 * @return JSONResponse The new status, or 400 when the account cannot be used.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function saveServiceAccount(): JSONResponse {
		return $this->adminGuarded(
			handler: function (): array {
				try {
					$status = $this->serviceAccount->assign(userId: (string)$this->request->getParam('userId', ''));
				} catch (\InvalidArgumentException $e) {
					return [['errorCode' => 'badRequest', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST];
				}

				return [$this->serviceAccountBody(status: $status), Http::STATUS_OK];
			}
		);
	}//end saveServiceAccount()

	/**
	 * The service account status with the group it must be in.
	 *
	 * @param array{userId: string, usable: bool, reason: string|null} $status The status.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function serviceAccountBody(array $status): array {
		return array_merge($status, ['group' => PortalServiceAccount::GROUP]);
	}//end serviceAccountBody()

	/**
	 * Run a handler behind an explicit admin assertion, mapping errors safely.
	 *
	 * @param callable $handler The action body returning [body, status].
	 *
	 * @return JSONResponse The response.
	 */
	private function adminGuarded(callable $handler): JSONResponse {
		try {
			$this->assertAdmin();
			[$body, $status] = $handler();
			return new JSONResponse($body, $status);
		} catch (PortalException $e) {
			return new JSONResponse($e->toBody(), $e->getStatus());
		} catch (\Throwable $e) {
			$this->logger->error('Pipelinq portal admin: unhandled error', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				['errorCode' => 'serverError', 'message' => 'Er is een fout opgetreden.'],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}
	}//end adminGuarded()

	/**
	 * Assert the current Nextcloud user is an admin.
	 *
	 * @return void
	 *
	 * @throws PortalException When not an admin.
	 */
	private function assertAdmin(): void {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groupManager->isAdmin($user->getUID()) === false) {
			throw new PortalException(status: Http::STATUS_FORBIDDEN, errorCode: 'forbidden', message: 'Geen toegang.');
		}
	}//end assertAdmin()
}//end class
