<?php

/**
 * A fake report engine that evaluates the contract-figures template over rows.
 *
 * It reads the template's sections the way OpenRegister's engine does for the
 * parts this template uses: the date window on a section's `dateField` (or the
 * template's; `none` for no window, calendar days with both ends included), a
 * section `filters` with `in`, and metric expressions of numbers, `+ - * /`,
 * brackets, `COUNT(*)`, `COUNT(condition)` and `SUM(field, condition)`, where a
 * condition is `AND`-joined comparisons of a field with a quoted value. A column
 * that divides by zero reads 0, as the engine's calculated columns do. A section
 * without a `dateField` is refused, because the engine would then window it on
 * each object's creation date. Anything else is refused too, so the fake cannot
 * silently agree with a template it does not read.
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
 * @spec openspec/changes/contract-figures-report-template/specs/contract-renewal-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use LogicException;

/**
 * Evaluates the shipped contract-figures template over an in-memory list of contracts.
 */
final class ContractFiguresTemplateEngineFake {

	/**
	 * The tokens of the arithmetic left after the aggregations are replaced.
	 *
	 * @var array<int, string>
	 */
	private array $tokens = [];

	/**
	 * The read position in $tokens.
	 *
	 * @var integer
	 */
	private int $position = 0;

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $rows   The salesContract objects.
	 * @param array{from: string, to: string}  $period The render period, as Y-m-d days.
	 */
	public function __construct(private array $rows, private array $period) {
	}//end __construct()

	/**
	 * The figures of every section, keyed by each metric's `as`.
	 *
	 * @param array<string, mixed>  $template   The report template.
	 * @param array<string, string> $parameters The run-time parameters, by name.
	 *
	 * @return array<string, int|float> The figures.
	 */
	public function figures(array $template, array $parameters=[]): array {
		$bound = [];
		foreach (($template['dataSource']['filters'] ?? []) as $name => $value) {
			$bound[$name] = (is_array($value) === true && isset($value['$param']) === true) ? $parameters[$value['$param']] : $value;
		}

		$figures = [];
		foreach ($template['sections'] as $section) {
			$field = (string) ($section['dateField'] ?? $template['dateField'] ?? '');
			$rows  = array_values(
				array_filter(
					$this->rows,
					fn (array $row): bool => $this->inWindow(row: $row, field: $field) === true && $this->kept(row: $row, filters: array_merge($bound, ($section['filters'] ?? [])))
				)
			);
			foreach ($section['metrics'] as $metric) {
				$value = round($this->evaluate(expression: (string) $metric['expression'], rows: $rows), (int) $metric['decimals']);
				$figures[(string) $metric['as']] = ((int) $metric['decimals'] === 0) ? (int) $value : $value;
			}
		}

		return $figures;
	}//end figures()

	/**
	 * Whether a row falls in the render period on the date field.
	 *
	 * @param array<string, mixed> $row   The object.
	 * @param string               $field The date field, or `none`.
	 *
	 * @return bool
	 */
	private function inWindow(array $row, string $field): bool {
		if ($field === '') {
			throw new LogicException('A section without dateField is windowed on the creation date by the engine');
		}

		if ($field === 'none') {
			return true;
		}

		$day = substr((string) ($row[$field] ?? ''), 0, 10);

		return $day !== '' && $day >= $this->period['from'] && $day <= $this->period['to'];
	}//end inWindow()

	/**
	 * Whether a row passes a section's filters.
	 *
	 * @param array<string, mixed> $row     The object.
	 * @param array<string, mixed> $filters The filters, a value or `{in: [...]}` per field.
	 *
	 * @return bool
	 */
	private function kept(array $row, array $filters): bool {
		foreach ($filters as $field => $wanted) {
			$value = ($row[$field] ?? null);
			$ok    = (is_array($wanted) === true) ? in_array($value, $wanted['in'], true) : ($value === $wanted);
			if ($ok === false) {
				return false;
			}
		}

		return true;
	}//end kept()

	/**
	 * Evaluate one metric expression over the section's rows.
	 *
	 * @param string                           $expression The expression.
	 * @param array<int, array<string, mixed>> $rows       The section's rows.
	 *
	 * @return float
	 */
	private function evaluate(string $expression, array $rows): float {
		$numeric = preg_replace_callback(
			'/(SUM|COUNT)\(([^()]*)\)/',
			fn (array $m): string => (string) $this->aggregate(function: $m[1], arguments: $m[2], rows: $rows),
			$expression
		);

		preg_match_all('/\d+(?:\.\d+)?|[-+*\/()]|\S/', (string) $numeric, $matches);
		$this->tokens   = $matches[0];
		$this->position = 0;
		$value          = $this->sum();
		if ($this->position !== count($this->tokens)) {
			throw new LogicException('The fake engine does not read ' . $expression);
		}

		return $value;
	}//end evaluate()

	/**
	 * One aggregation over the rows that meet its condition.
	 *
	 * @param string                           $function  SUM or COUNT.
	 * @param string                           $arguments The text between the brackets.
	 * @param array<int, array<string, mixed>> $rows      The section's rows.
	 *
	 * @return float
	 */
	private function aggregate(string $function, string $arguments, array $rows): float {
		$field     = null;
		$condition = $arguments;
		if ($function === 'SUM') {
			[$field, $condition] = array_map('trim', explode(',', $arguments, 2));
		}

		$total = 0.0;
		foreach ($rows as $row) {
			if ($this->meets(row: $row, condition: $condition) === true) {
				$total += ($field === null) ? 1.0 : (float) ($row[$field] ?? 0);
			}
		}

		return $total;
	}//end aggregate()

	/**
	 * Whether a row meets an AND-joined condition.
	 *
	 * @param array<string, mixed> $row       The object.
	 * @param string               $condition The condition.
	 *
	 * @return bool
	 */
	private function meets(array $row, string $condition): bool {
		if (trim($condition) === '*') {
			return true;
		}

		foreach (explode(' AND ', $condition) as $test) {
			if (preg_match("/^\s*(\w+)\s*(>=|<=|=)\s*'([^']*)'\s*$/", $test, $m) !== 1) {
				throw new LogicException('The fake engine does not read the condition ' . $test);
			}

			$value  = (string) ($row[$m[1]] ?? '');
			$wanted = $m[3];
			$hit = match ($m[2]) {
				'='  => $value === $wanted,
				'>=' => $value >= $wanted,
				'<=' => $value <= $wanted,
			};
			if ($hit === false) {
				return false;
			}
		}//end foreach

		return true;
	}//end meets()

	/**
	 * `term (+|- term)*`.
	 *
	 * @return float
	 */
	private function sum(): float {
		$value = $this->product();
		while (in_array(($this->tokens[$this->position] ?? ''), ['+', '-'], true) === true) {
			$operator = $this->tokens[$this->position++];
			$right    = $this->product();
			$value    = ($operator === '+') ? ($value + $right) : ($value - $right);
		}

		return $value;
	}//end sum()

	/**
	 * `factor (*|/ factor)*`; a division by zero reads 0.
	 *
	 * @return float
	 */
	private function product(): float {
		$value = $this->factor();
		while (in_array(($this->tokens[$this->position] ?? ''), ['*', '/'], true) === true) {
			$operator = $this->tokens[$this->position++];
			$right    = $this->factor();
			if ($operator === '*') {
				$value *= $right;
			} else {
				$value = ($right === 0.0) ? 0.0 : ($value / $right);
			}
		}

		return $value;
	}//end product()

	/**
	 * A number or a bracketed sum.
	 *
	 * @return float
	 */
	private function factor(): float {
		$token = ($this->tokens[$this->position++] ?? '');
		if ($token === '(') {
			$value = $this->sum();
			if (($this->tokens[$this->position++] ?? '') !== ')') {
				throw new LogicException('Unbalanced brackets');
			}

			return $value;
		}

		if (is_numeric($token) === false) {
			throw new LogicException('The fake engine does not read ' . $token);
		}

		return (float) $token;
	}//end factor()
}//end class
