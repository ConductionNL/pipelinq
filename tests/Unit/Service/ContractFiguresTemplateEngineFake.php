<?php

/**
 * A fake report engine that evaluates the contract-figures template over rows.
 *
 * It reads the template's sections the way OpenRegister's engine does for the
 * parts this template uses: a section `filters` with `in`, and metric
 * expressions of numbers, `+ - * /`, brackets, `COUNT(condition)` and
 * `SUM(field, condition)`, where a condition is `AND`-joined comparisons of a
 * field with a quoted value, `PERIOD_START` or `PERIOD_END`. A column that
 * divides by zero reads 0, as the engine's calculated columns do. Anything else
 * is refused, so the fake cannot silently agree with a template it does not read.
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
	 * @param array<string, mixed> $template The report template.
	 *
	 * @return array<string, int|float> The figures.
	 */
	public function figures(array $template): array {
		$figures = [];
		foreach ($template['sections'] as $section) {
			$rows = array_values(array_filter($this->rows, fn (array $row): bool => $this->kept(row: $row, filters: ($section['filters'] ?? []))));
			foreach ($section['metrics'] as $metric) {
				$value = round($this->evaluate(expression: (string) $metric['expression'], rows: $rows), (int) $metric['decimals']);
				$figures[(string) $metric['as']] = ((int) $metric['decimals'] === 0) ? (int) $value : $value;
			}
		}

		return $figures;
	}//end figures()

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
		foreach (explode(' AND ', $condition) as $test) {
			if (preg_match("/^\s*(\w+)\s*(>=|<=|=)\s*(?:'([^']*)'|(PERIOD_START|PERIOD_END))\s*$/", $test, $m) !== 1) {
				throw new LogicException('The fake engine does not read the condition ' . $test);
			}

			$value  = (string) ($row[$m[1]] ?? '');
			$wanted = $m[3];
			if (($m[4] ?? '') !== '') {
				$wanted = ($m[4] === 'PERIOD_START') ? $this->period['from'] : $this->period['to'];
				if ($value === '') {
					return false;
				}
			}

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
