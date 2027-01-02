<?php

/**
 * Pipelinq TimeEntryRecords.
 *
 * Reads clients and writes time entries through OpenRegister, resolved loosely.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The OpenRegister side of a billing handoff: the client lookup and the
 * write-back of a time entry's billing status.
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */
class TimeEntryRecords {
	use CastingPayloadToArray;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config (schema names).
	 * @param ContainerInterface $container The DI container (OpenRegister ObjectService lookup).
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Read every time entry row, or null when the store is unavailable or the read fails.
	 *
	 * @param string $failureMessage The warning logged when the read throws.
	 *
	 * @return array<int, mixed>|null The rows, or null when nothing can be read.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function readRows(string $failureMessage): array|null {
		$objectService = $this->objectService();
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			$rows = $objectService->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema]]);
		} catch (Throwable $e) {
			$this->logger->warning($failureMessage, ['exception' => $e->getMessage()]);
			return null;
		}

		return ($rows ?? []);
	}//end readRows()

	/**
	 * Persist a mutated time entry back to OpenRegister.
	 *
	 * @param array<string, mixed> $entry The mutated time entry data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function persistEntry(array $entry): void {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		$uuid = (string)($entry['id'] ?? '');
		if ($register === '' || $schema === '' || $uuid === '') {
			return;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return;
		}

		try {
			$objectService->saveObject(
				object: $entry,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TimeBillingHandoffService: failed to persist time entry billing status',
				['exception' => $e->getMessage(), 'uuid' => $uuid]
			);
		}//end try
	}//end persistEntry()

	/**
	 * Fetch a client's data by UUID.
	 *
	 * @param string $clientId The client UUID.
	 *
	 * @return array<string, mixed>|null The client data, or null when not found.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md
	 */
	public function fetchClient(string $clientId): ?array {
		$objectService = $this->objectService();
		$options = $this->clientFindOptions();
		if ($clientId === '' || $objectService === null || $options === null) {
			return null;
		}

		$entity = $this->findClientEntity(clientId: $clientId, options: $options);
		if ($entity === null) {
			return null;
		}

		return $this->toArray(object: $entity);
	}//end fetchClient()

	/**
	 * The find options for the configured client register and schema, or null when either is not configured.
	 *
	 * @return ObjectFindOptions|null The options.
	 */
	private function clientFindOptions(): ?ObjectFindOptions {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return new ObjectFindOptions(register: $register, schema: $schema);
	}//end clientFindOptions()

	/**
	 * Find the client object, treating any lookup failure as "not found".
	 *
	 * @param string $clientId The client id
	 * @param object $options  The find options (register and schema)
	 *
	 * @return mixed The entity, or null
	 */
	private function findClientEntity(string $clientId, object $options): mixed {
		try {
			return $this->objectService()?->find(id: $clientId, options: $options);
		} catch (Throwable $e) {
			return null;
		}
	}//end findClientEntity()

	/**
	 * The OpenRegister ObjectService, or null when OpenRegister is not installed.
	 *
	 * @return object|null The service, or null when unavailable.
	 */
	private function objectService(): ?object {
		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable) {
			$service = null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end objectService()
}//end class
