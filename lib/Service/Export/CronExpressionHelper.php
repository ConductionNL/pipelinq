<?php

/**
 * Pipelinq CronExpressionHelper.
 *
 * Lightweight 5-field UNIX cron parser/validator with shortcut support and a
 * Dutch/English human-readable preview, used to validate export-job schedules
 * server-side (the source of truth — the frontend preview is convenience only).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\Contracts\CronExpressionHelperInterface;
use Override;

/**
 * Validates and describes 5-field UNIX cron expressions and @-shortcuts.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) A complete cron field parser
 *  (ranges, lists, steps, shortcuts, dom/dow OR-semantics) is inherently
 *  branchy; the surface is small and fully unit-tested.
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)     See class note — per-field
 *  matching and the human-readable preview enumerate many small cases.
 * @SuppressWarnings(PHPMD.NPathComplexity)          See class note.
 * @SuppressWarnings(PHPMD.ElseExpression)           The else mirrors the cron range/step
 *  parser's two symmetric branches and reads clearer than an early return here.
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-002
 */
class CronExpressionHelper implements CronExpressionHelperInterface {
	/**
	 * Supported @-shortcuts mapped to their 5-field equivalents.
	 *
	 * @var array<string, string>
	 */
	private const SHORTCUTS = [
		'@hourly' => '0 * * * *',
		'@daily' => '0 0 * * *',
		'@weekly' => '0 0 * * 0',
		'@monthly' => '0 0 1 * *',
		'@yearly' => '0 0 1 1 *',
	];

	/**
	 * Preview texts per shape and locale; {time} is the HH:MM of the schedule.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const DESCRIPTIONS = [
		'hourly' => ['en' => 'Every hour', 'nl' => 'Elk uur'],
		'daily' => ['en' => 'Every day at {time}', 'nl' => 'Elke dag om {time}'],
		'weekly' => ['en' => 'Every {day} at {time}', 'nl' => 'Elke {day} om {time}'],
	];

	/**
	 * Weekday names per locale, by cron day-of-week value (0 and 7 are Sunday).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const DAY_NAMES = [
		'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
		'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag'],
	];

	/**
	 * Day-of-week field values with a fixed-time preview: every day, or one
	 * weekday (0 and 7 are Sunday).
	 *
	 * @var array<int|string, string>
	 */
	private const DAY_OF_WEEK_SHAPES = [
		'*' => 'daily',
		'0' => 'weekly',
		'1' => 'weekly',
		'2' => 'weekly',
		'3' => 'weekly',
		'4' => 'weekly',
		'5' => 'weekly',
		'6' => 'weekly',
		'7' => 'weekly',
	];

	/**
	 * Inclusive value bounds per cron field (minute, hour, dom, month, dow).
	 *
	 * @var array<int, array{0: int, 1: int}>
	 */
	private const BOUNDS = [
		[0, 59],
		[0, 23],
		[1, 31],
		[1, 12],
		[0, 7],
	];

	/**
	 * Whether a cron expression (5-field or @-shortcut) is syntactically valid.
	 *
	 * @param string $expression The cron expression.
	 *
	 * @return bool True when valid.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-002
	 */
	public function isValid(string $expression): bool {
		$expression = trim($expression);
		if ($expression === '') {
			return false;
		}

		if (isset(self::SHORTCUTS[strtolower($expression)]) === true) {
			return true;
		}

		$fields = $this->fiveFields(expression: $expression);
		if ($fields === null) {
			return false;
		}

		foreach ($fields as $index => $field) {
			if ($this->isFieldValid(field: $field, bounds: self::BOUNDS[$index]) === false) {
				return false;
			}
		}

		return true;
	}//end isValid()

	/**
	 * The whitespace-separated fields of an expression, or null unless there are exactly five.
	 *
	 * @param string $expression The trimmed cron expression.
	 *
	 * @return array<int, string>|null
	 */
	private function fiveFields(string $expression): ?array {
		$fields = preg_split('/\s+/', $expression);
		if ($fields === false || count($fields) !== 5) {
			return null;
		}

		return $fields;
	}//end fiveFields()

	/**
	 * Normalise an expression to its canonical 5-field form (shortcuts expanded).
	 *
	 * @param string $expression The cron expression.
	 *
	 * @return string The 5-field expression, or the trimmed input when unknown.
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
	 */
	public function normalize(string $expression): string {
		$expression = trim($expression);
		$lower = strtolower($expression);
		if (isset(self::SHORTCUTS[$lower]) === true) {
			return self::SHORTCUTS[$lower];
		}

		return $expression;
	}//end normalize()

	/**
	 * Build a short human-readable preview of a cron expression.
	 *
	 * Recognises the common "every day at HH:MM" / "every hour" / "every
	 * Monday at HH:MM" shapes; falls back to echoing the canonical expression
	 * for complex ones.
	 *
	 * @param string $expression The cron expression.
	 * @param string $locale 'nl' or 'en' (defaults to English).
	 *
	 * @return string The human-readable description.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-002
	 * @spec openspec/specs/report-periods-and-delivery/spec.md#REQ-RPD-003
	 */
	public function describe(string $expression, string $locale = 'en'): string {
		$fields = $this->fieldsOf(expression: $expression);
		if ($fields === null) {
			return '';
		}

		$shape = $this->shapeOf(fields: $fields);
		if ($shape === null) {
			return $this->normalize(expression: $expression);
		}

		$language = 'en';
		if (isset(self::DAY_NAMES[$locale]) === true) {
			$language = $locale;
		}

		$time = sprintf('%02d:%02d', (int)$fields[1], (int)$fields[0]);
		$day  = (self::DAY_NAMES[$language][(int)$fields[4]] ?? '');
		return str_replace(['{time}', '{day}'], [$time, $day], self::DESCRIPTIONS[$shape][$language]);
	}//end describe()

	/**
	 * The preview shape of a 5-field expression: hourly, daily or weekly on
	 * Sunday at a fixed time, or null for any other schedule.
	 *
	 * @param array<int, string> $fields Minute, hour, day of month, month, day of week.
	 *
	 * @return string|null A key of DESCRIPTIONS.
	 */
	private function shapeOf(array $fields): ?string {
		[$minute, $hour, $dom, $month, $dow] = $fields;
		if ($dom !== '*' || $month !== '*') {
			return null;
		}

		if ($minute === '0' && $hour === '*' && $dow === '*') {
			return 'hourly';
		}

		return $this->fixedTimeShape(minute: $minute, hour: $hour, dow: $dow);
	}//end shapeOf()

	/**
	 * The daily/weekly preview shape of a schedule that fires at a fixed time.
	 *
	 * @param string $minute The minute field.
	 * @param string $hour   The hour field.
	 * @param string $dow    The day-of-week field.
	 *
	 * @return string|null A key of DESCRIPTIONS, or null when the time is not fixed.
	 */
	private function fixedTimeShape(string $minute, string $hour, string $dow): ?string {
		if (ctype_digit($minute) === false || ctype_digit($hour) === false) {
			return null;
		}

		return (self::DAY_OF_WEEK_SHAPES[$dow] ?? null);
	}//end fixedTimeShape()

	/**
	 * Whether a cron expression matches a given minute.
	 *
	 * Evaluates all five fields against the supplied time (truncated to the
	 * minute). Day-of-month and day-of-week use cron's OR semantics only when
	 * both are restricted; otherwise the restricted field applies.
	 *
	 * @param string $expression The cron expression.
	 * @param \DateTimeInterface $when The instant to test.
	 *
	 * @return bool True when the schedule fires at this minute.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-004-01
	 */
	#[Override]
	public function isDue(string $expression, \DateTimeInterface $when): bool {
		$fields = $this->fieldsOf(expression: $expression);
		if ($fields === null) {
			return false;
		}

		return ($this->dayMatches(fields: $fields, when: $when) === true
			&& $this->fieldMatches(field: $fields[1], candidate: [(int)$when->format('G'), self::BOUNDS[1]]) === true
			&& $this->fieldMatches(field: $fields[0], candidate: [(int)$when->format('i'), self::BOUNDS[0]]) === true);
	}//end isDue()

	/**
	 * The first minute after a moment at which a cron expression fires.
	 *
	 * Parses the expression once and steps a day at a time while the day does
	 * not match, an hour at a time while the hour does not, then by the minute.
	 *
	 * @param string $expression The cron expression.
	 * @param \DateTimeInterface $from The moment after which to look.
	 * @param int $horizonDays How far ahead to look.
	 *
	 * @return DateTimeImmutable|null The next firing minute, or null when the
	 *                                  expression is invalid or never fires in the horizon.
	 *
	 * @spec openspec/specs/bi-export-board/spec.md#requirement-a-job-shows-its-last-run-and-its-next-run
	 */
	#[Override]
	public function nextRunAfter(string $expression, \DateTimeInterface $from, int $horizonDays=400): ?DateTimeImmutable {
		$fields = $this->fieldsOf(expression: $expression);
		if ($fields === null) {
			return null;
		}

		return $this->firstFiring(fields: $fields, window: $this->searchWindow(from: $from, horizonDays: $horizonDays));
	}//end nextRunAfter()

	/**
	 * The first minute in a search window at which the cron fields fire.
	 *
	 * @param array<int, string>                                $fields The five cron fields.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window Where the search starts and gives up.
	 *
	 * @return DateTimeImmutable|null The firing minute, or null when none is in the window.
	 */
	private function firstFiring(array $fields, array $window): ?DateTimeImmutable {
		[$when, $limit] = $window;
		while ($when <= $limit) {
			$next = $this->nextCandidate(fields: $fields, when: $when);
			if ($next === null) {
				return $when;
			}

			$when = $next;
		}

		return null;
	}//end firstFiring()

	/**
	 * Where the search starts (the next whole minute after the start, in its
	 * time zone) and where it gives up.
	 *
	 * @param \DateTimeInterface $from        The start.
	 * @param int                $horizonDays How many days to search.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
	 */
	private function searchWindow(\DateTimeInterface $from, int $horizonDays): array {
		$start = (new DateTimeImmutable('now', $from->getTimezone()))->setTimestamp($from->getTimestamp());
		$when  = $start->setTime((int)$start->format('G'), (int)$start->format('i'))->modify('+1 minute');

		return [$when, $start->modify('+'.$horizonDays.' days')];
	}//end searchWindow()

	/**
	 * The next moment worth trying after a candidate that does not match:
	 * the next day at midnight when the day is wrong, the next whole hour
	 * when the hour is wrong, the next minute otherwise; null when the
	 * candidate matches.
	 *
	 * @param array<int, string> $fields The five cron fields.
	 * @param DateTimeImmutable  $when   The candidate.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function nextCandidate(array $fields, DateTimeImmutable $when): ?DateTimeImmutable {
		if ($this->dayMatches(fields: $fields, when: $when) === false) {
			return $when->modify('+1 day')->setTime(0, 0);
		}

		if ($this->fieldMatches(field: $fields[1], candidate: [(int)$when->format('G'), self::BOUNDS[1]]) === false) {
			return $when->setTime((int)$when->format('G'), 0)->modify('+1 hour');
		}

		if ($this->fieldMatches(field: $fields[0], candidate: [(int)$when->format('i'), self::BOUNDS[0]]) === true) {
			return null;
		}

		return $when->modify('+1 minute');
	}//end nextCandidate()

	/**
	 * The five fields of a valid expression, or null.
	 *
	 * @param string $expression The cron expression.
	 *
	 * @return array<int, string>|null Minute, hour, day of month, month, day of week.
	 */
	private function fieldsOf(string $expression): ?array {
		if ($this->isValid(expression: $expression) === false) {
			return null;
		}

		$fields = preg_split('/\s+/', $this->normalize(expression: $expression));
		if ($fields === false || count($fields) !== 5) {
			return null;
		}

		return $fields;
	}//end fieldsOf()

	/**
	 * Whether the month and the day fields match a date.
	 *
	 * Day of month and day of week use cron's OR semantics only when both are
	 * restricted; otherwise the restricted field applies.
	 *
	 * @param array<int, string> $fields The five fields.
	 * @param \DateTimeInterface $when The date.
	 *
	 * @return bool True when the date matches.
	 */
	private function dayMatches(array $fields, \DateTimeInterface $when): bool {
		[, , $dom, $month, $dow] = $fields;

		if ($this->fieldMatches(field: $month, candidate: [(int)$when->format('n'), self::BOUNDS[3]]) === false) {
			return false;
		}

		$domOk = $this->fieldMatches(field: $dom, candidate: [(int)$when->format('j'), self::BOUNDS[2]]);
		$dowOk = $this->dowMatches(field: $dow, value: (int)$when->format('w'));

		if ($dom !== '*' && $dow !== '*') {
			return ($domOk === true || $dowOk === true);
		}

		return ($domOk === true && $dowOk === true);
	}//end dayMatches()

	/**
	 * Whether a single value matches a cron field.
	 *
	 * @param string                                $field     The field text.
	 * @param array{0: int, 1: array{0: int, 1: int}} $candidate The value to test and the field's inclusive bounds.
	 *
	 * @return bool True when the value matches.
	 */
	private function fieldMatches(string $field, array $candidate): bool {
		if ($field === '*') {
			return true;
		}

		foreach (explode(',', $field) as $part) {
			if ($this->partMatches(part: $part, candidate: $candidate) === true) {
				return true;
			}
		}

		return false;
	}//end fieldMatches()

	/**
	 * Day-of-week match treating both 0 and 7 as Sunday.
	 *
	 * @param string $field The dow field.
	 * @param int $value The PHP day-of-week (0=Sunday).
	 *
	 * @return bool True when the day matches.
	 */
	private function dowMatches(string $field, int $value): bool {
		if ($this->fieldMatches(field: $field, candidate: [$value, self::BOUNDS[4]]) === true) {
			return true;
		}

		// Sunday is both 0 and 7 in cron.
		if ($value === 0) {
			return $this->fieldMatches(field: $field, candidate: [7, self::BOUNDS[4]]);
		}

		return false;
	}//end dowMatches()

	/**
	 * Whether a value matches a single field part (handles * /step, ranges).
	 *
	 * @param string                                $part      The field part.
	 * @param array{0: int, 1: array{0: int, 1: int}} $candidate The value to test and the field's inclusive bounds.
	 *
	 * @return bool True when the value matches.
	 */
	private function partMatches(string $part, array $candidate): bool {
		[$value, $bounds] = $candidate;
		$split = $this->splitStep(part: $part);
		if ($split === null) {
			return false;
		}

		$range = $this->rangeOf(range: $split[0], bounds: $bounds);
		if ($range === null || $value < $range[0] || $value > $range[1]) {
			return false;
		}

		return ((($value - $range[0]) % $split[1]) === 0);
	}//end partMatches()

	/**
	 * Split a field part into its range and its step (1 without a step suffix).
	 *
	 * @param string $part The field part.
	 *
	 * @return array{0: string, 1: int}|null Null when the step is not a positive integer.
	 */
	private function splitStep(string $part): ?array {
		if (str_contains($part, '/') === false) {
			return [$part, 1];
		}

		[$range, $stepText] = explode('/', $part, 2);
		if (ctype_digit($stepText) === false || (int)$stepText < 1) {
			return null;
		}

		return [$range, (int)$stepText];
	}//end splitStep()

	/**
	 * The inclusive low and high value of a range: a wildcard, `a-b` or one integer.
	 *
	 * @param string $range The range text, without a step suffix.
	 * @param array{0: int, 1: int} $bounds The field bounds a wildcard spans.
	 *
	 * @return array{0: int, 1: int}|null Null when the range is not numeric.
	 */
	private function rangeOf(string $range, array $bounds): ?array {
		if ($range === '*') {
			return $bounds;
		}

		$ends = explode('-', $range, 2);
		if (count($ends) === 1) {
			$ends[] = $range;
		}

		if (ctype_digit($ends[0]) === false || ctype_digit($ends[1]) === false) {
			return null;
		}

		return [(int)$ends[0], (int)$ends[1]];
	}//end rangeOf()

	/**
	 * Validate one cron field against inclusive bounds.
	 *
	 * Accepts a wildcard, a step suffix, comma lists, ranges `a-b`, and single
	 * integers within bounds.
	 *
	 * @param string $field The field text.
	 * @param array{0: int, 1: int} $bounds The inclusive [min, max] bounds.
	 *
	 * @return bool True when the field is valid.
	 */
	private function isFieldValid(string $field, array $bounds): bool {
		if ($field === '*') {
			return true;
		}

		foreach (explode(',', $field) as $part) {
			if ($this->isFieldPartValid(part: $part, bounds: $bounds) === false) {
				return false;
			}
		}

		return true;
	}//end isFieldValid()

	/**
	 * Validate a single comma-separated cron field part.
	 *
	 * @param string $part The field part.
	 * @param array{0: int, 1: int} $bounds The inclusive bounds.
	 *
	 * @return bool True when valid.
	 */
	private function isFieldPartValid(string $part, array $bounds): bool {
		$split = $this->splitStep(part: $part);
		if ($split === null) {
			return false;
		}

		$range = $this->rangeOf(range: $split[0], bounds: $bounds);
		return $range !== null && $range[0] >= $bounds[0] && $range[1] <= $bounds[1] && $range[0] <= $range[1];
	}//end isFieldPartValid()
}//end class
