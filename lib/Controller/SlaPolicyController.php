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

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Sla\SlaPolicyChange;
use OCA\Pipelinq\Service\Sla\SlaPolicyHistory;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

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
	#[AuthorizedAdminSetting(AppIdentity::APP_ID)]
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

		try {
			$objectService = $this->container->get(ObjectService::class);
			$saved = $objectService->saveObject(
				object: $this->withHistory(payload: $payload, before: []),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			$this->auditLog(change: new SlaPolicyChange(payload: $payload, register: $register, schema: $schema), existing: null);
			return new JSONResponse($this->serialise(saved: $saved));
		} catch (Throwable $e) {
			$this->logger->error(
				'SlaPolicyController: create failed',
				['error' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'saveFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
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
	#[AuthorizedAdminSetting(AppIdentity::APP_ID)]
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

	/**
	 * Save the policy under its id, audit the change and answer with the saved policy.
	 *
	 * @param SlaPolicyChange $change The update, with its policy id.
	 *
	 * @return JSONResponse The saved policy, or a saveFailed error.
	 */
	private function savePolicy(SlaPolicyChange $change): JSONResponse {
		try {
			$objectService = $this->container->get(ObjectService::class);
			$existing = $this->findExistingPolicy(objectService: $objectService, change: $change);

			$saved = $objectService->saveObject(
				object: $this->withHistory(payload: $change->payload, before: ($this->policyData(existing: $existing) ?? [])),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $change->register, schema: $change->schema), uuid: $change->id)
			);
			$this->auditLog(change: $change, existing: $existing);
			return new JSONResponse($this->serialise(saved: $saved));
		} catch (Throwable $e) {
			$this->logger->error(
				'SlaPolicyController: update failed',
				['error' => $e->getMessage(), 'id' => $change->id]
			);
			return new JSONResponse(['error' => 'saveFailed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end savePolicy()

	/**
	 * The existing policy, or null (logged at debug) when it does not exist yet.
	 *
	 * @param ObjectService   $objectService The OpenRegister ObjectService.
	 * @param SlaPolicyChange $change        The update, with its policy id.
	 *
	 * @return mixed The existing policy, or null.
	 */
	private function findExistingPolicy(ObjectService $objectService, SlaPolicyChange $change) {
		$existing = null;
		try {
			$existing = $objectService->find(
				id: $change->id,
				options: new ObjectFindOptions(register: $change->register, schema: $change->schema)
			);
		} catch (Throwable $e) {
			$this->logger->debug(
				'SlaPolicyController: existing policy not found, treating as create',
				['id' => $change->id]
			);
		}

		return $existing;
	}//end findExistingPolicy()

	/**
	 * Record a policy change with actor + timestamp + diff.
	 *
	 * Implementation detail: writes a `slaBreachEvent`-style audit row?
	 * — no, we use the engine's existing logging channel (PSR logger) to
	 * keep the audit visible without introducing a second schema.
	 *
	 * @param SlaPolicyChange $change   The change: operation, submitted payload and justification.
	 * @param mixed           $existing Previous object (or null).
	 *
	 * @return void
	 */
	private function auditLog(SlaPolicyChange $change, $existing): void {
		$actor = $this->userSession->getUser();
		$actorId = 'system';
		if ($actor !== null) {
			$actorId = $actor->getUID();
		}

		$context = $change->auditContext(actorId: $actorId, before: $this->policyData(existing: $existing));
		$this->logger->info('SlaPolicyController: policy audited', $context);
	}//end auditLog()

	/**
	 * The stored policy's data, or null when there is none.
	 *
	 * @param mixed $existing The stored policy object (or null).
	 *
	 * @return array<string, mixed>|null The policy data.
	 */
	private function policyData($existing): array|null {
		if ($existing === null) {
			return null;
		}

		$before = (array)$existing;
		if (method_exists($existing, 'getObject') === true) {
			$before = (array)$existing->getObject();
		}

		return $before;
	}//end policyData()

	/**
	 * The payload to store: the submitted policy with the stored history plus
	 * one entry for this save; a history the client sent is ignored.
	 *
	 * @param array<string, mixed> $payload The submitted policy.
	 * @param array<string, mixed> $before  The stored policy, or [] for a new one.
	 *
	 * @return array<string, mixed> The policy to save.
	 *
	 * @spec openspec/changes/sla-policy-admin/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
	 */
	private function withHistory(array $payload, array $before): array {
		unset($payload['history']);

		$actorId = 'system';
		$actorName = 'system';
		$actor = $this->userSession->getUser();
		if ($actor !== null) {
			$actorId = $actor->getUID();
			$actorName = $actor->getDisplayName();
		}

		$payload['history'] = SlaPolicyHistory::append(
			before: $before,
			after: $payload,
			at: (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			actor: $actorId,
			actorName: $actorName,
			justification: (string)($payload['justification'] ?? ''),
		);

		return $payload;
	}//end withHistory()

	/**
	 * Normalise an OR result to an array for JSON serialisation.
	 *
	 * @param mixed $saved Raw OR result.
	 *
	 * @return array<string, mixed> Serialised object.
	 */
	private function serialise($saved): array {
		if (is_array($saved) === true) {
			return $saved;
		}

		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			$json = $saved->jsonSerialize();
			if (is_array($json) === true) {
				return $json;
			}

			return [];
		}

		if (is_object($saved) === true && method_exists($saved, 'getObject') === true) {
			$data = $saved->getObject();
			if (method_exists($saved, 'getUuid') === true) {
				$data['id'] = $data['id'] ?? (string)$saved->getUuid();
			}

			return $data;
		}

		return [];
	}//end serialise()
}//end class
