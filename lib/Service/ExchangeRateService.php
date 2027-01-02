<?php

/**
 * Pipelinq ExchangeRateService.
 *
 * Converts deal amounts into the org reporting currency for forecast roll-ups.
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
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ExchangeRateServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Override;

/**
 * Currency normalization for forecast roll-ups (ISO 4217).
 *
 * The reporting currency and the per-currency rate table are org-configurable
 * via app config. Rates express "units of reporting currency per 1 unit of the
 * source currency". An unknown source currency falls back to a 1:1 rate so a
 * roll-up never silently drops a deal's value.
 *
 * A rate resolves from, in order: an administrator override, shillinq's
 * newest rate for the pair, the ECB daily rate integriq keeps, and the
 * hand-kept table. Every resolved rate
 * carries its source and date, and is flagged stale past a set age.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
class ExchangeRateService implements ExchangeRateServiceInterface {

	/**
	 * The forecast's former reporting-currency key, read only when the setup
	 * wizard's key is unset so an instance that set it keeps its value.
	 *
	 * @var string
	 */
	public const LEGACY_REPORTING_CURRENCY_KEY = 'forecast_reporting_currency';

	/**
	 * Default reporting currency when none is configured.
	 *
	 * @var string
	 */
	public const REPORTING_CURRENCY_DEFAULT = 'EUR';

	/**
	 * Default stale limit in days.
	 *
	 * @var int
	 */
	public const MAX_RATE_AGE_DEFAULT = 7;

	public const SOURCE_SAME = 'same';
	public const SOURCE_OVERRIDE = 'override';
	public const SOURCE_SHILLINQ = 'shillinq';
	public const SOURCE_ECB = 'ecb';
	public const SOURCE_TABLE = 'manual';
	public const SOURCE_NONE = 'none';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ShillinqFxRateReader|null $fleetRates Shillinq's rates, when available.
	 * @param ITimeFactory|null $timeFactory The clock for the stale check.
	 * @param RateOverrideStore|null $overrides The fixed rates and typed dates.
	 * @param EcbRateReader|null $ecbRates The ECB rates integriq keeps, when available.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ?ShillinqFxRateReader $fleetRates = null,
		private ?ITimeFactory $timeFactory = null,
		private ?RateOverrideStore $overrides = null,
		private ?EcbRateReader $ecbRates = null,
	) {
	}//end __construct()

	/**
	 * The fixed rates and the typed dates of the rate table.
	 *
	 * @return RateOverrideStore The store.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-an-administrator-can-override-a-rate-on-purpose-req-dxr-003
	 */
	#[Override]
	public function overrideStore(): RateOverrideStore {
		$this->overrides ??= new RateOverrideStore(appConfig: $this->appConfig, timeFactory: $this->timeFactory);
		return $this->overrides;
	}//end overrideStore()

	/**
	 * Resolve the org reporting currency (ISO 4217).
	 *
	 * @return string The reporting currency code.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
	 */
	#[Override]
	public function getReportingCurrency(): string {
		foreach ([self::REPORTING_CURRENCY_KEY, self::LEGACY_REPORTING_CURRENCY_KEY] as $key) {
			$currency = strtoupper(trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, '')));
			if ($currency !== '') {
				return $currency;
			}
		}

		return self::REPORTING_CURRENCY_DEFAULT;
	}//end getReportingCurrency()

	/**
	 * Convert an amount from a source currency into the reporting currency.
	 *
	 * @param float $amount The amount in the source currency.
	 * @param string|null $currency The ISO 4217 source currency (null/empty = reporting currency).
	 *
	 * @return float The amount in the reporting currency, rounded to 2 decimals.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
	 */
	public function toReportingCurrency(float $amount, ?string $currency): float {
		return $this->convert(amount: $amount, currency: $currency)['amount'];
	}//end toReportingCurrency()

	/**
	 * Convert an amount and say at which rate, from where and of which day.
	 *
	 * @param float $amount The amount in the source currency.
	 * @param string|null $currency The ISO 4217 source currency (null/empty = reporting currency).
	 *
	 * @return array{amount: float, currency: string, reportingCurrency: string, rate: float, source: string,
	 *     origin: string|null, rateDate: string|null, reason: string|null, stale: bool}
	 *         The converted amount (2 decimals) and the rate's metadata.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-a-stale-rate-is-shown-as-stale-req-dxr-002
	 */
	#[Override]
	public function convert(float $amount, ?string $currency): array {
		$resolved = $this->resolve(currency: $currency);
		return ['amount' => round($amount * $resolved['rate'], 2)] + $resolved;
	}//end convert()

	/**
	 * Resolve the rate for one currency: override, shillinq, ECB, then the table.
	 *
	 * A currency with no rate anywhere converts 1:1 with source `none`, so a
	 * roll-up never drops a deal's value and the screen can say why.
	 *
	 * @param string|null $currency The ISO 4217 source currency (null/empty = reporting currency).
	 *
	 * @return array{currency: string, reportingCurrency: string, rate: float, source: string,
	 *     origin: string|null, rateDate: string|null, reason: string|null, stale: bool}
	 *         Units of reporting currency per 1 unit, with source and date.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-rates-come-from-the-fleets-rate-store-before-the-hand-kept-table-req-dxr-001
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-a-stale-rate-is-shown-as-stale-req-dxr-002
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-an-administrator-can-override-a-rate-on-purpose-req-dxr-003
	 */
	public function resolve(?string $currency): array {
		$reporting = $this->getReportingCurrency();
		$code = strtoupper(trim((string)$currency));
		if ($code === '') {
			$code = $reporting;
		}

		$found = $this->findRate(currency: $code, reporting: $reporting);
		$found['stale'] = $this->isStale(rateDate: $found['rateDate']);

		return ['currency' => $code, 'reportingCurrency' => $reporting] + $found;
	}//end resolve()

	/**
	 * The resolved rate of every currency the forecast knows a rate for.
	 *
	 * @param array<int, string> $extra Further currencies to include (for example the deals' currencies).
	 *
	 * @return array<string, array<string, mixed>> Currency => resolved rate, sorted by code,
	 *         the reporting currency left out.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-a-stale-rate-is-shown-as-stale-req-dxr-002
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-an-administrator-can-override-a-rate-on-purpose-req-dxr-003
	 */
	#[Override]
	public function describeRates(array $extra = []): array {
		$reporting = $this->getReportingCurrency();
		$codes = array_merge(array_keys($this->getRates()), array_keys($this->overrideStore()->getOverrides()), $extra);

		$rates = [];
		foreach ($codes as $code) {
			$code = strtoupper(trim((string)$code));
			if (preg_match('/^[A-Z]{3}$/', $code) === 1 && $code !== $reporting && isset($rates[$code]) === false) {
				$rates[$code] = $this->resolve(currency: $code);
			}
		}

		ksort($rates);
		return $rates;
	}//end describeRates()

	/**
	 * The stale limit in days (default 7 when unset or not positive).
	 *
	 * @return int Days.
	 *
	 * @spec openspec/changes/pipeline-live-exchange-rates/specs/deal-exchange-rates/spec.md#requirement-a-stale-rate-is-shown-as-stale-req-dxr-002
	 */
	#[Override]
	public function getMaxRateAgeDays(): int {
		$days = $this->appConfig->getValueInt(AppIdentity::APP_ID, self::MAX_RATE_AGE_KEY, self::MAX_RATE_AGE_DEFAULT);
		if ($days < 1) {
			return self::MAX_RATE_AGE_DEFAULT;
		}

		return $days;
	}//end getMaxRateAgeDays()

	/**
	 * The rate table: units of reporting currency per 1 unit of each currency.
	 *
	 * @return array<string, float> Currency code => rate, sorted by code.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
	 */
	#[Override]
	public function getRates(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, self::RATES_KEY, '');
		$table = json_decode($raw, true);
		if (is_array($table) === false) {
			return [];
		}

		$rates = [];
		foreach ($table as $code => $rate) {
			if (is_numeric($rate) === true && (float)$rate > 0) {
				$rates[strtoupper(trim((string)$code))] = (float)$rate;
			}
		}

		ksort($rates);
		return $rates;
	}//end getRates()

	/**
	 * Validate a rate table an administrator submits.
	 *
	 * @param array<mixed, mixed> $input Currency code => rate.
	 *
	 * @return array<string, float> The table, codes upper-cased and sorted.
	 *
	 * @throws InvalidArgumentException When a code is not ISO 4217 shaped or a rate is not positive.
	 *
	 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-004-05
	 */
	#[Override]
	public function normaliseRates(array $input): array {
		$rates = [];
		foreach ($input as $code => $rate) {
			$currency = strtoupper(trim((string)$code));
			if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
				throw new InvalidArgumentException("'{$code}' is not a three-letter currency code.");
			}

			if (is_numeric($rate) === false || (float)$rate <= 0) {
				throw new InvalidArgumentException("The rate for {$currency} must be a number above zero.");
			}

			$rates[$currency] = (float)$rate;
		}

		ksort($rates);
		return $rates;
	}//end normaliseRates()

	/**
	 * Find the rate of a currency other than the reporting currency.
	 *
	 * @param string $currency The upper-cased source currency.
	 * @param string $reporting The reporting currency.
	 *
	 * @return array{rate: float, source: string, origin: string|null, rateDate: string|null, reason: string|null} The rate.
	 */
	private function findRate(string $currency, string $reporting): array {
		if ($currency === $reporting) {
			return ['rate' => 1.0, 'source' => self::SOURCE_SAME, 'origin' => null, 'rateDate' => null, 'reason' => null];
		}

		return $this->overrideRate(currency: $currency)
			?? $this->fleetRate(currency: $currency, reporting: $reporting)
			?? $this->ecbRate(currency: $currency, reporting: $reporting)
			?? $this->tableRate(currency: $currency)
			?? ['rate' => 1.0, 'source' => self::SOURCE_NONE, 'origin' => null, 'rateDate' => null, 'reason' => null];
	}//end findRate()

	/**
	 * The rate an administrator set by hand for the currency, or null.
	 *
	 * @param string $currency The upper-cased source currency.
	 *
	 * @return array{rate: float, source: string, origin: string|null, rateDate: string|null, reason: string|null}|null The rate.
	 */
	private function overrideRate(string $currency): ?array {
		$override = ($this->overrideStore()->getOverrides()[$currency] ?? null);
		if ($override === null) {
			return null;
		}

		return [
			'rate' => $override['rate'],
			'source' => self::SOURCE_OVERRIDE,
			'origin' => null,
			'rateDate' => $override['date'],
			'reason' => $override['reason'],
		];
	}//end overrideRate()

	/**
	 * The fleet's rate for the pair, or null.
	 *
	 * @param string $currency  The upper-cased source currency.
	 * @param string $reporting The reporting currency.
	 *
	 * @return array{rate: float, source: string, origin: string|null, rateDate: string|null, reason: string|null}|null The rate.
	 */
	private function fleetRate(string $currency, string $reporting): ?array {
		$fleet = $this->fleetRates?->rateFor(from: $currency, to: $reporting);
		if ($fleet === null) {
			return null;
		}

		return [
			'rate' => $fleet['rate'],
			'source' => self::SOURCE_SHILLINQ,
			'origin' => $fleet['origin'],
			'rateDate' => $fleet['date'],
			'reason' => null,
		];
	}//end fleetRate()

	/**
	 * The ECB daily rate integriq keeps for the pair, or null.
	 *
	 * @param string $currency  The upper-cased source currency.
	 * @param string $reporting The reporting currency.
	 *
	 * @return array{rate: float, source: string, origin: string|null, rateDate: string|null, reason: string|null}|null The rate.
	 */
	private function ecbRate(string $currency, string $reporting): ?array {
		$today = $this->overrideStore()->today()->format('Y-m-d');
		$ecb = $this->ecbRates?->rateFor(from: $currency, to: $reporting, day: $today);
		if ($ecb === null) {
			return null;
		}

		return [
			'rate' => $ecb['rate'],
			'source' => self::SOURCE_ECB,
			'origin' => EcbRateReader::SOURCE,
			'rateDate' => $ecb['date'],
			'reason' => null,
		];
	}//end ecbRate()

	/**
	 * The rate typed into the rate table, or null.
	 *
	 * @param string $currency The upper-cased source currency.
	 *
	 * @return array{rate: float, source: string, origin: string|null, rateDate: string|null, reason: string|null}|null The rate.
	 */
	private function tableRate(string $currency): ?array {
		$typed = $this->getRates()[$currency] ?? null;
		if ($typed === null) {
			return null;
		}

		return [
			'rate' => $typed,
			'source' => self::SOURCE_TABLE,
			'origin' => null,
			'rateDate' => ($this->overrideStore()->getRateDates()[$currency] ?? null),
			'reason' => null,
		];
	}//end tableRate()

	/**
	 * Whether a rate's date is older than the stale limit.
	 *
	 * @param string|null $rateDate The rate's date `YYYY-MM-DD`, or null when unknown.
	 *
	 * @return bool True when stale; a rate without a date is not flagged.
	 */
	private function isStale(?string $rateDate): bool {
		if ($rateDate === null) {
			return false;
		}

		try {
			$date = new DateTimeImmutable($rateDate);
		} catch (Exception) {
			return false;
		}

		$age = (int)$date->diff($this->overrideStore()->today())->format('%r%a');
		return $age > $this->getMaxRateAgeDays();
	}//end isStale()
}//end class
