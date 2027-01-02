<?php

/**
 * Pipelinq SearchQueryDailyStore.
 *
 * The write side of the Search Console import: one `searchQueryDaily`
 * object per (property, date, query, page), created on first sight and
 * updated afterwards, through OpenRegister's object service with RBAC and
 * multitenancy off because the importer runs from cron or occ, where there
 * is no session.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\SearchConsole
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-console-queries-are-imported-with-a-service-account
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\SearchConsole;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * SearchQueryDailyStore: idempotent upsert of imported rows.
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-console-queries-are-imported-with-a-service-account
 */
class SearchQueryDailyStore {
	use ContainerObjectServiceLookup;

	/**
	 * The `searchQueryDaily` schema slug.
	 *
	 * @var string
	 */
	public const SCHEMA = 'searchQueryDaily';

	/**
	 * Default register slug used when no `register` app config value is set.
	 *
	 * @var string
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container for the lazy object service.
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-console-queries-are-imported-with-a-service-account
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The configured register, or the default register when none is set.
	 *
	 * @return string
	 */
	private function register(): string {
		$register = $this->registerResolver->resolve();
		if ($register === '') {
			return self::DEFAULT_REGISTER_SLUG;
		}

		return $register;
	}//end register()

	/**
	 * Create or update the object for (property, date, query, page).
	 *
	 * @param string $property The property.
	 * @param array<string, mixed> $row A normalised row: date, query, page, clicks, impressions, ctr, position.
	 * @param string $importedAt When this import ran, ISO 8601.
	 *
	 * @return bool True when saved.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-console-queries-are-imported-with-a-service-account
	 */
	public function upsert(string $property, array $row, string $importedAt): bool {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return false;
		}

		$register = $this->register();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, (self::SCHEMA . '_schema'), self::SCHEMA);
		$identity = ['property' => $property, 'date' => $row['date'], 'query' => $row['query'], 'page' => $row['page']];
		$existingId = $this->findExistingId(objectService: $objectService, filters: (['register' => $register, 'schema' => $schema] + $identity));
		$payload = ($identity + $row + ['source' => 'gsc', 'importedAt' => $importedAt]);

		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $existingId);

		return $this->saveRow(objectService: $objectService, save: ['payload' => $payload, 'options' => $options]);
	}//end upsert()

	/**
	 * Save one imported row, as the system; a failure is logged, never thrown.
	 *
	 * @param object                                                         $objectService The OpenRegister object service.
	 * @param array{payload: array<string, mixed>, options: ObjectSaveOptions} $save          The row to save, and where: its
	 *                                                                                      register, schema and the id of
	 *                                                                                      the row it replaces, if any.
	 *
	 * @return bool True when it was saved.
	 */
	private function saveRow(object $objectService, array $save): bool {
		try {
			$objectService->saveObject(
				object: $save['payload'],
				options: $save['options'],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('SearchQueryDailyStore: save failed', ['exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveRow()

	/**
	 * The id of the object already holding this identity, or null.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string, mixed> $filters The register and schema slugs, then property, date, query, page.
	 *
	 * @return string|null The uuid, or null when absent or unreadable.
	 */
	private function findExistingId(object $objectService, array $filters): ?string {
		try {
			$found = $objectService->findAll(
				config: ['filters' => $filters, 'limit' => 1],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->info('SearchQueryDailyStore: lookup failed, creating', ['exception' => $e->getMessage()]);
			return null;
		}

		if (is_iterable($found) === false) {
			return null;
		}

		foreach ($found as $existing) {
			return $this->idOf(value: $existing);
		}

		return null;
	}//end findExistingId()

	/**
	 * The id of an OpenRegister entity or array.
	 *
	 * @param mixed $value Entity or array.
	 *
	 * @return string|null The uuid/id, or null.
	 */
	private function idOf(mixed $value): ?string {
		$row = $this->rowOf(value: $value);
		if ($row === null) {
			return null;
		}

		foreach (['uuid', 'id'] as $key) {
			$candidate = ($row[$key] ?? ($row['@self'][$key] ?? null));
			if (is_scalar($candidate) === true && (string)$candidate !== '') {
				return (string)$candidate;
			}
		}

		return null;
	}//end idOf()

	/**
	 * An OpenRegister entity or array as an array.
	 *
	 * @param mixed $value Entity or array.
	 *
	 * @return array<mixed>|null The row, or null when it is neither.
	 */
	private function rowOf(mixed $value): ?array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === false) {
			return null;
		}

		return $value;
	}//end rowOf()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return object|null ObjectService or null when OR is unavailable.
	 */
	private function getObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'SearchQueryDailyStore: OpenRegister unavailable', errorKey: 'exception');
	}//end getObjectService()
}//end class
