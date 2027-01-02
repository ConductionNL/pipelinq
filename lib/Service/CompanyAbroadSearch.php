<?php

/**
 * Pipelinq CompanyAbroadSearch.
 *
 * Looks a company abroad up by name in its country's company register, through OpenCorporates.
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
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CompanyAbroadSearchInterface;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Searches one country's company register by name (board PqProspects, "Bedrijf in het buitenland opzoeken").
 *
 * OpenRegister's OpenCorporates leaf answers first (ADR-022), the direct
 * OpenCorporates API when that source is not usable. The country is the
 * register's jurisdiction: OpenCorporates names a country's register by its
 * ISO 3166-1 alpha-2 code in lower case. Each company comes back as what a
 * new organisation needs: name, registration number, place, address,
 * country and whether the register calls it active.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
class CompanyAbroadSearch implements CompanyAbroadSearchInterface {
	/**
	 * The countries whose register can be searched: the EU, the EEA, Switzerland and the United Kingdom.
	 * The Netherlands is left out: a Dutch company is looked up in the KVK.
	 */
	public const COUNTRIES = [
		'AT', 'BE', 'BG', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR', 'HR', 'HU',
		'IE', 'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MT', 'NO', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
	];

	/**
	 * How many companies one search answers.
	 */
	private const LIMIT = 20;

	/**
	 * Default OpenCorporates API base URL, the same setting OpenCorporatesApiClient reads.
	 */
	private const DEFAULT_API_BASE = 'https://api.opencorporates.com/v0.4';

	/**
	 * Constructor.
	 *
	 * @param CompanyRegistryLeaf $leaf OpenRegister's company leaves, called in process.
	 * @param IClientService $clientService The HTTP client, for the direct API.
	 * @param IAppConfig $appConfig Reads the OpenCorporates API base URL.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private CompanyRegistryLeaf $leaf,
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The companies in one country's register whose name matches.
	 *
	 * @param string $name The company name, as typed.
	 * @param string $country The ISO 3166-1 alpha-2 country code, one of {@see self::COUNTRIES}.
	 *
	 * @return array<int, array{name: string, registrationNumber: string, place: string, address: string, country: string, active: bool}>
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	#[Override]
	public function search(string $name, string $country): array {
		$country = strtoupper(trim($country));
		$name = trim($name);
		if ($name === '' || in_array($country, self::COUNTRIES, true) === false) {
			return [];
		}

		$companies = [];
		foreach ($this->rows(name: $name, jurisdiction: strtolower($country)) as $row) {
			$company = self::companyOf(row: $row, country: $country);
			if ($company !== null) {
				$companies[] = $company;
			}
		}

		return $companies;
	}//end search()

	/**
	 * The raw OpenCorporates company objects: through OpenRegister's leaf, else the API directly.
	 *
	 * @param string $name The company name.
	 * @param string $jurisdiction The OpenCorporates jurisdiction code.
	 *
	 * @return array<int, array<string, mixed>> The company objects; empty when neither answered.
	 */
	private function rows(string $name, string $jurisdiction): array {
		$viaLeaf = $this->leaf->openCorporatesSearch(query: $name, jurisdiction: $jurisdiction, limit: self::LIMIT, page: 1);
		if ($viaLeaf !== null) {
			return $viaLeaf;
		}

		$body = $this->fetchRegister(name: $name, jurisdiction: $jurisdiction);

		return $this->companiesOf(body: $body);
	}//end rows()

	/**
	 * Ask the open register API over HTTP; a failure is logged and reads as no answer.
	 *
	 * @param string $name         The name to search.
	 * @param string $jurisdiction The jurisdiction code.
	 *
	 * @return array<string, mixed> The decoded answer; empty when the register did not answer.
	 */
	private function fetchRegister(string $name, string $jurisdiction): array {
		$url = $this->apiBase() . '/companies/search?' . http_build_query(
			data: ['q' => $name, 'jurisdiction_code' => $jurisdiction, 'per_page' => (string)self::LIMIT, 'order' => 'score']
		);
		try {
			return (new CompanyRegistryHttp(clientService: $this->clientService))->getJson(url: $url);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: the company register abroad could not be searched',
				['jurisdiction' => $jurisdiction, 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end fetchRegister()

	/**
	 * The company objects of a register answer.
	 *
	 * @param array<string, mixed> $body The decoded answer.
	 *
	 * @return array<int, array<string, mixed>> The companies.
	 */
	private function companiesOf(array $body): array {
		$companies = [];
		foreach ((array)($body['results']['companies'] ?? []) as $entry) {
			if (is_array($entry) === true && is_array($entry['company'] ?? null) === true) {
				$companies[] = $entry['company'];
			}
		}

		return $companies;
	}//end companiesOf()

	/**
	 * One company as a new organisation needs it, or null without a name or number.
	 *
	 * @param array<string, mixed> $row An OpenCorporates company object.
	 * @param string $country The country that was searched.
	 *
	 * @return array{name: string, registrationNumber: string, place: string, address: string, country: string, active: bool}|null
	 */
	private static function companyOf(array $row, string $country): ?array {
		$name = trim((string)($row['name'] ?? ''));
		$number = trim((string)($row['company_number'] ?? ''));
		if ($name === '' || $number === '') {
			return null;
		}

		$address = [];
		if (is_array($row['registered_address'] ?? null) === true) {
			$address = $row['registered_address'];
		}
		$place = trim((string)($address['locality'] ?? ''));
		$street = trim((string)($address['street_address'] ?? ''));
		$postal = trim((string)($address['postal_code'] ?? ''));

		return [
			'name' => $name,
			'registrationNumber' => $number,
			'place' => $place,
			'address' => implode(', ', array_filter([$street, trim($postal . ' ' . $place)], static fn (string $part): bool => $part !== '')),
			'country' => $country,
			'active' => self::isActive(row: $row),
		];
	}//end companyOf()

	/**
	 * Whether the register calls the company active: not marked inactive, no dissolution date, no closing status.
	 *
	 * @param array<string, mixed> $row An OpenCorporates company object.
	 *
	 * @return bool
	 */
	private static function isActive(array $row): bool {
		if (($row['inactive'] ?? false) === true || trim((string)($row['dissolution_date'] ?? '')) !== '') {
			return false;
		}

		$status = strtolower((string)($row['current_status'] ?? ''));
		foreach (['dissolved', 'inactive', 'liquidat', 'closed', 'struck', 'gelöscht', 'radiée'] as $closed) {
			if (str_contains($status, $closed) === true) {
				return false;
			}
		}

		return true;
	}//end isActive()

	/**
	 * The admin-configured OpenCorporates API base URL, without a trailing slash.
	 *
	 * @return string
	 */
	private function apiBase(): string {
		return rtrim($this->appConfig->getValueString(AppIdentity::APP_ID, 'opencorporates.api_base_url', self::DEFAULT_API_BASE), '/');
	}//end apiBase()
}//end class
