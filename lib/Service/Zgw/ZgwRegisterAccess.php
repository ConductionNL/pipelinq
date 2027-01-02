<?php

/**
 * Pipelinq ZgwRegisterAccess.
 *
 * Thin facade over OpenRegister's `ObjectService` for the four ZGW bridge
 * schemas (`zgwEndpoint`, `zgwClient`, `nrcAbonnement`, `zgwResourceMapping`).
 *
 * Centralising the OR access lets the rest of the bridge stay decoupled
 * from OR's method names + container lookup; the tests can substitute a
 * trivial in-memory stub by injecting an object with the same shape.
 *
 * OR API references (per the project memory entry "OR ObjectService real API"):
 *   - find($id, $register, $schema)
 *   - findAll($filters, $register, $schema)
 *   - saveObject($object, $extend, $register, $schema, $uuid)
 *
 * Resolution is lazy: the container lookup runs on the first call so the
 * bridge gracefully no-ops when OR is not available (tests / staging
 * without OR installed). Callers MUST handle the empty-result case.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Zgw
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/zgw-api-bridge/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Zgw;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\ZgwRegisterAccessInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * OR ObjectService facade for the four ZGW schemas.
 *
 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
 */
class ZgwRegisterAccess implements ZgwRegisterAccessInterface {
	/**
	 * The pipelinq register slug shared by all four ZGW schemas.
	 */
	public const REGISTER = 'pipelinq';

	public const SCHEMA_CLIENT = 'zgwClient';

	/**
	 * Cached ObjectService instance (or null when OR is unavailable).
	 *
	 * @var object|null
	 */
	private ?object $objectService = null;

	/**
	 * Has resolution been attempted? (separate flag so null is a real cached value)
	 *
	 * @var boolean
	 */
	private bool $resolved = false;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Service container (lazy OR lookup).
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Look up a single object by UUID or slug.
	 *
	 * @param string $schema Schema slug (one of the SCHEMA_* constants).
	 * @param string $id UUID or slug.
	 *
	 * @return array<string, mixed>|null Object data (array form) or null when missing.
	 *
	 * @spec openspec/specs/zgw-api-bridge/spec.md
	 */
	#[Override]
	public function find(string $schema, string $id): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$result = $objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->info('ZGW: find failed', ['schema' => $schema, 'id' => $id, 'err' => $e->getMessage()]);
			return null;
		}

		return $this->toArray(candidate: $result);
	}//end find()

	/**
	 * List objects matching a filter map.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string, mixed> $filters Filter map (passed straight through to OR).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/zgw-api-bridge/spec.md
	 */
	#[Override]
	public function findAll(string $schema, array $filters = []): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$rows = $this->findRows(objectService: $objectService, filters: array_merge($filters, ['register' => self::REGISTER, 'schema' => $schema]));
		if ($rows === null) {
			return [];
		}

		return $this->rowsToArrays(rows: $rows);
	}//end findAll()

	/**
	 * Read the schema's rows merged with the caller's filters; null (logged) when the read fails.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $filters The data-property filters with the register and schema.
	 *
	 * @return array{rows: mixed}|null The raw findAll result.
	 */
	private function findRows(object $objectService, array $filters): array|null {
		try {
			// OpenRegister's ObjectService::findAll() takes a single $config array;
			// register/schema travel INSIDE $config['filters'] (see prepareFindAllConfig()).
			// The old findAll(register:, schema:, filters:) named-argument form no longer
			// exists and threw "Unknown named parameter $register" at runtime. The caller's
			// data-property $filters arrive merged with the register/schema context.
			$rows = $objectService->findAll(config: ['filters' => $filters]);
		} catch (Throwable $e) {
			$this->logger->info('ZGW: findAll failed', ['schema' => $filters['schema'], 'err' => $e->getMessage()]);
			return null;
		}//end try

		return ['rows' => $rows];
	}//end findRows()

	/**
	 * The rows that convert to arrays.
	 *
	 * @param array{rows: mixed} $rows The raw findAll result.
	 *
	 * @return array<int, array<string, mixed>> The rows as arrays.
	 */
	private function rowsToArrays(array $rows): array {
		$out = [];
		$rowList = [];
		if (is_array($rows['rows']) === true) {
			$rowList = $rows['rows'];
		}

		foreach ($rowList as $row) {
			$arr = $this->toArray(candidate: $row);
			if ($arr !== null) {
				$out[] = $arr;
			}
		}

		return $out;
	}//end rowsToArrays()

	/**
	 * Persist (create or update) an object.
	 *
	 * @param string $schema Schema slug.
	 * @param array<string, mixed> $data Object payload (without `@self`).
	 * @param string|null $uuid Existing UUID to update, or null to create.
	 *
	 * @return array<string, mixed>|null Saved object (or null on failure).
	 *
	 * @spec openspec/specs/zgw-api-bridge/spec.md
	 */
	#[Override]
	public function save(string $schema, array $data, ?string $uuid = null): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		// Strip any stray @self envelope; OR expects a flat payload + (register, schema) args.
		if (array_key_exists('@self', $data) === true) {
			unset($data['@self']);
		}

		return $this->saveFlat(objectService: $objectService, schema: $schema, data: $data, uuid: $uuid);
	}//end save()

	/**
	 * Save a flat payload; null (logged) when the save fails.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $data The flat payload.
	 * @param string|null $uuid The object uuid, or null to create.
	 *
	 * @return array<string, mixed>|null The saved object.
	 */
	private function saveFlat(object $objectService, string $schema, array $data, string|null $uuid): array|null {
		try {
			$saved = $objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ZGW: saveObject failed',
				['schema' => $schema, 'uuid' => $uuid, 'err' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(candidate: $saved);
	}//end saveFlat()

	/**
	 * Resolve a `ZgwClient` record for a given `ZgwEndpoint` payload.
	 *
	 * @param array<string, mixed> $endpoint Endpoint payload (must include clientId).
	 *
	 * @return array<string, mixed>|null
	 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
	 */
	public function findClientForEndpoint(array $endpoint): ?array {
		$clientId = (string)($endpoint['clientId'] ?? '');
		if ($clientId === '') {
			return null;
		}

		return $this->find(schema: self::SCHEMA_CLIENT, id: $clientId);
	}//end findClientForEndpoint()

	/**
	 * Resolve the OR ObjectService once and cache it.
	 *
	 * @return object|null
	 */
	private function getObjectService(): ?object {
		if ($this->resolved === true) {
			return $this->objectService;
		}

		$this->resolved = true;
		try {
			$this->objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$this->logger->info('ZGW: OR ObjectService unavailable', ['err' => $e->getMessage()]);
			$this->objectService = null;
		}

		return $this->objectService;
	}//end getObjectService()

	/**
	 * Normalise an OR record to an associative array.
	 *
	 * OR may hand back an entity, an array, or a JSON-able object. We accept
	 * all three and convert to a plain array so the rest of the bridge code
	 * can treat the payload uniformly.
	 *
	 * @param mixed $candidate The OR-returned value.
	 *
	 * @return array<string, mixed>|null
	 */
	private function toArray(mixed $candidate): ?array {
		if (is_array($candidate) === true) {
			return $candidate;
		}

		if (is_object($candidate) === true) {
			return $this->objectToArray(candidate: $candidate);
		}

		return null;
	}//end toArray()

	/**
	 * Convert an object via jsonSerialize(), then toArray(), else a plain cast.
	 *
	 * @param object $candidate The OR-returned object.
	 *
	 * @return array<string, mixed>
	 */
	private function objectToArray(object $candidate): array {
		foreach (['jsonSerialize', 'toArray'] as $method) {
			if (method_exists($candidate, $method) === true) {
				$converted = $candidate->$method();
				if (is_array($converted) === true) {
					return $converted;
				}
			}
		}

		return (array)$candidate;
	}//end objectToArray()
}//end class
