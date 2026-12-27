<?php

/**
 *  Pipelinq billing intake resolution.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use Throwable;

/**
 * Finds the billing intake service and administration and calls the intake.
 * The host class provides its container, app manager, app config, user session and logger.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait ResolvesBillingIntake {

	/**
	 * Call the intake and translate its exceptions into an outcome.
	 *
	 * Returns `['result' => ..., 'batchId' => ...]` on success, otherwise a `failed`, `conflict`
	 * or `unmapped` outcome with the batch id and message.
	 *
	 * @param object $intakeService The shillinq time-intake service.
	 * @param array{payload: array<string, mixed>, clientName: string} $request The intake request body and the client's display name.
	 *
	 * @return array<string, mixed> The intake result or the failure outcome.
	 */
	private function callIntake(object $intakeService, array $request): array {
		$payload = $request['payload'];
		$batchId = $payload['batchId'];
		try {
			$result = $intakeService->ingest(administrationId: $this->resolveAdministrationId(), personId: $this->actingUserId(), body: $payload);
		} catch (\InvalidArgumentException $e) {
			// Malformed payload — a bug on our side, not an admin-fixable
			// data-mapping issue. Idempotent replay makes a blind retry
			// harmless, so it is treated the same as a transport failure.
			return ['status' => 'failed', 'batchId' => $batchId, 'message' => $e->getMessage()];
		} catch (\RuntimeException $e) {
			return $this->runtimeOutcome(message: $e->getMessage(), about: ['batchId' => $batchId, 'clientName' => $request['clientName']]);
		} catch (Throwable $e) {
			return ['status' => 'failed', 'batchId' => $batchId, 'message' => $e->getMessage()];
		}//end try

		return ['result' => $result, 'batchId' => $batchId];
	}//end callIntake()

	/**
	 * Resolve shillinq's time-intake service loosely via the container.
	 *
	 * Never `use`-imports the shillinq class, so this class (and its unit
	 * tests) load cleanly whether or not shillinq is installed.
	 *
	 * @return object|null The intake service, or null when unavailable.
	 */
	private function resolveIntakeService(): ?object {
		try {
			$service = $this->container->get(self::SHILLINQ_INTAKE_SERVICE);
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false || method_exists($service, 'ingest') === false) {
			return null;
		}

		return $service;
	}//end resolveIntakeService()

	/**
	 * Translate an intake runtime error into a `conflict` or `unmapped` outcome.
	 *
	 * @param string $message The exception message.
	 * @param array{batchId: string, clientName: string} $about The deterministic batch id and the client's display name.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function runtimeOutcome(string $message, array $about): array {
		$batchId = $about['batchId'];
		if (str_starts_with($message, 'Conflict:') === true) {
			// 409 — batch in-flight. Entries stay `pending` from the
			// mark-then-act above; retried later, never a new batchId.
			return ['status' => 'conflict', 'batchId' => $batchId, 'message' => $message];
		}

		// 422 — unresolvable organisationRef/rateRef. Terminal-actionable,
		// never blind-retried; entries stay `pending` so a corrected
		// mapping can be re-sent under the same deterministic batchId.
		return [
			'status' => 'unmapped',
			'batchId' => $batchId,
			'message' => sprintf('%s (client: %s)', $message, $about['clientName']),
		];
	}//end runtimeOutcome()

	/**
	 * Resolve the shillinq administration (tenant) id server-side, same as
	 * {@see \OCA\Shillinq\Controller\BillingIntakeController::resolveAdministrationId()}
	 * — never client-supplied.
	 *
	 * @return string The resolved administration id, or `default` when
	 *                shillinq's context service is unavailable.
	 */
	private function resolveAdministrationId(): string {
		try {
			$contextService = $this->container->get(self::SHILLINQ_ADMINISTRATION_CONTEXT_SERVICE);
			if (is_object($contextService) === true && method_exists($contextService, 'buildContext') === true) {
				$context = $contextService->buildContext();
				$candidate = (string)($context['activeAdministrationId'] ?? '');
				if ($candidate !== '') {
					return $candidate;
				}
			}
		} catch (Throwable $e) {
			// Fall through to the default below.
		}

		return 'default';
	}//end resolveAdministrationId()

	/**
	 * Resolve the OpenRegister ObjectService loosely.
	 *
	 * @return object|null The service, or null when unavailable.
	 */
	private function objectService(): ?object {
		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end objectService()

	/**
	 * The acting user's UID (empty when there is no session — e.g. CLI/job
	 * context, where the manual-send codepath is never invoked).
	 *
	 * @return string The acting user UID.
	 */
	private function actingUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end actingUserId()
}//end trait
