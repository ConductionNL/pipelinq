<?php

/**
 * Pipelinq KvkApiClient.
 *
 * HTTP client for KVK Handelsregister Zoeken API integration.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-kvk-api-integration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\KvkApiClientInterface;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Client for the KVK Handelsregister Zoeken API.
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-kvk-api-integration
 */
class KvkApiClient implements KvkApiClientInterface {
	/**
	 * Default KVK API base URL when unconfigured.
	 *
	 * The effective base URL is admin-tunable via `pipelinq.kvk.api_base_url`
	 * so EU/regional tenants can point at an alternate endpoint. The value is
	 * admin-only (written through the admin-gated SettingsController); no
	 * end-user input reaches the request URL, so there is no SSRF regression.
	 *
	 * @var string
	 */
	private const DEFAULT_API_BASE = 'https://api.kvk.nl/api/v1';

	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService The HTTP client service.
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param KvkResultMapper $resultMapper The result mapper.
	 * @param IURLGenerator $urlGenerator URL generator (resolves the OR leaf endpoint).
	 * @param CompanyRegistryLeaf|null $leaf OpenRegister's company leaves in process; without it the loopback HTTP path stays.
	 */
	public function __construct(
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private KvkResultMapper $resultMapper,
		private IURLGenerator $urlGenerator,
		private ?CompanyRegistryLeaf $leaf = null,
	) {
	}//end __construct()

	/**
	 * Get the admin-configured KVK API base URL (default https://api.kvk.nl/api/v1).
	 *
	 * @return string The base URL with no trailing slash.
	 */
	private function getApiBase(): string {
		return rtrim(
			$this->appConfig->getValueString(
				AppIdentity::APP_ID,
				'kvk.api_base_url',
				self::DEFAULT_API_BASE
			),
			'/'
		);
	}//end getApiBase()

	/**
	 * Search the KVK API for companies matching the given criteria. Without an
	 * API key only OpenRegister's KvK source is asked.
	 *
	 * @param string $apiKey The KVK API key.
	 * @param array $criteria The search criteria.
	 *
	 * @return array The search results.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-kvk-api-integration
	 */
	public function search(string $apiKey, array $criteria): array {
		$results = [];
		$sbiCodes = $criteria['sbiCodes'] ?? [];

		foreach ($sbiCodes as $sbiCode) {
			$results = array_replace($results, $this->searchBySbiCode(apiKey: $apiKey, sbiCode: $sbiCode));
		}

		return array_values(array: $results);
	}//end search()

	/**
	 * The KvK rows for one KvK number, through OpenRegister's KvK source.
	 *
	 * @param string $kvkNumber The KvK number.
	 *
	 * @return array<int, array<string, mixed>> The rows; empty when the source answers nothing.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public function companyByNumber(string $kvkNumber): array {
		return ($this->getViaOpenRegister(path: 'company', query: ['kvkNumber' => $kvkNumber]) ?? []);
	}//end companyByNumber()

	/**
	 * The KvK rows for a company name, through OpenRegister's KvK source.
	 *
	 * @param string $name The company name.
	 *
	 * @return array<int, array<string, mixed>> The rows; empty when the source answers nothing.
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public function searchByName(string $name): array {
		return ($this->getViaOpenRegister(path: 'search', query: ['q' => $name, 'limit' => 10, 'page' => 1]) ?? []);
	}//end searchByName()

	/**
	 * Search for a single SBI code; a failed search keeps the rows mapped before it failed.
	 *
	 * @param string $apiKey The KVK API key.
	 * @param string $sbiCode The SBI code to search.
	 *
	 * @return array<string, array<string, mixed>> The mapped rows, keyed by KvK number.
	 */
	private function searchBySbiCode(string $apiKey, string $sbiCode): array {
		$results = [];
		try {
			$body = $this->fetchResults(apiKey: $apiKey, sbiCode: $sbiCode);

			if (isset($body['resultaten']) === false) {
				return $results;
			}

			foreach ($body['resultaten'] as $item) {
				$mapped = $this->resultMapper->mapResult(item: $item, sbiCode: $sbiCode);
				if ($mapped !== null) {
					$results[$mapped['kvkNumber']] = $mapped;
				}
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				message: 'KVK API search failed for SBI code {sbi}',
				context: ['sbi' => $sbiCode, 'error' => $e->getMessage()]
			);
		}//end try

		return $results;
	}//end searchBySbiCode()

	/**
	 * Fetch results from the KVK API filtered by SBI code.
	 *
	 * @param string $apiKey The KVK API key.
	 * @param string $sbiCode The SBI code to filter on.
	 *
	 * @return array The decoded response body.
	 */
	private function fetchResults(string $apiKey, string $sbiCode): array {
		// OR-first (ADR-022): try the OpenRegister KvK leaf, which round-trips
		// the raw KvK rows. On 200 we return them in the legacy `resultaten`
		// shape so the existing mapper loop is byte-identical. On 503 (source
		// not usable) / OR-absent the method returns null and we fall back to
		// the legacy direct path below, so configured envs keep working.
		$viaOr = $this->fetchViaOpenRegister(sbiCode: $sbiCode);
		if ($viaOr !== null) {
			return ['resultaten' => $viaOr];
		}

		// The direct KvK path needs a key; OpenRegister's source holds its own.
		if ($apiKey === '') {
			return [];
		}

		$queryParams = [
			'apikey' => $apiKey,
			'type' => 'hoofdvestiging',
			'pagina' => '1',
			'count' => '50',
			'sbiHoofdActiviteit' => $sbiCode,
		];

		$url = $this->getApiBase() . '/zoeken?' . http_build_query(data: $queryParams);
		return $this->http()->getJson(url: $url);
	}//end fetchResults()

	/**
	 * Fetch raw KvK rows via OpenRegister's OpenConnector-routed leaf (ADR-022).
	 *
	 * Calls `GET /apps/openregister/api/integrations/kvk/search` server-side
	 * (internal, OCS-APIREQUEST, allow_local_address). On HTTP 200 returns the
	 * raw KvK rows under `results` (the same shape the legacy `/zoeken` path
	 * yields under `resultaten`), so {@see searchBySbiCode()} maps them through
	 * {@see KvkResultMapper} exactly as today. Returns null when the OR `kvk`
	 * source is not usable yet — OR responds 503 with `details.cause`
	 * (`openconnector-down` / `openconnector-source-missing` /
	 * `upstream-service-down`), or OR/openregister is absent — so the caller
	 * falls back to the legacy direct path and configured envs keep working
	 * until an operator enables the OR source.
	 *
	 * @param string $sbiCode The SBI code to filter on.
	 *
	 * @return array<int,array<string,mixed>>|null Raw KvK rows, or null to fall back.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-lookups-via-or-leaf/specs/company-lookup/spec.md
	 */
	private function fetchViaOpenRegister(string $sbiCode): ?array {
		return $this->getViaOpenRegister(
			path: 'search',
			query: [
				'sbiHoofdActiviteit' => $sbiCode,
				'type' => 'hoofdvestiging',
				'limit' => 50,
				'page' => 1,
			]
		);
	}//end fetchViaOpenRegister()

	/**
	 * GET one of OpenRegister's KvK endpoints and return its result rows.
	 *
	 * @param string               $path  `search` or `company`.
	 * @param array<string, mixed> $query The query parameters.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when the source is not usable.
	 */
	private function getViaOpenRegister(string $path, array $query): ?array {
		if ($this->leaf !== null) {
			return $this->getViaLeaf(path: $path, query: $query);
		}

		$params = http_build_query($query);
		$url = $this->urlGenerator->getAbsoluteURL('/apps/openregister/api/integrations/kvk/' . $path . '?' . $params);
		return $this->http()->leafRows(url: $url, unavailable: 'KVK OR search unavailable, falling back to direct path');
	}//end getViaOpenRegister()

	/**
	 * The shared registry HTTP plumbing on this client's HTTP client and logger.
	 *
	 * @return CompanyRegistryHttp The plumbing.
	 */
	/**
	 * The OpenRegister KvK leaf, called in process: a loopback HTTP call carries
	 * no session and OpenRegister answers it 401.
	 *
	 * @param string              $path  `search` or `company`.
	 * @param array<string,mixed> $query The query the HTTP leaf took.
	 *
	 * @return array<int,array<string,mixed>>|null The rows, or null when the source is not usable.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
	 */
	private function getViaLeaf(string $path, array $query): ?array {
		if ($path === 'company') {
			return $this->leaf->kvkCompany(kvkNumber: (string)($query['kvkNumber'] ?? ''));
		}

		$criteria = array_intersect_key($query, array_flip(['plaats', 'type', 'sbiHoofdActiviteit']));

		return $this->leaf->kvkSearch(
			query: (string)($query['q'] ?? ''),
			limit: (int)($query['limit'] ?? 25),
			page: (int)($query['page'] ?? 1),
			criteria: $criteria
		);
	}//end getViaLeaf()

	private function http(): CompanyRegistryHttp {
		return new CompanyRegistryHttp(clientService: $this->clientService, logger: $this->logger);
	}//end http()
}//end class
