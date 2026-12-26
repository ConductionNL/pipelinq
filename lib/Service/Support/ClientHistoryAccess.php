<?php

/**
 * Pipelinq ClientHistoryAccess.
 *
 * Decides whether the caller may read a client's history.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\RegisterSchema;
use OCP\AppFramework\Http;
use Throwable;

/**
 * Decides whether the caller may read a client's history.
 *
 * The host class provides a `$registerResolver` property that finds the configured register.
 *
 * @property-read \OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface $registerResolver
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ClientHistoryAccess {

	/**
	 * Whether the caller may read the client: 200, 403, 404 or 500.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return int The HTTP status the access maps to.
	 */
	private function clientAccess(string $clientId): int {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '' || $clientId === '') {
			return Http::STATUS_INTERNAL_SERVER_ERROR;
		}

		return $this->accessFor(clientId: $clientId, location: new RegisterSchema(register: $register, schema: $schema));
	}//end clientAccess()

	/**
	 * Read the client with RBAC on and map the outcome to an HTTP status.
	 *
	 * @param string         $clientId The client's id.
	 * @param RegisterSchema $location The register and client schema ids.
	 *
	 * @return int The HTTP status the access maps to.
	 */
	private function accessFor(string $clientId, RegisterSchema $location): int {
		try {
			$object = $this->objectService->find(
				id: $clientId,
				options: new ObjectFindOptions(register: $location->register, schema: $location->schema)
			);
		} catch (NotAuthorizedException) {
			return Http::STATUS_FORBIDDEN;
		} catch (Throwable $e) {
			return $this->failureStatus(e: $e, clientId: $clientId);
		}

		if ($object === null) {
			return Http::STATUS_NOT_FOUND;
		}

		return Http::STATUS_OK;
	}//end accessFor()

	/**
	 * The status for a failed client read: 404 when it does not exist, else 500 (logged).
	 *
	 * @param Throwable $e The failure.
	 * @param string $clientId The client's id, for the log.
	 *
	 * @return int
	 */
	private function failureStatus(Throwable $e, string $clientId): int {
		if (str_ends_with(get_class($e), '\\DoesNotExistException') === true) {
			return Http::STATUS_NOT_FOUND;
		}

		$this->logger->warning('ClientHistorySummaryController: client read guard failed', ['clientId' => $clientId, 'exception' => $e->getMessage()]);
		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end failureStatus()
}//end trait
