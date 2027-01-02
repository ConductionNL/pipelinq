<?php

/**
 * Pipelinq ListObjectStore.
 *
 * The register-scoped object plumbing the mailing-list services share:
 * resolve the register and the schema, call OpenRegister with the right
 * access flags, normalise whatever comes back to a plain array, and pull the
 * canonical id out of it.
 *
 * It exists for one reason. Every call from this feature runs with
 * `_rbac: false` and `_multitenancy: false`, because the subscribe, confirm,
 * unsubscribe and preference endpoints have no session at all, and a call
 * left on the defaults resolves to Anonymous and returns nothing rather than
 * failing. That is a silent no-op: an empty result looks exactly like a list
 * with no members. Writing the flags in one place is what stops a later
 * method from quietly omitting them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ListObjectStore — register-scoped, session-free object access.
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
 */
class ListObjectStore implements ConfiguredListObjectStoreInterface {
	use PayloadToArray;
	use SavedPayloadId;

	/**
	 * Default register slug, matching the sibling marketing services.
	 *
	 * @var string
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (lazy ObjectService resolve).
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Resolve a schema slug from app config, falling back to a default.
	 *
	 * @param string $configKey App-config key holding an override.
	 * @param string $default The slug the register fragment declares.
	 *
	 * @return string Schema slug.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	#[Override]
	public function schemaSlug(string $configKey, string $default): string {
		$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, $configKey, '');
		if ($slug !== '') {
			return $slug;
		}

		return $default;
	}//end schemaSlug()

	/**
	 * Fetch one object by UUID or slug.
	 *
	 * @param string $schemaSlug The schema to read from.
	 * @param string $id Object UUID or slug.
	 *
	 * @return array<string, mixed>|null The payload, or null when it does not
	 *                                   exist or OpenRegister is unreachable.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	#[Override]
	public function find(string $schemaSlug, string $id): ?array {
		$context = $this->context(schemaSlug: $schemaSlug);
		if ($context === null || $id === '') {
			return null;
		}

		$entity = $this->findEntity(context: $context, id: $id);
		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end find()

	/**
	 * Find one entity, or null when it does not exist or OpenRegister is unreachable.
	 *
	 * @param array<string, mixed> $context The resolved service, register and schema.
	 * @param string               $id      Object UUID or slug.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	private function findEntity(array $context, string $id) {
		try {
			return $this->guarded(
				call: fn () => $context['service']->find(
					id: $id,
					options: new ObjectFindOptions(register: $context['register'], schema: $context['schema']),
					_rbac: $this->rbac(),
					_multitenancy: false
				)
			);
		} catch (Throwable $e) {
			$this->logger->info('ListObjectStore.find: not found', ['schema' => $context['schema'], 'id' => $id, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end findEntity()

	/**
	 * Fetch every object matching a filter set.
	 *
	 * The filters are re-applied in PHP after the query. OpenRegister's
	 * filter DSL ignores a key it does not recognise, and an ignored filter
	 * returns rows that were never asked for while looking exactly like a
	 * correct result.
	 *
	 * @param string $schemaSlug The schema to read from.
	 * @param array<string, string> $filters Field-value pairs.
	 *
	 * @return array<int, array<string, mixed>> Plain payloads.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	#[Override]
	public function findAll(string $schemaSlug, array $filters = []): array {
		$context = $this->context(schemaSlug: $schemaSlug);
		if ($context === null) {
			return [];
		}

		$rows = $this->queryRows(context: $context, filters: $filters);

		return $this->matchingPayloads(rows: $rows, filters: $filters);
	}//end findAll()

	/**
	 * Query the rows for a filter set, or none when the query fails.
	 *
	 * @param array<string, mixed>  $context The resolved service, register and schema.
	 * @param array<string, string> $filters Field-value pairs.
	 *
	 * @return mixed The findAll result.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	private function queryRows(array $context, array $filters) {
		try {
			return $this->guarded(
				call: fn () => $context['service']->findAll(
					config: ['filters' => array_merge($filters, ['register' => $context['register'], 'schema' => $context['schema']])],
					_rbac: $this->rbac(),
					_multitenancy: false,
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ListObjectStore.findAll: query failed',
				['schema' => $context['schema'], 'filters' => array_keys($filters), 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end queryRows()

	/**
	 * The non-empty payloads that match every filter.
	 *
	 * @param mixed $rows The rows found.
	 * @param array<string, string> $filters Field-value pairs.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	private function matchingPayloads($rows, array $filters): array {
		$out = [];
		foreach (($rows ?? []) as $row) {
			$payload = $this->toArray(value: $row);
			if ($payload === [] || $this->matches(payload: $payload, filters: $filters) === false) {
				continue;
			}

			$out[] = $payload;
		}

		return $out;
	}//end matchingPayloads()

	/**
	 * Persist an object, creating it when no id is given.
	 *
	 * @param string $schemaSlug The schema to write to.
	 * @param array<string, mixed> $payload The payload to store.
	 * @param string|null $id Existing id when updating.
	 *
	 * @return array<string, mixed>|null Saved row, or null on failure.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	#[Override]
	public function save(string $schemaSlug, array $payload, ?string $id = null): ?array {
		$context = $this->context(schemaSlug: $schemaSlug);
		if ($context === null) {
			return null;
		}

		$saved = $this->writeEntity(target: $context + ['id' => $id], payload: $payload);
		if ($saved === []) {
			return null;
		}

		return $this->toArray(value: $saved[0]);
	}//end save()

	/**
	 * Write an object, creating it when the id is null or empty.
	 *
	 * @param array<string, mixed> $target  The resolved service, register and schema, and the existing `id` when updating.
	 * @param array<string, mixed> $payload The payload to store.
	 *
	 * @return array<int, mixed> The saved object as a one-element list, or an empty list when the write fails.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	private function writeEntity(array $target, array $payload): array {
		try {
			return [$this->guarded(
				call: fn () => $target['service']->saveObject(
					object: $payload,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
						uuid: $this->uuidOrNull(id: $target['id'])
					),
					_rbac: $this->rbac(),
					_multitenancy: false
				)
			)];
		} catch (Throwable $e) {
			$this->logger->warning(
				'ListObjectStore.save: write failed',
				['schema' => $target['schema'], 'id' => $target['id'], 'exception' => $e->getMessage()]
			);
			return [];
		}
	}//end writeEntity()

	/**
	 * The id to write under: null for an empty id.
	 *
	 * @param string|null $id Existing id when updating.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	private function uuidOrNull(string|null $id): string|null {
		$uuid = $id;
		if ($uuid === '') {
			$uuid = null;
		}

		return $uuid;
	}//end uuidOrNull()

	/**
	 * Delete one object.
	 *
	 * @param string $schemaSlug The schema the object belongs to.
	 * @param string $id Object UUID.
	 *
	 * @return boolean True when the object was deleted.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	#[Override]
	public function delete(string $schemaSlug, string $id): bool {
		$context = $this->context(schemaSlug: $schemaSlug);
		if ($context === null || $id === '') {
			return false;
		}

		try {
			return (bool)$this->guarded(
				call: fn () => $context['service']->deleteObject(
					new ObjectDeletion(
						uuid: $id,
						target: new ObjectFindTarget(register: $context['register'], schema: $context['schema'])
					),
					_rbac: $this->rbac(),
					_multitenancy: false
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ListObjectStore.delete: delete failed',
				['schema' => $schemaSlug, 'id' => $id, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end delete()

	/**
	 * Extract the canonical id from an entity payload.
	 *
	 * @param array<string, mixed>|null $payload Entity payload.
	 *
	 * @return string Identifier, or an empty string.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	#[Override]
	public function idOf(?array $payload): string {
		if ($payload === null) {
			return '';
		}

		return $this->extractId(payload: $payload);
	}//end idOf()

	/**
	 * Whether OpenRegister checks access on this store's calls.
	 *
	 * Off here: the session-free mailing-list endpoints have no user to check.
	 * A store that runs as an account overrides it.
	 *
	 * @return bool The `_rbac` flag every call passes.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
	 */
	protected function rbac(): bool {
		return false;
	}//end rbac()

	/**
	 * Run one OpenRegister call. Here as is; a store that runs as an account
	 * overrides it to switch the active user around the call.
	 *
	 * @param callable $call The OpenRegister call.
	 *
	 * @return mixed What the call returns.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
	 */
	protected function guarded(callable $call): mixed {
		return $call();
	}//end guarded()

	/**
	 * Resolve the register, the schema and the ObjectService for one call.
	 *
	 * @param string $schemaSlug The schema to act on.
	 *
	 * @return array{register: string, schema: string, service: object}|null
	 *         Null when anything needed is missing.
	 */
	private function context(string $schemaSlug): ?array {
		if ($schemaSlug === '') {
			return null;
		}

		$register = $this->registerResolver->resolve();
		if ($register === '') {
			$register = self::DEFAULT_REGISTER_SLUG;
		}

		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$this->logger->warning(
				'ListObjectStore.context: OpenRegister unavailable',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return ['register' => $register, 'schema' => $schemaSlug, 'service' => $service];
	}//end context()

	/**
	 * Re-check a row against the filters that were asked for.
	 *
	 * @param array<string, mixed> $payload The row.
	 * @param array<string, string> $filters Field-value pairs.
	 *
	 * @return bool True when every filter matches.
	 */
	private function matches(array $payload, array $filters): bool {
		foreach ($filters as $field => $value) {
			if ((string)($payload[$field] ?? '') !== (string)$value) {
				return false;
			}
		}

		return true;
	}//end matches()
}//end class
