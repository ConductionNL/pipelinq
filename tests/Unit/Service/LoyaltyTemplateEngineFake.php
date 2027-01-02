<?php

/**
 * A fake report engine that evaluates the loyalty template over in-memory rows.
 *
 * It renders the sections the way OpenRegister's engine does for the json format:
 * a total count as one group, a grouped count as groups, and a section with metrics
 * as a one-row table. It knows only the expressions the loyalty template uses.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-programme-reporting-dashboard-req-loy-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;

/**
 * Evaluates the loyalty template over rows keyed by schema.
 */
class LoyaltyTemplateEngineFake extends ReportTemplateGenerator {

	/**
	 * A fake over one programme's accounts and its ledger entries per type; a row that names another programme keeps it.
	 *
	 * @param string                                         $programmeId   The programme the rows belong to.
	 * @param array<int, array<string, mixed>>               $accounts      The accounts.
	 * @param array<string, array<int, array<string, mixed>>> $entriesByType Ledger entries per type.
	 *
	 * @return self
	 */
	public static function forProgramme(string $programmeId, array $accounts, array $entriesByType): self {
		$ledger = [];
		foreach ($entriesByType as $type => $entries) {
			foreach ($entries as $entry) {
				$ledger[] = ['type' => $type] + $entry + ['programmeId' => $programmeId];
			}
		}

		$owned = array_map(static fn (array $a): array => $a + ['programmeId' => $programmeId], $accounts);

		return new self(rows: ['customerLoyaltyAccount' => $owned, 'pointsLedgerEntry' => $ledger]);
	}//end forProgramme()

	/**
	 * The loyalty template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	public static function shippedTemplate(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/pipelinq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($register['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'loyalty') {
				return $object;
			}
		}

		throw new \RuntimeException('pipelinq_register.json ships no loyalty template');
	}//end shippedTemplate()

		public string $format = '';

		public ?ReportPeriod $period = null;

		public function __construct(private array $rows) {
		}

		public function generate(array $template, ReportPeriod $period, string $format): array {
			$this->format = $format;
			$this->period = $period;
			$sections     = [];
			foreach ($template['sections'] as $section) {
				$schema   = (string)($section['schema'] ?? $template['dataSource']['schema']);
				$filters  = ($section['schema'] ?? null) === null ? array_merge($template['dataSource']['filters'], ($section['filters'] ?? [])) : $section['filters'];
				$kept     = array_values(array_filter($this->rows[$schema], fn (array $row): bool => $this->matches(row: $row, filters: $filters)));
				$sections[] = ['key' => $section['key'], 'type' => $section['type']] + $this->rendered(section: $section, rows: $kept);
			}

			return ['mime' => 'application/json', 'filename' => 'r.json', 'bytes' => json_encode(['sections' => $sections], JSON_THROW_ON_ERROR)];
		}

		private function matches(array $row, array $filters): bool {
			foreach ($filters as $field => $wanted) {
				$ok = match (true) {
					is_array($wanted) && isset($wanted['gt']) => ((float)($row[$field] ?? 0) > (float)$wanted['gt']),
					is_array($wanted) && isset($wanted['lt']) => (($row[$field] ?? '') !== '' && (string)$row[$field] < (string)$wanted['lt']),
					is_array($wanted) => in_array($row[$field] ?? null, $wanted['in'], true),
					default => (($row[$field] ?? null) === $wanted),
				};
				if ($ok === false) {
					return false;
				}
			}

			return true;
		}

		private function rendered(array $section, array $rows): array {
			// As the engine does: a metric list renders only on a grouped section, as a table with the
			// group key first and one row per group; on a total section the list is ignored and it counts.
			if (isset($section['metrics']) === true && $section['type'] === 'grouped') {
				$byGroup = [];
				foreach ($rows as $row) {
					$byGroup[(string)($row[$section['groupBy']] ?? '')][] = $row;
				}

				$table = [];
				foreach ($byGroup as $key => $members) {
					$cells = [(string)$key];
					foreach ($section['metrics'] as $metric) {
						$cells[] = round($this->evaluate(expression: (string)$metric['expression'], rows: $members), (int)$metric['decimals']);
					}

					$table[] = $cells;
				}

				$columns = array_merge([$section['groupBy']], array_column($section['metrics'], 'label'));
				return ['groups' => [], 'table' => ['columns' => $columns, 'rows' => $table]];
			}

			if ($section['type'] === 'total') {
				return ['groups' => [['key' => $section['title'], 'value' => count($rows)]]];
			}

			$groups = [];
			foreach ($rows as $row) {
				$key          = (string)($row[$section['groupBy']] ?? '');
				$groups[$key] = (($groups[$key] ?? 0) + 1);
			}

			$out = [];
			foreach ($groups as $key => $value) {
				$out[] = ['key' => (string)$key, 'value' => $value];
			}

			return ['groups' => $out];
		}

		private function evaluate(string $expression, array $rows): float {
			$numeric = preg_replace_callback(
				"/SUM\\((\\w+)(?:, (\\w+)(=)'?([\\w.]+)'?)?\\)/",
				static function (array $m) use ($rows): string {
					$sum = 0.0;
					foreach ($rows as $row) {
						$hit = ($m[2] ?? '') === '' || (string)($row[$m[2]] ?? null) === $m[4];
						$sum  += $hit ? (float)$row[$m[1]] : 0.0;
					}

					return '(' . $sum . ')';
				},
				$expression
			);
			if (preg_match('/^[0-9.\\s+\\-*\\/()]+$/', (string)$numeric) !== 1) {
				throw new \LogicException('The fake engine does not know ' . $expression);
			}

			if (preg_match('/\\/\\s*\\(0(\\.0)?\\)/', (string)$numeric) === 1) {
				return 0.0;
			}

			return (float)eval('return ' . $numeric . ';');
		}
}//end class
