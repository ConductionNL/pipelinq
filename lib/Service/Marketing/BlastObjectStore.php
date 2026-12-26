<?php

/**
 * Pipelinq BlastObjectStore
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Marketing
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Persistence plumbing of BlastService, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\PayloadToArray;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and writes Blast objects through OpenRegister's ObjectService. Log
 * messages keep the `BlastService.` prefix: they are BlastService's own.
 *
 * @spec exclude Persistence plumbing of BlastService, no spec surface of its own.
 */
class BlastObjectStore {
	use PayloadToArray;

	/**
	 * The register slug used when no `register` app config value is set.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param LoggerInterface    $logger    Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The register slug and ObjectService to read or write a schema through, or null when either is missing.
	 *
	 * @param string $schemaSlug Schema slug.
	 *
	 * @return array{0: string, 1: mixed}|null
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function objectTarget(string $schemaSlug): array|null {
		$register = $this->registerSlug();
		if ($register === '' || $schemaSlug === '') {
			return null;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		return [$register, $objectService];
	}//end objectTarget()

	/**
	 * Persist a payload and return the saved row, logging a failed save.
	 *
	 * @param array<string, mixed> $payload    Payload.
	 * @param string               $schemaSlug Schema slug.
	 * @param string|null          $id         Existing object id or null.
	 *
	 * @return array<string, mixed>|null Saved row or null on failure.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function save(array $payload, string $schemaSlug, ?string $id=null): ?array {
		$target = $this->objectTarget(schemaSlug: $schemaSlug);
		if ($target === null) {
			return null;
		}

		[$register, $objectService] = $target;
		try {
			$saved = $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schemaSlug), uuid: $id)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastService.saveObject: save failed',
				['schema' => $schemaSlug, 'exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(value: $saved);
	}//end save()

	/**
	 * Load one object by id and schema slug, logging a miss.
	 *
	 * @param string $id         Object UUID or slug.
	 * @param string $schemaSlug Schema slug.
	 *
	 * @return array<string, mixed>|null Payload or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function load(string $id, string $schemaSlug): ?array {
		$target = $this->objectTarget(schemaSlug: $schemaSlug);
		if ($target === null) {
			return null;
		}

		[$register, $objectService] = $target;
		try {
			$entity = $objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schemaSlug));
		} catch (Throwable $e) {
			$this->logger->info('BlastService.loadOne: not found', ['id' => $id, 'schema' => $schemaSlug, 'exception' => $e->getMessage()]);
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end load()

	/**
	 * Run a findAll and return the rows as arrays, logging a failure.
	 *
	 * @param object               $objectService OpenRegister ObjectService.
	 * @param array<string, mixed> $config        The findAll config.
	 * @param string               $failure       Warning logged when the query fails.
	 * @param array<string, mixed> $logContext    Context of that warning.
	 *
	 * @return array<int, array<string, mixed>> Rows.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function findRows(object $objectService, array $config, string $failure, array $logContext): array {
		try {
			$rows = $objectService->findAll(config: $config);
		} catch (Throwable $e) {
			$this->logger->warning($failure, $logContext + ['exception' => $e->getMessage()]);
			return [];
		}

		$out = [];
		foreach (($rows ?? []) as $row) {
			$out[] = $this->toArray(value: $row);
		}

		return $out;
	}//end findRows()

	/**
	 * The register slug from app config.
	 *
	 * @return string Slug.
	 */
	private function registerSlug(): string {
		$slug = $this->registerResolver->resolve();
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_REGISTER_SLUG;
	}//end registerSlug()

	/**
	 * The OpenRegister ObjectService, or null when OpenRegister is unavailable.
	 *
	 * @return object|null
	 */
	private function objectService(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$this->logger->warning('BlastService.getObjectService: OpenRegister unavailable', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end objectService()
}//end class
