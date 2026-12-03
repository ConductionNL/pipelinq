<?php

/**
 * The zuidwaard example set: the sales of a fictitious installer of heat pumps
 * and solar panels add up.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/zuidwaard.json.
 */
class ZuidwaardExampleSetTest extends TestCase {

	/**
	 * The set's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/zuidwaard.json'), true);

		$objects = [];
		foreach ($set['objects'] as $object) {
			$objects[$object['key']] = $object;
		}

		return $objects;
	}//end objects()

	/**
	 * The ids of the objects of one schema whose field names the given object.
	 *
	 * @param array<string, array<string, mixed>> $objects The set's objects
	 * @param string                              $schema  The child schema
	 * @param string                              $field   The field that points at the parent
	 * @param string                              $parent  The parent's key
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function children(array $objects, string $schema, string $field, string $parent): array {
		return array_values(
			array_filter(
				$objects,
				static fn (array $o): bool => $o['schema'] === $schema && ($o['data'][$field] ?? '') === '{{object:' . $parent . '.id}}'
			)
		);
	}//end children()

	/**
	 * Every lead sits in the set's own pipeline, at a stage that pipeline declares, with the order and status of that stage.
	 *
	 * @return void
	 */
	public function testEveryLeadSitsAtAStageOfThePipeline(): void {
		$objects = $this->objects();
		$stages  = [];
		foreach ($objects['zw-pipeline']['data']['stages'] as $stage) {
			$stages[$stage['name']] = $stage;
		}

		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'lead') {
				continue;
			}

			$lead = $object['data'];
			self::assertSame(expected: '{{object:zw-pipeline.id}}', actual: $lead['pipeline'], message: $key);
			self::assertArrayHasKey(key: $lead['stage'], array: $stages, message: $key);
			self::assertSame(expected: $stages[$lead['stage']]['order'], actual: $lead['stageOrder'], message: $key);
			$status = 'open';
			if (($stages[$lead['stage']]['isWon'] ?? false) === true) {
				$status = 'won';
			} else if (($stages[$lead['stage']]['isClosed'] ?? false) === true) {
				$status = 'lost';
			}

			self::assertSame(expected: $status, actual: $lead['status'], message: $key);
		}
	}//end testEveryLeadSitsAtAStageOfThePipeline()

	/**
	 * A lead with product lines is worth what its lines add up to.
	 *
	 * @return void
	 */
	public function testALeadIsWorthItsLines(): void {
		$objects = $this->objects();
		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'lead') {
				continue;
			}

			$lines = self::children(objects: $objects, schema: 'leadProduct', field: 'lead', parent: $key);
			if ($lines === []) {
				continue;
			}

			$sum = array_sum(array_map(static fn (array $l): float => $l['data']['quantity'] * $l['data']['unitPrice'], $lines));
			self::assertEqualsWithDelta(expected: $sum, actual: $object['data']['value'], delta: 0.001, message: $key);
		}
	}//end testALeadIsWorthItsLines()

	/**
	 * A quote's subtotal is the sum of its lines after discount, and its total adds 21% VAT.
	 *
	 * @return void
	 */
	public function testAQuoteAddsUp(): void {
		$objects = $this->objects();
		$quotes  = 0;
		foreach ($objects as $key => $object) {
			if ($object['schema'] !== 'salesQuote') {
				continue;
			}

			$quotes++;
			$lines = self::children(objects: $objects, schema: 'salesQuoteLine', field: 'quote', parent: $key);
			self::assertNotSame(expected: [], actual: $lines, message: $key);
			$subtotal = 0.0;
			foreach ($lines as $line) {
				$data  = $line['data'];
				$total = round($data['quantity'] * $data['unitPrice'] * (1 - ($data['discount'] / 100)), 2);
				self::assertEqualsWithDelta(expected: $total, actual: $data['total'], delta: 0.001, message: $key);
				$subtotal += $total;
			}

			$quote = $object['data'];
			self::assertEqualsWithDelta(expected: $subtotal, actual: $quote['subtotal'], delta: 0.001, message: $key);
			self::assertEqualsWithDelta(expected: round($subtotal * 0.21, 2), actual: $quote['vatAmount'], delta: 0.001, message: $key);
			self::assertEqualsWithDelta(expected: $quote['subtotal'] + $quote['vatAmount'], actual: $quote['total'], delta: 0.001, message: $key);
		}

		self::assertSame(expected: 5, actual: $quotes);
	}//end testAQuoteAddsUp()
}//end class
