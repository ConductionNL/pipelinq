<?php

/**
 * IndexesDemoLookups: the seeded objects are indexed by their lookup field in PHP, so a re-run finds them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Demo\DemoSeedTarget;
use OCA\Pipelinq\Service\Support\IndexesDemoLookups;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude shared plumbing of the demo seeder, no spec surface of its own.
 */
class IndexesDemoLookupsTest extends TestCase {

	/**
	 * A host of the trait: rows that are arrays are read as they are, anything else is unreadable.
	 */
	private function host(): object {
		return new class() {
			use IndexesDemoLookups;

			/**
			 * @return array{index: array<string, array<int, string>>, rows: array<string, array<string, mixed>>}
			 */
			public function index(DemoSeedTarget $target, string $field): array {
				return $this->buildLookupIndex(target: $target, lookupField: $field);
			}

			/**
			 * @return array<string, mixed>|null
			 */
			private function toArray(mixed $row): ?array {
				return is_array($row) === true ? $row : null;
			}
		};
	}

	/**
	 * @param mixed $answer What findAll answers.
	 */
	private function target(mixed $answer, ?string $ticketType = null, ?array &$asked = null): DemoSeedTarget {
		$store = new class($answer, $asked) {
			public function __construct(private mixed $answer, private ?array &$asked) {
			}

			public function findAll(array $config): mixed {
				$this->asked = $config;
				return $this->answer;
			}
		};

		return new DemoSeedTarget(objectService: $store, registerId: 'r1', schemaId: 's1', ticketType: $ticketType);
	}

	public function testRowsAreIndexedByTheirLookupValueAndByUuid(): void {
		$asked  = null;
		$result = $this->host()->index(
			$this->target(
				[
					['id' => 'u1', 'title' => 'Demo A'],
					['uuid' => 'u2', 'title' => 'Demo A'],
					['id' => 'u3', 'title' => 'Demo B'],
				],
				null,
				$asked
			),
			'title'
		);

		$this->assertSame(['Demo A' => ['u1', 'u2'], 'Demo B' => ['u3']], $result['index']);
		$this->assertSame(['u1', 'u2', 'u3'], array_keys($result['rows']));
		$this->assertSame('Demo B', $result['rows']['u3']['title']);
		$this->assertSame(['filters' => ['register' => 'r1', 'schema' => 's1'], 'limit' => 2000], $asked);
	}

	public function testRowsWithoutAValueOrAUuidOrReadableAreLeftOut(): void {
		$result = $this->host()->index(
			$this->target([['id' => 'u1', 'title' => ''], ['title' => 'No id'], 'not a row', ['id' => 'u4', 'title' => 'Kept']]),
			'title'
		);

		$this->assertSame(['Kept' => ['u4']], $result['index']);
		$this->assertSame(['u4'], array_keys($result['rows']));
	}

	public function testTheTicketSubtypeIsNarrowedInPhpNotInTheFilter(): void {
		$asked  = null;
		$result = $this->host()->index(
			$this->target(
				[
					['id' => 'u1', 'title' => 'Req', 'ticketType' => 'request'],
					['id' => 'u2', 'title' => 'Inc', 'ticketType' => 'incident'],
					['id' => 'u3', 'title' => 'Bare'],
				],
				'request',
				$asked
			),
			'title'
		);

		$this->assertSame(['Req' => ['u1']], $result['index']);
		$this->assertArrayNotHasKey('ticketType', $asked['filters']);
	}

	public function testAnAnswerThatIsNotAListGivesAnEmptyIndex(): void {
		$this->assertSame(['index' => [], 'rows' => []], $this->host()->index($this->target(null), 'title'));
	}
}
