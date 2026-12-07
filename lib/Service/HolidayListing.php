<?php

/**
 * Pipelinq HolidayListing.
 *
 * The holidays and own closing days of the coming months, named, as the
 * admin page's Feestdagenkalender lists them.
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;

/**
 * Lists the default calendar's holidays and the own closing days in a window.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */
class HolidayListing {

	/**
	 * The calendar used when nothing is configured.
	 */
	public const DEFAULT_CALENDAR = 'nl-feestdagen-rijksoverheid';

	/**
	 * Constructor.
	 *
	 * @param HolidayCalendarService $holidays  Calendar rules, Easter and the overrides.
	 * @param IAppConfig             $appConfig The instance's default calendar.
	 */
	public function __construct(
		private readonly HolidayCalendarService $holidays,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The default calendar and the days from $from up to a year later.
	 *
	 * @param DateTimeImmutable $from The first day of the window.
	 *
	 * @return array{calendar: string, days: array<int, array{date: string, name: string, kind: string}>}
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
	 */
	public function upcoming(DateTimeImmutable $from): array {
		$calendar = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_default_holiday_calendar', self::DEFAULT_CALENDAR);
		$start    = $from->format('Y-m-d');
		$end      = $from->modify('+1 year')->format('Y-m-d');

		$days = [];
		foreach ([(int) $from->format('Y'), ((int) $from->format('Y') + 1)] as $year) {
			$days = [...$days, ...$this->nationalDays(calendar: $calendar, year: $year), ...$this->ownDays(year: $year)];
		}

		$inWindow = array_values(
			array_filter(
				$days,
				static fn (array $day): bool => $day['date'] >= $start && $day['date'] < $end
			)
		);
		usort($inWindow, static fn (array $a, array $b): int => [$a['date'], $a['kind']] <=> [$b['date'], $b['kind']]);

		return ['calendar' => $calendar, 'days' => $this->unique(days: $inWindow)];
	}//end upcoming()

	/**
	 * The calendar's named holidays of a year that the engine skips.
	 *
	 * @param string $calendar The calendar slug.
	 * @param int    $year     The year.
	 *
	 * @return array<int, array{date: string, name: string, kind: string}>
	 */
	private function nationalDays(string $calendar, int $year): array {
		$definition = $this->holidays->loadCalendar(calendarName: $calendar);
		$days       = [];
		foreach (($definition['rules'] ?? []) as $rule) {
			if (isset($rule['date']) === true) {
				$days[] = ['date' => $year . '-' . $rule['date'], 'name' => (string) ($rule['name'] ?? '')];
			}
		}

		$easter = $this->holidays->easterDate(year: $year);
		foreach (($definition['computed'] ?? []) as $rule) {
			$offset = (int) ($rule['easterOffset'] ?? 0);
			$days[] = ['date' => $easter->modify(sprintf('%+d days', $offset))->format('Y-m-d'), 'name' => (string) ($rule['name'] ?? '')];
		}

		$skipped = array_filter(
			$days,
			fn (array $day): bool => $this->holidays->isHoliday($calendar, new DateTimeImmutable($day['date']))
		);

		return array_map(static fn (array $day): array => [...$day, 'kind' => 'national'], array_values($skipped));
	}//end nationalDays()

	/**
	 * The own closing days (override key ALL_CALENDARS) of a year.
	 *
	 * @param int $year The year.
	 *
	 * @return array<int, array{date: string, name: string, kind: string}>
	 */
	private function ownDays(int $year): array {
		$entries = ($this->holidays->loadTenantOverrides()[HolidayCalendarService::ALL_CALENDARS] ?? []);
		$days    = [];
		foreach ((array) $entries as $entry) {
			$date = (string) ($entry['date'] ?? '');
			if (strlen($date) === 5) {
				$date = $year . '-' . $date;
			}

			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
				$days[] = ['date' => $date, 'name' => (string) ($entry['name'] ?? ''), 'kind' => 'own'];
			}
		}

		return $days;
	}//end ownDays()

	/**
	 * Drop repeats of the same date and kind (a dated own day read for two years).
	 *
	 * @param array<int, array{date: string, name: string, kind: string}> $days The days, sorted.
	 *
	 * @return array<int, array{date: string, name: string, kind: string}>
	 */
	private function unique(array $days): array {
		$seen = [];
		$out  = [];
		foreach ($days as $day) {
			$key = $day['date'] . '|' . $day['kind'] . '|' . $day['name'];
			if (isset($seen[$key]) === false) {
				$seen[$key] = true;
				$out[]      = $day;
			}
		}

		return $out;
	}//end unique()
}//end class
