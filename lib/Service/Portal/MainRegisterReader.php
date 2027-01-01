<?php

/**
 * Pipelinq MainRegisterReader.
 *
 * Read-only access to the *main* pipelinq register (invoices/POS transactions,
 * requests, clients, contacts) for the portal's cross-domain read facades. The
 * portal never writes business data here except a portal-submitted request; all
 * reads inject the resolved register + schema and are filtered server-side by
 * the customer's own contact/client ids, so a portal user can never read an
 * object that is not theirs (ADR-005, ADR-022 — real OR API only).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\RowsOrEmpty;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads objects from the main pipelinq register.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Minimal collaborator set
 *  (OR container, app config, logger) a register reader needs.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class MainRegisterReader implements MainRegisterReaderInterface {
	use CastingPayloadToArray;
	use RowsOrEmpty;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether a given main-register schema is configured on this instance.
	 *
	 * @param string $schemaKey The schema slug (e.g. posTransaction).
	 *
	 * @return bool True when both register and schema are configured.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function hasSchema(string $schemaKey): bool {
		$register = $this->registerResolver->resolve();
		$schema = $this->schemaIdFor(schemaKey: $schemaKey);
		return $register !== '' && $schema !== '';
	}//end hasSchema()

	/**
	 * Find all objects of a main-register schema matching equality filters.
	 *
	 * The register and schema are always injected here, never from the caller's
	 * filters, so the read is constrained to the intended schema.
	 *
	 * @param string $schemaKey The schema slug.
	 * @param array<string, mixed> $filters Extra equality filters.
	 *
	 * @return array<int, array<string, mixed>> The objects as arrays.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function findAll(string $schemaKey, array $filters = []): array {
		if ($this->hasSchema(schemaKey: $schemaKey) === false) {
			return [];
		}

		[$register, $schema] = $this->config(schemaKey: $schemaKey);

		// No Nextcloud user on a portal read (see save()); callers scope the
		// rows to the resident themselves.
		return $this->rowsOrEmpty(
			fetch: fn () => $this->objectService()->findAll(
				config: ['filters' => array_merge(['register' => $register, 'schema' => $schema], $filters)],
				_rbac: false,
				_multitenancy: false
			),
			failure: 'Pipelinq portal: main-register findAll failed',
			context: ['schemaKey' => $schemaKey]
		);
	}//end findAll()

	/**
	 * Find a single main-register object by id, or null.
	 *
	 * @param string $schemaKey The schema slug.
	 * @param string $id The object id.
	 *
	 * @return array<string, mixed>|null The object, or null.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function find(string $schemaKey, string $id): ?array {
		if ($id === '' || $this->hasSchema(schemaKey: $schemaKey) === false) {
			return null;
		}

		[$register, $schema] = $this->config(schemaKey: $schemaKey);

		try {
			$object = $this->objectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end find()

	/**
	 * Find a single main-register object by id as the signed-in user, under
	 * their OpenRegister RBAC and organisation, or null when they may not read it.
	 *
	 * @param string $schemaKey The schema slug.
	 * @param string $id The object id.
	 *
	 * @return array<string, mixed>|null The object, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/specs/dossier-questions/spec.md#requirement-the-employee-turns-a-question-into-a-woo-request-req-qcd-008
	 */
	#[Override]
	public function findAsCaller(string $schemaKey, string $id): ?array {
		if ($id === '' || $this->hasSchema(schemaKey: $schemaKey) === false) {
			return null;
		}

		[$register, $schema] = $this->config(schemaKey: $schemaKey);

		try {
			$object = $this->objectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return $this->toArray(object: $object);
	}//end findAsCaller()

	/**
	 * Persist an object to a main-register schema. The portal only writes here
	 * for a customer-submitted request; the register and schema are injected so
	 * a caller can never redirect the write to another schema.
	 *
	 * A new object lands in the caller's active organisation unless
	 * `$organisation` names another: then the write runs inside OpenRegister's
	 * organisation context for it, so the object is stamped with that
	 * organisation, as portaliq's own portal writes are. An OpenRegister
	 * without that context keeps the old behaviour.
	 *
	 * @param string               $schemaKey    The schema slug.
	 * @param array<string, mixed> $data         The object payload.
	 * @param string|null          $id           The id for an update, or null.
	 * @param string|null          $organisation The organisation a new object belongs to, or null for the active one.
	 *
	 * @return array<string, mixed> The saved object.
	 *
	 * @throws RuntimeException When persistence fails.
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/tasks.md#task-6.1
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function save(string $schemaKey, array $data, ?string $id = null, ?string $organisation = null): array {
		[$register, $schema] = $this->config(schemaKey: $schemaKey);
		unset($data['@self']);

		$objectService = $this->objectService();
		// A portal write carries no Nextcloud user: the resident is proven by
		// the signed portal assertion and the caller's own checks. Under
		// per-user RBAC it ran as "Anonymous" and every ticket was refused.
		// The register and schema stay pinned above.
		$write = static fn () => $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: $schema),
				uuid: $id
			),
			_rbac: false,
			_multitenancy: false
		);

		try {
			$saved = $this->inOrganisation(organisation: $organisation, write: $write);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Pipelinq portal: main-register save failed',
				['schemaKey' => $schemaKey, 'exception' => $e->getMessage()]
			);
			throw new RuntimeException('Failed to persist object.');
		}

		return $this->toArray(object: $saved);
	}//end save()

	/**
	 * Run a write inside OpenRegister's organisation context, when one is named and offered.
	 *
	 * `runForOrganisation()` is not on OpenRegister's object service contract,
	 * so it is called only where the service offers it.
	 *
	 * @param string|null $organisation The organisation, or null for the active one.
	 * @param callable    $write        The write.
	 *
	 * @return mixed What the write returned.
	 *
	 * @spec openspec/changes/archive/2026-11-28-questions-about-a-citizen-dossier/tasks.md#task-6.1
	 */
	private function inOrganisation(?string $organisation, callable $write): mixed {
		$objectService = $this->objectService();
		if ($organisation === null || $organisation === '' || method_exists($objectService, 'runForOrganisation') === false) {
			return $write();
		}

		return $objectService->runForOrganisation(organisationUuid: $organisation, operation: $write);
	}//end inOrganisation()

	/**
	 * Resolve [register, schema] for a schema key.
	 *
	 * @param string $schemaKey The schema slug.
	 *
	 * @return array{0: string, 1: string} The register and schema ids.
	 *
	 * @throws RuntimeException When unconfigured.
	 */
	private function config(string $schemaKey): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->schemaIdFor(schemaKey: $schemaKey);
		if ($register === '' || $schema === '') {
			throw new RuntimeException("Main register schema '{$schemaKey}' is not configured.");
		}

		return [$register, $schema];
	}//end config()

	/**
	 * Read a main-register schema id by slug, under the app-config key the
	 * install writes ({@see SettingsLoadService::SCHEMA_CONFIG_KEYS} pin, `<slug>_schema` otherwise).
	 *
	 * @param string $schemaKey The schema slug.
	 *
	 * @return string The schema id, or '' when not configured.
	 */
	private function schemaIdFor(string $schemaKey): string {
		return $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			(SettingsLoadService::SCHEMA_CONFIG_KEYS[$schemaKey] ?? $schemaKey . '_schema'),
			''
		);
	}//end schemaIdFor()

	/**
	 * Get the OpenRegister ObjectService.
	 *
	 * @return object The object service.
	 */
	private function objectService(): object {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end objectService()
}//end class
