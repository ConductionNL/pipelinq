<?php

/**
 * Pipelinq HolidayCalendarService.
 *
 * Loads holiday calendars from bundled JSON resources, evaluates whether
 * a date is a holiday, computes Easter-derived movable holidays, supports
 * lustrum-only holidays (Bevrijdingsdag), and merges tenant overrides.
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Service for evaluating holiday calendars used by SLA deadline math.
 *
 * Calendars ship as JSON resources under `lib/Resources/holidays/`. Each
 * calendar declares fixed-date rules (recurring annually) and computed
 * Easter-offset rules. Tenant administrators can layer overrides — extra
 * closures or year-round Bevrijdingsdag — via the
 * `sla_tenant_holiday_overrides` app-config key (JSON object keyed by
 * calendar name → array of `{date, name}` entries).
 *
 * @spec openspec/changes/archive/2026-06-14-sla-engine-and-escalation/tasks.md#3.2
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class HolidayCalendarService {

	/**
	 * The override key whose closing days every calendar except `none` skips
	 * (the admin page's Feestdagenkalender writes here).
	 */
	public const ALL_CALENDARS = '*';

	/**
	 * In-process cache of parsed calendars.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $cache = [];

	/**
	 * Cached year-resolved holiday date sets keyed by `calendar:year`.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private array $yearCache = [];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App configuration provider.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load a calendar definition by name.
	 *
	 * Returns an empty array (no holidays) when the calendar file is
	 * missing or malformed — caller falls back to "no holidays" rather
	 * than failing the whole deadline computation.
	 *
	 * @param string $calendarName The calendar slug (e.g. nl-feestdagen-rijksoverheid).
	 *
	 * @return array<string, mixed> The parsed calendar definition.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function loadCalendar(string $calendarName): array {
		if ($calendarName === '' || $calendarName === 'none') {
			return ['name' => 'none', 'rules' => [], 'computed' => []];
		}

		if (isset($this->cache[$calendarName]) === true) {
			return $this->cache[$calendarName];
		}

		$this->cache[$calendarName] = $this->readCalendar(calendarName: $calendarName);
		return $this->cache[$calendarName];
	}//end loadCalendar()

	/**
	 * Read a bundled calendar file, or an empty calendar of that name when
	 * the name is not a slug, or the file is missing or cannot be parsed.
	 *
	 * @param string $calendarName The calendar slug.
	 *
	 * @return array<string, mixed> The parsed calendar definition.
	 */
	private function readCalendar(string $calendarName): array {
		// The name comes from an SLA policy or admin config; only a slug may become part of a path.
		if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $calendarName) !== 1) {
			$this->logger->warning(
				'HolidayCalendarService: calendar name is not a slug, falling back to empty',
				['calendar' => $calendarName]
			);
			return self::emptyCalendar(calendarName: $calendarName);
		}

		$path = __DIR__ . '/../Resources/holidays/nl/' . $calendarName . '.json';
		if (file_exists($path) === false) {
			return $this->missingCalendar(calendarName: $calendarName, path: $path);
		}

		try {
			return self::decodeCalendarFile(path: $path);
		} catch (Throwable $e) {
			$this->logger->error(
				'HolidayCalendarService: failed to parse calendar JSON',
				['calendar' => $calendarName, 'error' => $e->getMessage()]
			);
			return self::emptyCalendar(calendarName: $calendarName);
		}
	}//end readCalendar()

	/**
	 * Log a missing calendar file and fall back to an empty calendar.
	 *
	 * @param string $calendarName The calendar slug.
	 * @param string $path         The path that was looked up.
	 *
	 * @return array<string, mixed> The empty calendar.
	 */
	private function missingCalendar(string $calendarName, string $path): array {
		$this->logger->warning(
			'HolidayCalendarService: calendar file not found, falling back to empty',
			['calendar' => $calendarName, 'path' => $path]
		);
		return self::emptyCalendar(calendarName: $calendarName);
	}//end missingCalendar()

	/**
	 * Decode a calendar file.
	 *
	 * @param string $path The calendar file path.
	 *
	 * @return array<string, mixed> The calendar definition.
	 *
	 * @throws RuntimeException When the root is not an object; JsonException on invalid JSON.
	 */
	private static function decodeCalendarFile(string $path): array {
		$raw = file_get_contents($path);
		if ($raw === false) {
			$raw = '{}';
		}

		$data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
		if (is_array($data) === false) {
			throw new RuntimeException('calendar root is not an object');
		}

		return $data;
	}//end decodeCalendarFile()

	/**
	 * An empty calendar definition.
	 *
	 * @param string $calendarName The calendar slug.
	 *
	 * @return array{name: string, rules: array<never>, computed: array<never>} The empty calendar.
	 */
	private static function emptyCalendar(string $calendarName): array {
		return ['name' => $calendarName, 'rules' => [], 'computed' => []];
	}//end emptyCalendar()

	/**
	 * Compose multiple calendars into the union of their holidays.
	 *
	 * @param array<int, string> $calendarNames List of calendar slugs.
	 *
	 * @return array<string, mixed> The merged calendar definition.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function compositeCalendar(array $calendarNames): array {
		$rules = [];
		$computed = [];
		foreach ($calendarNames as $name) {
			$cal = $this->loadCalendar(calendarName: $name);
			$rules = array_merge($rules, $cal['rules'] ?? []);
			$computed = array_merge($computed, $cal['computed'] ?? []);
		}

		return ['name' => implode(',', $calendarNames), 'rules' => $rules, 'computed' => $computed];
	}//end compositeCalendar()

	/**
	 * Check whether the given date is a holiday in the named calendar.
	 *
	 * Composite calendar names are supported via comma separation
	 * (e.g. `nl-feestdagen-rijksoverheid,be-feestdagen`).
	 *
	 * @param string $calendarName The calendar slug (or comma list).
	 * @param DateTimeInterface $date The date to check.
	 *
	 * @return bool True when $date is a recognised holiday.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function isHoliday(string $calendarName, DateTimeInterface $date): bool {
		if ($calendarName === '' || $calendarName === 'none') {
			return false;
		}

		$year = (int)$date->format('Y');
		$cache = $this->resolveYearSet(calendarName: $calendarName, year: $year);

		$key = $date->format('Y-m-d');
		return isset($cache[$key]);
	}//end isHoliday()

	/**
	 * Build (and cache) the set of holiday YYYY-MM-DD strings for a year.
	 *
	 * @param string $calendarName The calendar slug, or comma-separated composite.
	 * @param int $year The calendar year.
	 *
	 * @return array<string, bool> Map of YYYY-MM-DD → true.
	 */
	private function resolveYearSet(string $calendarName, int $year): array {
		$cacheKey = $calendarName . ':' . $year;
		if (isset($this->yearCache[$cacheKey]) === true) {
			return $this->yearCache[$cacheKey];
		}

		$calendarYear = new CalendarYear(calendarName: $calendarName, year: $year);
		$cal = $this->calendarFor(names: $calendarYear->names());

		$set = $this->ruleDates(rules: ($cal['rules'] ?? []), calendarYear: $calendarYear)
			+ $this->computedDates(computed: ($cal['computed'] ?? []), year: $year)
			+ $this->overrideDates(calendarYear: $calendarYear);

		$this->yearCache[$cacheKey] = $set;
		return $set;
	}//end resolveYearSet()

	/**
	 * The calendar definition for a list of names: the single calendar, or
	 * the composite of all of them.
	 *
	 * @param array<int, string> $names The single calendar names.
	 *
	 * @return array<string, mixed> The calendar definition.
	 */
	private function calendarFor(array $names): array {
		$cal = $this->loadCalendar(calendarName: ($names[0] ?? ''));
		if (count($names) > 1) {
			$cal = $this->compositeCalendar(calendarNames: $names);
		}

		return $cal;
	}//end calendarFor()

	/**
	 * The fixed-date holidays of a year.
	 *
	 * @param array<int, array<string, mixed>> $rules        The calendar's fixed-date rules.
	 * @param CalendarYear                     $calendarYear The calendar and year.
	 *
	 * @return array<string, bool> Map of YYYY-MM-DD → true.
	 */
	private function ruleDates(array $rules, CalendarYear $calendarYear): array {
		$set = [];
		foreach ($rules as $rule) {
			if ($this->ruleApplies(rule: $rule, calendarYear: $calendarYear) === true) {
				$set[$calendarYear->year . '-' . $rule['date']] = true;
			}
		}

		return $set;
	}//end ruleDates()

	/**
	 * Whether a fixed-date rule gives a holiday in the year.
	 *
	 * Lustrum-only holidays (Bevrijdingsdag) apply only in years divisible
	 * by 5, unless the tenant enabled them year-round.
	 *
	 * @param array<string, mixed> $rule         The rule.
	 * @param CalendarYear         $calendarYear The calendar and year.
	 *
	 * @return bool True when the rule has a date and applies.
	 */
	private function ruleApplies(array $rule, CalendarYear $calendarYear): bool {
		if (isset($rule['date']) === false) {
			return false;
		}

		if (($rule['lustrum'] ?? false) !== true || ($calendarYear->year % 5) === 0) {
			return true;
		}

		return $this->lustrumOverrideEnabled(calendarName: $calendarYear->calendarName);
	}//end ruleApplies()

	/**
	 * The Easter-based holidays of a year.
	 *
	 * @param array<int, array<string, mixed>> $computed The calendar's Easter-offset rules.
	 * @param int                              $year     The calendar year.
	 *
	 * @return array<string, bool> Map of YYYY-MM-DD → true.
	 */
	private function computedDates(array $computed, int $year): array {
		$set = [];
		foreach ($computed as $rule) {
			$offset = (int)($rule['easterOffset'] ?? 0);
			$sign = '';
			if ($offset >= 0) {
				$sign = '+';
			}

			$date = $this->easterDate(year: $year)->modify($sign . $offset . ' days');
			$set[$date->format('Y-m-d')] = true;
		}

		return $set;
	}//end computedDates()

	/**
	 * The tenant's own holidays for each named calendar.
	 *
	 * Tenant overrides: JSON-encoded { "<calendar>": [{ "date": "Y-m-d" or "MM-DD", "name": "..." }] }.
	 * A month-day date gets the year; an entry without a date is ignored.
	 * Entries under ALL_CALENDARS apply to every calendar except `none`.
	 *
	 * @param CalendarYear $calendarYear The calendar and year.
	 *
	 * @return array<string, bool> Map of date → true.
	 */
	private function overrideDates(CalendarYear $calendarYear): array {
		$overrides = $this->loadTenantOverrides();
		$set = [];
		foreach ($this->overrideKeys(names: $calendarYear->names()) as $singleName) {
			foreach (($overrides[$singleName] ?? []) as $entry) {
				if (isset($entry['date']) === true) {
					$set[$this->overrideKey(raw: (string)$entry['date'], year: $calendarYear->year)] = true;
				}
			}
		}

		return $set;
	}//end overrideDates()

	/**
	 * The override keys a calendar reads: its own names, and ALL_CALENDARS
	 * unless the calendar is `none` (a 24x7 policy skips no closing day).
	 *
	 * @param array<int, string> $names The single calendar names.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
	 */
	private function overrideKeys(array $names): array {
		$named = array_values(array_diff($names, ['none']));
		if ($named === []) {
			return $names;
		}

		return [...$names, self::ALL_CALENDARS];
	}//end overrideKeys()

	/**
	 * The set key of a tenant override date.
	 *
	 * @param string $raw  The override date, "Y-m-d" or "MM-DD".
	 * @param int    $year The calendar year.
	 *
	 * @return string The full date.
	 */
	private function overrideKey(string $raw, int $year): string {
		if (strlen($raw) === 5) {
			return $year . '-' . $raw;
		}

		return $raw;
	}//end overrideKey()

	/**
	 * Whether the tenant has enabled year-round Bevrijdingsdag.
	 *
	 * @param string $calendarName The calendar slug.
	 *
	 * @return bool True when the tenant configured the override.
	 */
	private function lustrumOverrideEnabled(string $calendarName): bool {
		unset($calendarName);
		$value = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_bevrijdingsdag_yearly', 'false');
		return $value === 'true';
	}//end lustrumOverrideEnabled()

	/**
	 * Load tenant-level holiday overrides from app config.
	 *
	 * @return array<string, array<int, array<string, mixed>>> Map of calendar → entries.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
	 */
	public function loadTenantOverrides(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_tenant_holiday_overrides', '');
		if ($raw === '') {
			return [];
		}

		try {
			$decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
			if (is_array($decoded) === false) {
				return [];
			}

			return $decoded;
		} catch (Throwable $e) {
			$this->logger->warning(
				'HolidayCalendarService: tenant overrides JSON malformed, ignoring',
				['error' => $e->getMessage()]
			);
			return [];
		}
	}//end loadTenantOverrides()

	/**
	 * Compute the Gregorian Easter date for the given year using the
	 * anonymous Gregorian algorithm (Meeus/Jones/Butcher).
	 *
	 * Implemented in PHP rather than via the `calendar` extension so the
	 * service works on the canonical openregister images, where the
	 * `ext-calendar` extension is not guaranteed.
	 *
	 * @param int $year The Gregorian year.
	 *
	 * @return DateTimeImmutable Easter Sunday in UTC.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) Single-letter names (a..m) mirror the canonical Meeus/Jones/Butcher formula.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function easterDate(int $year): DateTimeImmutable {
		$a = $year % 19;
		$b = intdiv($year, 100);
		$c = $year % 100;
		$d = intdiv($b, 4);
		$e = $b % 4;
		$f = intdiv(($b + 8), 25);
		$g = intdiv(($b - $f + 1), 3);
		$h = ((19 * $a) + $b - $d - $g + 15) % 30;
		$i = intdiv($c, 4);
		$k = $c % 4;
		$l = (32 + (2 * $e) + (2 * $i) - $h - $k) % 7;
		$m = intdiv(($a + (11 * $h) + (22 * $l)), 451);
		$month = intdiv(($h + $l - (7 * $m) + 114), 31);
		$day = (($h + $l - (7 * $m) + 114) % 31) + 1;

		return new DateTimeImmutable(
			sprintf('%04d-%02d-%02d', $year, $month, $day),
			new DateTimeZone('UTC')
		);
	}//end easterDate()
}//end class
