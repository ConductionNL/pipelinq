<?php

/**
 * Pipelinq BrpCacheService.
 *
 * Manages cached BrpPersoon records with TTL + webhook-driven invalidation. The cache lives
 * directly in OpenRegister (the brpPersoon schema) so retention / encryption / search are
 * uniform with the rest of the platform.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\BsnHashRows;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Cache wrapper around the brpPersoon schema.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004
 */
class BrpCacheService implements BrpCacheServiceInterface {
	use SerialisedToArray;
	use InjectedObjectService;
	use BsnHashRows;

	/**
	 * Default TTL in hours (24h per design.md).
	 */
	private const DEFAULT_TTL_HOURS = 24;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config (cache_ttl_hours setting).
	 * @param LoggerInterface $logger Logger.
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
	 * Return the most recent unexpired BrpPersoon for a raw BSN, or null on cache-miss.
	 *
	 * @param string $rawBsn Raw BSN — hashed in-process only.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-01
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-02
	 */
	#[\Override]
	public function get(
		#[SensitiveParameter]
		string $rawBsn,
	): ?array {
		try {
			return $this->latestUnexpired(results: $this->rowsForBsn(rawBsn: $rawBsn));
		} catch (Throwable $e) {
			$this->logger->error(
				'BRP cache lookup failed',
				['error' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end get()

	/**
	 * The most recently fetched row whose retention has not passed, or null.
	 *
	 * @param mixed $results The cached rows.
	 *
	 * @return array<string,mixed>|null
	 */
	private function latestUnexpired(mixed $results): array|null {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$latest = null;
		foreach (($results ?? []) as $object) {
			$arr = $this->toArray(value: $object);
			if ($this->isUnexpired(row: $arr, now: $now) === false) {
				continue;
			}

			$latest = $this->laterFetched(latest: $latest, row: $arr);
		}

		return $latest;
	}//end latestUnexpired()

	/**
	 * Whether a cached row carries a retention date still in the future.
	 *
	 * @param array<string,mixed> $row The cached row.
	 * @param DateTimeImmutable   $now The current time (UTC).
	 *
	 * @return bool
	 */
	private function isUnexpired(array $row, DateTimeImmutable $now): bool {
		$retentionTo = (string)($row['retentionTo'] ?? '');
		if ($retentionTo === '') {
			return false;
		}

		try {
			$retentionDt = new DateTimeImmutable($retentionTo, new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			return false;
		}

		return ($retentionDt > $now);
	}//end isUnexpired()

	/**
	 * The later-fetched of the best row so far and a candidate.
	 *
	 * @param array<string,mixed>|null $latest The best row so far.
	 * @param array<string,mixed>      $row    The candidate.
	 *
	 * @return array<string,mixed>
	 */
	private function laterFetched(array|null $latest, array $row): array {
		if ($latest === null) {
			return $row;
		}

		$latestFetched = (string)($latest['fetchedOn'] ?? '');
		$currentFetched = (string)($row['fetchedOn'] ?? '');
		if ($currentFetched > $latestFetched) {
			return $row;
		}

		return $latest;
	}//end laterFetched()

	/**
	 * Persist a BrpPersoon and stamp it with retentieTot = now + ttlHours.
	 *
	 * @param array<string,mixed> $person Normalised BrpPersoon array (without retentieTot).
	 * @param int|null $ttlHours Override TTL — defaults to configured / 24h.
	 *
	 * @return array<string,mixed> The saved object as array (with assigned UUID).
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-04
	 */
	#[\Override]
	public function set(array $person, ?int $ttlHours = null): array {
		[$register, $schema] = $this->config();

		$ttl = $ttlHours ?? $this->getConfiguredTtlHours();
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$retention = $now->modify('+' . max(1, $ttl) . ' hours');

		$person['fetchedOn'] = $person['fetchedOn'] ?? $now->format(DATE_ATOM);
		$person['retentionTo'] = $retention->format(DATE_ATOM);

		$saved = $this->getObjectService()->saveObject(
			object: $person,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);
		return $this->toArray(value: $saved);
	}//end set()

	/**
	 * Mark cache entries for a BSN as expired (retentieTot = now-1s).
	 *
	 * Called by the BRP mutation webhook listener.
	 *
	 * @param string $rawBsn Raw BSN.
	 *
	 * @return int Number of cache entries invalidated.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-03
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash is a pure stateless helper.
	 */
	#[\Override]
	public function invalidate(
		#[SensitiveParameter]
		string $rawBsn,
	): int {
		try {
			[$register, $schema] = $this->config();
			$results = $this->rowsForBsn(rawBsn: $rawBsn);

			$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
			$expired = $now->modify('-1 second')->format(DATE_ATOM);
			$expiry = ['target' => new ObjectFindTarget(register: $register, schema: $schema), 'at' => $expired];
			$count = 0;
			foreach (($results ?? []) as $object) {
				if ($this->expireRow(object: $object, expiry: $expiry) === true) {
					$count++;
				}
			}

			return $count;
		} catch (Throwable $e) {
			$this->logger->error('BRP cache invalidate failed', ['error' => $e->getMessage()]);
			return 0;
		}//end try
	}//end invalidate()

	/**
	 * Save one cached row with its retention set to the given moment.
	 *
	 * @param mixed                                     $object The cached row as the object service returned it.
	 * @param array{target: ObjectFindTarget, at: string} $expiry The cache register and schema, and the retention moment to write (ATOM).
	 *
	 * @return bool True when the row was saved; false for a row without an id.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-03
	 */
	private function expireRow(mixed $object, array $expiry): bool {
		$arr = $this->toArray(value: $object);
		$uuid = (string)($arr['@self']['id'] ?? $arr['id'] ?? '');
		if ($uuid === '') {
			return false;
		}

		$arr['retentionTo'] = $expiry['at'];
		$this->getObjectService()->saveObject(
			object: $arr,
			options: new ObjectSaveOptions(target: $expiry['target'], uuid: $uuid)
		);
		return true;
	}//end expireRow()

	/**
	 * Get the configured cache TTL (hours).
	 *
	 * @return int Hours (>= 1).
	 * @spec openspec/specs/brp-lookup/spec.md
	 */
	public function getConfiguredTtlHours(): int {
		$value = (int)$this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'brp.cache_ttl_hours',
			(string)self::DEFAULT_TTL_HOURS,
		);
		if ($value >= 1) {
			return $value;
		}

		return self::DEFAULT_TTL_HOURS;
	}//end getConfiguredTtlHours()

	/**
	 * Resolve [register, schema].
	 *
	 * @return array{0:string, 1:string}
	 *
	 * @throws RuntimeException If misconfigured.
	 */
	private function config(): array {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($register === '' || $schema === '') {
			throw new RuntimeException('brpPersoon register/schema not configured.');
		}

		return [$register, $schema];
	}//end config()
}//end class
