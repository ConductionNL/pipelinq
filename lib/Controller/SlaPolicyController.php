<?php

/**
 * Pipelinq SlaPolicyController.
 *
 * Thin REST controller for SLA policy CRUD. Wraps the underlying
 * OpenRegister ObjectService write paths with two policy-specific
 * concerns:
 *   - justification is required on every create / update (REQ-009)
 *   - changes are logged with actor + timestamp + before/after diff
 *     (REQ-009 audit trail)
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Sla\SlaPolicyChange;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Admin-only controller for SLA policy CRUD with justification gate.
 *
 * Routes:
 *   - POST  /api/sla/policies     create policy (justification required)
 *   - PUT   /api/sla/policies/{id} update policy (justification required)
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-attainment-reporting
 */
class SlaPolicyController extends Controller {
	use \OCA\Pipelinq\Service\Support\SlaPolicyStore;
	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param ContainerInterface $container DI container (OR ObjectService).
	 * @param IAppConfig $appConfig App config.
	 * @param IUserSession $userSession Active session.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		IRequest $request,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/sla/policies.
	 *
	 * @return JSONResponse Saved policy or error.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(): JSONResponse {
		$payload = $this->request->getParams();
		unset($payload['_route']);

		$justification = (string)($payload['justification'] ?? '');
		if (trim($justification) === '') {
			return new JSONResponse(
				['error' => 'justificationRequired', 'message' => 'Justification is required to modify SLA policies'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_policy_schema', '');
		if ($register === '' || $schema === '') {
			return new JSONResponse(['error' => 'slaRegisterNotConfigured'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->createPolicy(payload: $payload, register: $register, schema: $schema);
	}//end create()

	/**
	 * PUT /api/sla/policies/{id}.
	 *
	 * @param string $id Policy UUID.
	 *
	 * @return JSONResponse Saved policy or error.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(string $id): JSONResponse {
		$payload = $this->request->getParams();
		unset($payload['_route'], $payload['id']);

		$justification = (string)($payload['justification'] ?? '');
		if (trim($justification) === '') {
			return new JSONResponse(
				['error' => 'justificationRequired', 'message' => 'Justification is required to modify SLA policies'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$target = $this->policyTarget();
		if ($target === null) {
			return new JSONResponse(['error' => 'slaRegisterNotConfigured'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->savePolicy(change: new SlaPolicyChange(payload: $payload, register: $target[0], schema: $target[1], id: $id));
	}//end update()

	/**
	 * The configured SLA register and policy schema, or null when either is missing.
	 *
	 * @return array{0: string, 1: string}|null The register and schema.
	 */
	private function policyTarget(): array|null {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_policy_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$register, $schema];
	}//end policyTarget()

}//end class
