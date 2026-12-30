<?php

/**
 * Pipelinq WorkSummary.
 *
 * The one-sentence summary of a user's open work for My work's header.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Worklist;

use OCP\IL10N;

/**
 * Writes the sentence on a set of worklist items: how many there are, by
 * kind, and how many are due today ("nine items are with you: seven
 * tickets, one lead and one follow-up; two must be answered today").
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 */
final class WorkSummary {

	/**
	 * Counts one to twenty as words, through the translations.
	 *
	 * @var array<int, string>
	 */
	private const NUMBER_WORDS = [
		1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six', 7 => 'seven',
		8 => 'eight', 9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen',
		14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen',
		19 => 'nineteen', 20 => 'twenty',
	];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The app's translations.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Whether a worklist view reads the same items as the header sentence:
	 * the user's own open work, every kind, with no filter. Sort and bucket
	 * do not change which items are read, so they do not count.
	 *
	 * @param array<string, mixed> $view The view of a worklist read (scope, member, lens, done, priority, pipeline).
	 *
	 * @return bool True when the sentence can be written from that read's items.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	public function coversView(array $view): bool {
		if (in_array((string)($view['scope'] ?? ''), ['', 'mine'], true) === false) {
			return false;
		}

		if (in_array((string)($view['lens'] ?? ''), ['', 'all'], true) === false) {
			return false;
		}

		foreach (['member', 'priority', 'pipeline'] as $key) {
			if ((string)($view[$key] ?? '') !== '') {
				return false;
			}
		}

		return ($view['done'] ?? false) !== true;
	}//end coversView()

	/**
	 * The sentence for the given items.
	 *
	 * @param array<int, array<string, mixed>>         $items  The worklist items, each with a `bucket`.
	 * @param array{tickets: int, leads: int, tasks: int} $counts The counts by lens.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	public function sentence(array $items, array $counts): string {
		if ($items === []) {
			return $this->l10n->t('Nothing is with you right now');
		}

		$dueNow = count(array_filter($items, static fn (array $item): bool => $item['bucket'] === 'answer-today'));
		$kinds = $this->kindsPhrase(counts: $counts);
		$sentence = $this->counted(singular: '%n item is with you', plural: '%n items are with you', count: count($items)) . ': ' . $kinds;
		if ($dueNow > 0) {
			$sentence .= '; ' . $this->counted(singular: '%n must be answered today', plural: '%n must be answered today', count: $dueNow);
		}

		return $sentence;
	}//end sentence()

	/**
	 * The kinds of work as a list: "two tickets and one lead", "one ticket, one lead and two follow-ups".
	 *
	 * @param array{tickets: int, leads: int, tasks: int} $counts The counts by lens.
	 *
	 * @return string The phrase.
	 */
	private function kindsPhrase(array $counts): string {
		$phrases = [
			'tickets' => $this->counted(singular: '%n ticket', plural: '%n tickets', count: $counts['tickets']),
			'leads' => $this->counted(singular: '%n lead', plural: '%n leads', count: $counts['leads']),
			'tasks' => $this->counted(singular: '%n follow-up', plural: '%n follow-ups', count: $counts['tasks']),
		];
		$parts = array_values(
			array_filter($phrases, static fn (string $key): bool => ($counts[$key] > 0), ARRAY_FILTER_USE_KEY)
		);
		$last = (string) array_pop($parts);
		if ($parts === []) {
			return $last;
		}

		return $this->l10n->t('%1$s and %2$s', [implode(', ', $parts), $last]);
	}//end kindsPhrase()

	/**
	 * A counted phrase with the count written as a word from one to twenty
	 * ("negen items", board PqMyWork), as digits above.
	 *
	 * @param string $singular The phrase for one, with `%n`.
	 * @param string $plural   The phrase for more, with `%n`.
	 * @param int    $count    The count.
	 *
	 * @return string The phrase.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	private function counted(string $singular, string $plural, int $count): string {
		return $this->withNumberWord(phrase: $this->l10n->n($singular, $plural, $count), count: $count);
	}//end counted()

	/**
	 * The phrase with its count written as a word from one to twenty, as digits above.
	 *
	 * @param string $phrase The counted phrase, with the count as digits.
	 * @param int    $count  The count.
	 *
	 * @return string The phrase.
	 */
	private function withNumberWord(string $phrase, int $count): string {
		$word   = (self::NUMBER_WORDS[$count] ?? '');
		if ($word === '') {
			return $phrase;
		}

		$digits = (string)$count;
		$offset = strpos($phrase, $digits);
		if ($offset === false) {
			return $phrase;
		}

		return substr($phrase, 0, $offset) . $this->l10n->t($word) . substr($phrase, ($offset + strlen($digits)));
	}//end withNumberWord()

}//end class
