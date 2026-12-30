<?php

/**
 * Tests for the Pipelinq WorkSummary.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use OCA\Pipelinq\Service\Worklist\WorkSummary;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The header sentence over a set of worklist items, with English as the
 * translation (the counts written as words from one to twenty).
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 */
#[CoversClass(WorkSummary::class)]
class WorkSummaryTest extends TestCase {

	/**
	 * A summary that translates to English.
	 *
	 * @return WorkSummary
	 */
	private function summary(): WorkSummary {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				return vsprintf($text, $parameters);
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				return str_replace('%n', (string) $count, ($count === 1 ? $singular : $plural));
			}
		);

		return new WorkSummary(l10n: $l10n);
	}//end summary()

	/**
	 * No items reads "Nothing is with you right now".
	 *
	 * @return void
	 */
	public function testNoItems(): void {
		self::assertSame(
			expected: 'Nothing is with you right now',
			actual: $this->summary()->sentence(items: [], counts: ['tickets' => 0, 'leads' => 0, 'tasks' => 0])
		);
	}//end testNoItems()

	/**
	 * Kinds are listed with "and" before the last, and items due today are counted.
	 *
	 * @return void
	 */
	public function testKindsAndDueToday(): void {
		$items = [['bucket' => 'answer-today'], ['bucket' => 'later'], ['bucket' => 'later'], ['bucket' => 'later']];

		self::assertSame(
			expected: 'four items are with you: one ticket, one lead and two follow-ups; one must be answered today',
			actual: $this->summary()->sentence(items: $items, counts: ['tickets' => 1, 'leads' => 1, 'tasks' => 2])
		);
	}//end testKindsAndDueToday()

	/**
	 * Above twenty the count stays digits.
	 *
	 * @return void
	 */
	public function testCountAboveTwentyStaysDigits(): void {
		$items = array_fill(0, 21, ['bucket' => 'later']);

		self::assertSame(
			expected: '21 items are with you: 21 tickets',
			actual: $this->summary()->sentence(items: $items, counts: ['tickets' => 21, 'leads' => 0, 'tasks' => 0])
		);
	}//end testCountAboveTwentyStaysDigits()

	/**
	 * A translated phrase that does not carry the count as digits is left as it is.
	 *
	 * @return void
	 */
	public function testNumberWordLeavesAPhraseWithoutDigits(): void {
		$summary = $this->summary();
		$phrase  = static fn (string $text, int $count): string => (new \ReflectionMethod($summary, 'withNumberWord'))
			->invokeArgs($summary, ['phrase' => $text, 'count' => $count]);

		self::assertSame(expected: 'a few tickets', actual: $phrase('a few tickets', 3));
		self::assertSame(expected: '21 tickets', actual: $phrase('21 tickets', 21));
	}//end testNumberWordLeavesAPhraseWithoutDigits()
	/**
	 * Only a view of the user's own open work, every kind and no filter,
	 * reads the sentence's items; sort and bucket do not matter.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 *
	 * @return void
	 */
	public function testCoversOnlyTheOwnUnfilteredOpenWork(): void {
		$summary = new WorkSummary(l10n: $this->createMock(originalClassName: \OCP\IL10N::class));
		self::assertTrue(condition: $summary->coversView(view: []));
		self::assertTrue(
			condition: $summary->coversView(view: ['bucket' => 'grouped', 'sort' => 'newest', 'scope' => 'mine', 'lens' => 'all', 'done' => false])
		);

		$filtered = [['scope' => 'team'], ['member' => 'anna'], ['lens' => 'leads'], ['done' => true], ['priority' => 'urgent'], ['pipeline' => 'p1']];
		foreach ($filtered as $view) {
			self::assertFalse(condition: $summary->coversView(view: $view), message: (string)json_encode(value: $view));
		}
	}//end testCoversOnlyTheOwnUnfilteredOpenWork()
}//end class
