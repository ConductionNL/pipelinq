<?php

/**
 * Pipelinq AcClient.
 *
 * Typed client for the ZGW Autorisaties (AC) component. Maintains an
 * in-process scope cache keyed by (endpointId, resourceUrl, component) with
 * a configurable refresh interval (default 15 minutes). Pre-flight scope
 * guards on createZaak / createBesluit / createEnkelvoudigInformatieobject
 * read this cache and raise `InsufficientScopeException` before the
 * underlying HTTP call is issued (per REQ-ZGW-006).
 *
 * Refresh strategy: the cache is opportunistically refreshed when its TTL
 * has elapsed and `hasScope()` is called. Persistent failure to refresh
 * (network outage, AC outage) is logged but does NOT clear the cache —
 * stale scopes are preferred over a fail-closed default that would block
 * gemeente operations during a planned maintenance window. Cache lifetime
 * is bounded by `AC_REFRESH_INTERVAL_S` (default 900s); after twice that
 * window we treat the cache as expired and fail closed.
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
 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-006
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Zgw;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Typed AC client with scope caching.
 *
 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
 */
class AcClient {
	/**
	 * Default scope-cache refresh interval (seconds).
	 */
	private const DEFAULT_REFRESH_S = 900;

	/**
	 * Per-endpoint scope map.
	 *
	 *   $cache[endpointId] = [
	 *     'refreshedAt' => int,
	 *     'scopes'      => [
	 *        resourceTypeUrl => [scope1, scope2, ...]
	 *     ],
	 *   ]
	 *
	 * @var array<string, array{refreshedAt:int, scopes: array<string, array<int,string>>}>
	 */
	private array $cache = [];

	/**
	 * Constructor.
	 *
	 * @param ZgwApiClient $api Base HTTP transport.
	 * @param ZgwRegisterAccess $registers ObjectService facade.
	 * @param IAppConfig $appConfig App config (refresh interval).
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private ZgwApiClient $api,
		private ZgwRegisterAccess $registers,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refresh the in-memory scope cache for an endpoint.
	 *
	 * Walks `/autorisaties` on the AC component and builds the
	 * `resourceUrl → [scope, ...]` map for every entry that mentions our
	 * `clientIdentifier`. Failures are logged but do not throw.
	 *
	 * @param array<string, mixed> $endpoint ZgwEndpoint payload.
	 * @param array<string, mixed> $client ZgwClient payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-006
	 */
	public function refreshScopes(array $endpoint, array $client): void {
		$endpointId = (string)($endpoint['id'] ?? ($endpoint['@self']['slug'] ?? ''));
		$acUrl = (string)($endpoint['componenten']['ac'] ?? '');
		if ($endpointId === '' || $acUrl === '') {
			return;
		}

		$results = $this->autorisaties(source: ['endpoint' => $endpointId, 'ac' => $acUrl], client: $client);
		if ($results === null) {
			return;
		}

		$scopes = $this->buildScopeMap(results: $results, clientIdentifier: (string)($client['clientIdentifier'] ?? ''));
		$this->cache[$endpointId] = ['refreshedAt' => time(), 'scopes' => $scopes];
	}//end refreshScopes()

	/**
	 * The AC's authorisation entries for the client (its `results`, else the
	 * bare body); null when the read fails (logged) or answers no list.
	 *
	 * @param array{endpoint: string, ac: string} $source The endpoint id and its AC.
	 * @param array<string, mixed>                $client The ZGW client.
	 *
	 * @return array<mixed>|null
	 */
	private function autorisaties(array $source, array $client): ?array {
		try {
			$response = $this->api->callComponent(request: new ZgwRequest(componentUrl: $source['ac'], method: 'GET', path: '/autorisaties'), client: $client);
		} catch (Throwable $e) {
			$this->logger->warning('ZGW AC: refreshScopes failed', ['endpoint' => $source['endpoint'], 'err' => $e->getMessage()]);
			return null;
		}

		$results = $response['body']['results'] ?? $response['body'];
		if (is_array($results) === false) {
			return null;
		}

		return $results;
	}//end autorisaties()

	/**
	 * Build the `resourceUrl → [scope, ...]` map from `/autorisaties` results.
	 *
	 * @param array<int, mixed> $results Decoded `/autorisaties` result rows.
	 * @param string $clientIdentifier Client identifier to filter entries by.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function buildScopeMap(array $results, string $clientIdentifier): array {
		$scopes = [];

		foreach ($results as $entry) {
			$autorisaties = $this->autorisatiesOf(entry: $entry, clientIdentifier: $clientIdentifier);
			$this->collectScopes(autorisaties: $autorisaties, scopes: $scopes);
		}

		// De-duplicate.
		return array_map(static fn(array $list): array => array_values(array_unique($list)), $scopes);
	}//end buildScopeMap()

	/**
	 * The autorisatie rows of one `/autorisaties` entry; empty when it is not for this client.
	 *
	 * @param mixed  $entry            One decoded `/autorisaties` row.
	 * @param string $clientIdentifier Client identifier to match.
	 *
	 * @return array<int, mixed>
	 */
	private function autorisatiesOf(mixed $entry, string $clientIdentifier): array {
		if (is_array($entry) === false || $this->entryMatchesClient(entry: $entry, clientIdentifier: $clientIdentifier) === false) {
			return [];
		}

		$autorisaties = $entry['autorisaties'] ?? [$entry];
		if (is_array($autorisaties) === false) {
			return [];
		}

		return $autorisaties;
	}//end autorisatiesOf()

	/**
	 * Decide whether an `/autorisaties` entry belongs to the configured client.
	 *
	 * @param array<string, mixed> $entry Single `/autorisaties` row.
	 * @param string $clientIdentifier Client identifier to match.
	 *
	 * @return bool True when the entry should be processed.
	 */
	private function entryMatchesClient(array $entry, string $clientIdentifier): bool {
		$clientIds = $entry['clientIds'] ?? [];
		if (is_array($clientIds) === false || $clientIdentifier === '') {
			return true;
		}

		if (in_array($clientIdentifier, $clientIds, true) === true) {
			return true;
		}

		$entryClient = (string)($entry['component'] ?? $entry['clientIds'][0] ?? '');
		return $entryClient === $clientIdentifier;
	}//end entryMatchesClient()

	/**
	 * Accumulate scopes from a list of `autorisaties` into the scope map.
	 *
	 * @param array<int, mixed> $autorisaties List of autorisatie entries.
	 * @param array<string, array<int, string>> $scopes Scope map to append to (by reference).
	 *
	 * @return void
	 */
	private function collectScopes(array $autorisaties, array &$scopes): void {
		foreach ($autorisaties as $auth) {
			if (is_array($auth) === false) {
				continue;
			}

			$resource = (string)($auth['caseType'] ?? $auth['besluittype'] ?? $auth['informatieobjecttype'] ?? '*');
			foreach ($this->namedScopes(list: $auth['scopes'] ?? []) as $scope) {
				$scopes[$resource] = $scopes[$resource] ?? [];
				$scopes[$resource][] = $scope;
			}
		}//end foreach
	}//end collectScopes()

	/**
	 * The non-empty string scopes of a decoded `scopes` value.
	 *
	 * @param mixed $list Decoded `scopes` value.
	 *
	 * @return array<int, string>
	 */
	private function namedScopes(mixed $list): array {
		if (is_array($list) === false) {
			return [];
		}

		return array_values(array_filter($list, static fn($scope): bool => is_string($scope) === true && $scope !== ''));
	}//end namedScopes()

	/**
	 * Check whether the configured client holds a scope on a target resource.
	 *
	 * The lookup falls back across (resource-specific scopes) → (wildcard
	 * scopes on `*`). Returns `false` when the cache is empty or stale
	 * beyond two refresh intervals (fail-closed).
	 *
	 * @param array<string, mixed> $endpoint ZgwEndpoint payload.
	 * @param string $resourceUrl Target zaaktype/besluittype/informatieobjecttype URL.
	 * @param string $scope Scope name (e.g. "zaken.aanmaken").
	 *
	 * @return bool True when the scope is granted.
	 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
	 */
	public function hasScope(array $endpoint, string $resourceUrl, string $scope): bool {
		$endpointId = (string)($endpoint['id'] ?? ($endpoint['@self']['slug'] ?? ''));
		if ($endpointId === '' || $scope === '') {
			return false;
		}

		$bucket = $this->freshBucket(endpoint: $endpoint, endpointId: $endpointId);

		return $bucket !== null && in_array($scope, ($bucket['scopes'][$resourceUrl] ?? $bucket['scopes']['*'] ?? []), true);
	}//end hasScope()

	/**
	 * The endpoint's cached scope bucket, refreshed when stale; null when missing or too old to trust.
	 *
	 * @param array<string, mixed> $endpoint   ZgwEndpoint payload.
	 * @param string               $endpointId The endpoint's cache key.
	 *
	 * @return array<string, mixed>|null The bucket, or null (fail-closed).
	 */
	private function freshBucket(array $endpoint, string $endpointId): ?array {
		// Lazy refresh on stale cache.
		if ($this->ageOf(endpointId: $endpointId) > $this->refreshInterval()) {
			$client = $this->registers->findClientForEndpoint($endpoint);
			if ($client !== null) {
				$this->refreshScopes(endpoint: $endpoint, client: $client);
			}
		}

		// Hard cap: anything older than 2 * refresh interval is unsafe.
		if ($this->ageOf(endpointId: $endpointId) > (2 * $this->refreshInterval())) {
			return null;
		}

		return $this->cache[$endpointId] ?? null;
	}//end freshBucket()

	/**
	 * Seconds since the endpoint's bucket was refreshed; infinite when it has none.
	 *
	 * @param string $endpointId The endpoint's cache key.
	 *
	 * @return float|int
	 */
	private function ageOf(string $endpointId): float|int {
		$bucket = $this->cache[$endpointId] ?? null;
		if ($bucket === null) {
			return INF;
		}

		return (time() - $bucket['refreshedAt']);
	}//end ageOf()

	/**
	 * Return all scopes granted on a specific resource URL.
	 *
	 * @param array<string, mixed> $endpoint ZgwEndpoint payload.
	 * @param string $resourceUrl Target resource URL.
	 *
	 * @return array<int, string>
	 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
	 */
	public function getScopesFor(array $endpoint, string $resourceUrl): array {
		$endpointId = (string)($endpoint['id'] ?? ($endpoint['@self']['slug'] ?? ''));
		if ($endpointId === '') {
			return [];
		}

		$scopes = $this->cache[$endpointId]['scopes'] ?? [];

		return array_values(array_unique(array_merge($scopes[$resourceUrl] ?? [], $scopes['*'] ?? [])));
	}//end getScopesFor()

	/**
	 * Pre-flight guard helper: raise on missing scope.
	 *
	 * @param array<string, mixed> $endpoint ZgwEndpoint payload.
	 * @param string $resourceUrl Target resource URL.
	 * @param string $scope Required scope.
	 *
	 * @return void
	 *
	 * @throws InsufficientScopeException When the scope is not granted.
	 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-006
	 */
	public function require(array $endpoint, string $resourceUrl, string $scope): void {
		if ($this->hasScope(endpoint: $endpoint, resourceUrl: $resourceUrl, scope: $scope) === true) {
			return;
		}

		throw self::insufficientScope(scope: $scope, resourceUrl: $resourceUrl);
	}//end require()

	/**
	 * The refusal for a scope the client does not hold.
	 *
	 * @param string $scope       Required scope.
	 * @param string $resourceUrl Target resource URL.
	 *
	 * @return InsufficientScopeException The exception to throw.
	 */
	private static function insufficientScope(string $scope, string $resourceUrl): InsufficientScopeException {
		return new InsufficientScopeException(
			scope: $scope,
			caseTypeUrl: $resourceUrl,
			additionalInfo: 'Vraag de gemeente-beheerder om de juiste autorisatie te verlenen op het AC.'
		);
	}//end insufficientScope()

	/**
	 * Inject a pre-built scope cache (testing helper).
	 *
	 * @param string $endpointId Endpoint id.
	 * @param array<string, array<int, string>> $scopes Resource →
	 *                                                  scopes map.
	 * @param int|null $refreshedAt Optional override timestamp.
	 *
	 * @return void
	 * @spec openspec/specs/vng-klantinteracties-leaf/spec.md
	 */
	public function primeCache(string $endpointId, array $scopes, ?int $refreshedAt = null): void {
		$this->cache[$endpointId] = ['refreshedAt' => $refreshedAt ?? time(), 'scopes' => $scopes];
	}//end primeCache()

	/**
	 * Effective refresh interval (seconds).
	 *
	 * @return int
	 */
	private function refreshInterval(): int {
		$value = $this->appConfig->getValueInt(AppIdentity::APP_ID, 'zgw.ac_refresh_interval', self::DEFAULT_REFRESH_S);
		if ($value > 0) {
			return $value;
		}

		return self::DEFAULT_REFRESH_S;
	}//end refreshInterval()
}//end class
