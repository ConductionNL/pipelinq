<?php

/**
 * A fake report engine for the lead-pipeline parity test.
 *
 * It reads the sections of the shipped `lead-pipeline` template the way
 * OpenRegister's engine does on the Nextcloud 35 stack (rendered there on
 * 1 Jan 2027): a date window on `dateField` (`none` for none), `filters`
 * with `in` and `$param`, a `condition` of `!=`, `=` and `IS NOT NULL` terms
 * joined by AND, grouped sections with a metrics list, metric sections with
 * one expression, and a histogram of whole days between two dates. It knows
 * only the expression forms this template uses: COUNT(*), COUNT(cond),
 * SUM(field), SUM(field, cond), SUMPRODUCT(a, b) and DATEDIFF(a, b, 'days'),
 * joined by + - * / and numbers. A form it does not know fails the test.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/lead-pipeline-report-template/specs/commercial-dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;

/**
 * Renders the lead-pipeline template's sections over rows in memory.
 */
final class LeadPipelineTemplateEngineFake {

	/**
	 * The fake engine over a fixture.
	 *
	 * @param array<int, array<string, mixed>> $rows       The objects, as the engine reads them.
	 * @param array{from: string, to: string}  $period     The period of the render.
	 * @param array<string, mixed>             $parameters The template parameters that have a value.
	 * @param int                              $today      The moment TODAY stands for, as a timestamp.
	 */
	public function __construct(
		private readonly array $rows,
		private readonly array $period,
		private readonly array $parameters,
		private readonly int $today,
	) {
	}//end __construct()

	/**
	 * Every section of the template, by key.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return array<string, mixed> Per section key: a table (grouped), a value (metric) or bucket counts (histogram).
	 */
	public function render(array $template): array {
		$out = [];
		foreach ((array) $template['sections'] as $section) {
			$rows = $this->rowsOf(section: $section);
			$out[(string) $section['key']] = match ((string) $section['type']) {
				'grouped'   => $this->grouped(section: $section, rows: $rows),
				'metric'    => $this->rounded(value: $this->evaluate(expression: (string) $section['expression'], rows: $rows), section: $section),
				'histogram' => $this->histogram(section: $section, rows: $rows),
				default     => throw new InvalidArgumentException('The fake does not render a ' . $section['type'] . ' section'),
			};
		}

		return $out;
	}//end render()

	/**
	 * The rows a section counts: in its window, matching its filters and its condition.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rowsOf(array $section): array {
		$rows = $this->rows;
		$field = (string) ($section['dateField'] ?? 'none');
		if ($field !== 'none') {
			$from = strtotime($this->period['from'] . ' 00:00:00');
			$to   = strtotime($this->period['to'] . ' 23:59:59');
			$rows = array_filter($rows, fn (array $row): bool => $this->inWindow(value: $this->read(row: $row, field: $field), from: $from, to: $to));
		}

		foreach ((array) ($section['filters'] ?? []) as $name => $rule) {
			$rows = $this->filtered(rows: $rows, name: (string) $name, rule: (array) $rule);
		}

		if (is_string($section['condition'] ?? null) === true) {
			$rows = array_filter($rows, fn (array $row): bool => $this->meets(row: $row, condition: $section['condition']));
		}

		return array_values($rows);
	}//end rowsOf()

	/**
	 * Whether a date value lies in the window.
	 *
	 * @param mixed $value The date.
	 * @param int   $from  The window's start.
	 * @param int   $to    The window's end.
	 *
	 * @return bool
	 */
	private function inWindow(mixed $value, int $from, int $to): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		$moment = strtotime($value);

		return $moment !== false && $moment >= $from && $moment <= $to;
	}//end inWindow()

	/**
	 * The rows that match one filter entry.
	 *
	 * An unset optional parameter leaves its filter out, as
	 * ConductionNL/openregister#23612 asks of the engine.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param string                           $name The field.
	 * @param array<string, mixed>             $rule The filter.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function filtered(array $rows, string $name, array $rule): array {
		if (array_key_exists('$param', $rule) === true) {
			if (array_key_exists((string) $rule['$param'], $this->parameters) === false) {
				return $rows;
			}

			$value = $this->parameters[(string) $rule['$param']];

			return array_filter($rows, fn (array $row): bool => $this->read(row: $row, field: $name) === $value);
		}

		if (array_key_exists('in', $rule) === true) {
			return array_filter($rows, fn (array $row): bool => in_array($this->read(row: $row, field: $name), (array) $rule['in'], true));
		}

		throw new InvalidArgumentException('The fake does not read the filter on ' . $name);
	}//end filtered()

	/**
	 * Whether a row meets a condition of `f != 'v'`, `f = 'v'` and `f IS NOT NULL` joined by AND.
	 *
	 * @param array<string, mixed> $row       The row.
	 * @param string               $condition The condition.
	 *
	 * @return bool
	 */
	private function meets(array $row, string $condition): bool {
		foreach (preg_split('/\s+AND\s+/', trim($condition)) as $term) {
			if (preg_match('/^([\w@.]+)\s+IS NOT NULL$/', $term, $m) === 1) {
				$value = $this->read(row: $row, field: $m[1]);
				if ($value === null || $value === '') {
					return false;
				}

				continue;
			}

			if (preg_match("/^([\\w@.]+)\\s*(!=|=)\\s*'([^']*)'$/", $term, $m) !== 1) {
				throw new InvalidArgumentException('The fake does not read the condition ' . $term);
			}

			$value = (string) ($this->read(row: $row, field: $m[1]) ?? '');
			if ($value === '' || ($m[2] === '=') !== ($value === $m[3])) {
				// A comparison with an empty side is false, as in the engine.
				return false;
			}
		}

		return true;
	}//end meets()

	/**
	 * A grouped section: per group the metrics in order, as the engine's table rows.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The rows.
	 *
	 * @return array<string, array<string, int|float|null>> Per group key, per metric `as`, the value.
	 */
	private function grouped(array $section, array $rows): array {
		$groups = [];
		foreach ($rows as $row) {
			$key = (string) ($this->read(row: $row, field: (string) $section['groupBy']) ?? '');
			$groups[$key][] = $row;
		}

		ksort($groups);
		$out = [];
		foreach ($groups as $key => $members) {
			foreach ((array) $section['metrics'] as $metric) {
				$out[$key][(string) $metric['as']] = $this->metric(metric: (array) $metric, rows: $members);
			}
		}

		return $out;
	}//end grouped()

	/**
	 * One metric of a metrics list over a group.
	 *
	 * @param array<string, mixed>             $metric The metric.
	 * @param array<int, array<string, mixed>> $rows   The group's rows.
	 *
	 * @return int|float|null
	 */
	private function metric(array $metric, array $rows): int|float|null {
		if (isset($metric['expression']) === true) {
			return $this->rounded(value: $this->evaluate(expression: (string) $metric['expression'], rows: $rows), section: $metric);
		}

		return match ((string) $metric['metric']) {
			'count' => count($rows),
			'sum'   => array_sum(array_map(fn (array $row): float => (float) ($this->read(row: $row, field: (string) $metric['field']) ?? 0), $rows)),
			default => throw new InvalidArgumentException('The fake does not read the metric ' . $metric['metric']),
		};
	}//end metric()

	/**
	 * A histogram of whole days between `later` and `earlier`, one count per bucket.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $rows    The rows.
	 *
	 * @return array<int, int> One count per bucket, the last one open-ended.
	 */
	private function histogram(array $section, array $rows): array {
		$bounds = array_map('intval', (array) $section['buckets']);
		$counts = array_fill(0, (count($bounds) + 1), 0);
		foreach ($rows as $row) {
			$days = $this->days(later: (string) $section['dates']['later'], earlier: (string) $section['dates']['earlier'], row: $row);
			if ($days === null) {
				continue;
			}

			$index = 0;
			while ($index < count($bounds) && $days >= $bounds[$index]) {
				$index++;
			}

			$counts[$index]++;
		}

		return $counts;
	}//end histogram()

	/**
	 * Evaluate an expression of the forms the template uses over rows.
	 *
	 * @param string                           $expression The expression.
	 * @param array<int, array<string, mixed>> $rows       The rows.
	 *
	 * @return float|null Null on a division by zero or an average of nothing.
	 */
	private function evaluate(string $expression, array $rows): ?float {
		$nothing = false;
		$calls   = preg_replace_callback(
			'/(COUNT|SUMPRODUCT|SUM|DATEDIFF)\(([^()]*)\)/',
			function (array $m) use ($rows, &$nothing): string {
				$value = $this->call(name: $m[1], arguments: $m[2], rows: $rows);
				if ($value === null) {
					$nothing = true;
					return '0';
				}

				return sprintf('%.10F', $value);
			},
			$expression
		);
		if ($nothing === true) {
			return null;
		}

		if (preg_match('#^[\d.\s+\-*/()]+$#', (string) $calls) !== 1) {
			throw new InvalidArgumentException('The fake does not read the expression ' . $expression);
		}

		return $this->arithmetic(tokens: preg_split('#\s*([+\-*/()])\s*#', trim((string) $calls), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY));
	}//end evaluate()

	/**
	 * One aggregate call.
	 *
	 * @param string                           $name      The function.
	 * @param string                           $arguments The arguments as written.
	 * @param array<int, array<string, mixed>> $rows      The rows.
	 *
	 * @return float|null
	 */
	private function call(string $name, string $arguments, array $rows): ?float {
		$args = array_map('trim', explode(',', $arguments, ($name === 'DATEDIFF' ? 3 : 2)));
		if ($name === 'COUNT') {
			return (float) count($args[0] === '*' ? $rows : array_filter($rows, fn (array $row): bool => $this->meets(row: $row, condition: $args[0])));
		}

		if ($name === 'SUM') {
			$members = isset($args[1]) === true ? array_filter($rows, fn (array $row): bool => $this->meets(row: $row, condition: $args[1])) : $rows;
			return (float) array_sum(array_map(fn (array $row): float => (float) ($this->read(row: $row, field: $args[0]) ?? 0), $members));
		}

		if ($name === 'SUMPRODUCT') {
			return (float) array_sum(array_map(fn (array $row): float => (float) ($this->read(row: $row, field: $args[0]) ?? 0) * (float) ($this->read(row: $row, field: $args[1]) ?? 0), $rows));
		}

		$days = array_values(array_filter(array_map(fn (array $row): ?float => $this->days(later: $args[0], earlier: $args[1], row: $row, whole: false), $rows), static fn (?float $d): bool => $d !== null));

		return $days === [] ? null : array_sum($days) / count($days);
	}//end call()

	/**
	 * The days from `earlier` to `later` on a row, TODAY as the run's moment.
	 *
	 * @param string               $later   The later date field, or TODAY.
	 * @param string               $earlier The earlier date field.
	 * @param array<string, mixed> $row     The row.
	 * @param bool                 $whole   Whether to floor to whole days.
	 *
	 * @return float|null
	 */
	private function days(string $later, string $earlier, array $row, bool $whole=true): ?float {
		$end   = $later === 'TODAY' ? $this->today : strtotime((string) ($this->read(row: $row, field: $later) ?? ''));
		$start = strtotime((string) ($this->read(row: $row, field: $earlier) ?? ''));
		if ($end === false || $start === false) {
			return null;
		}

		$days = ($end - $start) / 86400;

		return $whole === true ? floor($days) : $days;
	}//end days()

	/**
	 * Evaluate + - * / and parentheses over numbers, left to right with precedence.
	 *
	 * @param array<int, string> $tokens The tokens.
	 *
	 * @return float|null Null on a division by zero.
	 */
	private function arithmetic(array $tokens): ?float {
		$position = 0;
		$value    = $this->sum(tokens: $tokens, position: $position);

		return is_nan($value) === true ? null : $value;
	}//end arithmetic()

	/**
	 * A sum of terms.
	 *
	 * @param array<int, string> $tokens   The tokens.
	 * @param int                $position The read position.
	 *
	 * @return float NAN after a division by zero.
	 */
	private function sum(array $tokens, int &$position): float {
		$value = $this->product(tokens: $tokens, position: $position);
		while (in_array($tokens[$position] ?? null, ['+', '-'], true) === true) {
			$operator = $tokens[$position++];
			$right    = $this->product(tokens: $tokens, position: $position);
			$value    = $operator === '+' ? $value + $right : $value - $right;
		}

		return $value;
	}//end sum()

	/**
	 * A product of factors.
	 *
	 * @param array<int, string> $tokens   The tokens.
	 * @param int                $position The read position.
	 *
	 * @return float NAN after a division by zero.
	 */
	private function product(array $tokens, int &$position): float {
		$value = $this->factor(tokens: $tokens, position: $position);
		while (in_array($tokens[$position] ?? null, ['*', '/'], true) === true) {
			$operator = $tokens[$position++];
			$right    = $this->factor(tokens: $tokens, position: $position);
			if ($operator === '/' && $right === 0.0) {
				return NAN;
			}

			$value = $operator === '*' ? $value * $right : $value / $right;
		}

		return $value;
	}//end product()

	/**
	 * A number or a parenthesised sum.
	 *
	 * @param array<int, string> $tokens   The tokens.
	 * @param int                $position The read position.
	 *
	 * @return float
	 */
	private function factor(array $tokens, int &$position): float {
		$token = $tokens[$position++] ?? '';
		if ($token === '(') {
			$value = $this->sum(tokens: $tokens, position: $position);
			$position++;
			return $value;
		}

		return (float) $token;
	}//end factor()

	/**
	 * A value rounded to its metric's decimals.
	 *
	 * @param float|null           $value   The value.
	 * @param array<string, mixed> $section The section or metric with `decimals`.
	 *
	 * @return float|null
	 */
	private function rounded(?float $value, array $section): ?float {
		return $value === null ? null : round($value, (int) ($section['decimals'] ?? 1));
	}//end rounded()

	/**
	 * A field of a row: `@self.x` from its metadata, else the property.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The field.
	 *
	 * @return mixed
	 */
	private function read(array $row, string $field): mixed {
		if (str_starts_with($field, '@self.') === true) {
			return $row['@self'][substr($field, 6)] ?? null;
		}

		return $row[$field] ?? null;
	}//end read()
}//end class
