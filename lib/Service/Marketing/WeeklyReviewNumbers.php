<?php

/**
 * Pipelinq WeeklyReviewNumbers.
 *
 * What the mailings, the social posts, search and the competitor watches did
 * in one week. It reads and counts; it decides nothing about how any of it is
 * phrased.
 *
 * 🔴 AN EMPTY SOURCE IS NAMED, NEVER PASSED OFF AS A ZERO. `readable()` is
 * what separates "nobody published anything last week" from "this tenant has
 * never connected Search Console". Both render as no line in the review, and
 * only one of them is a result. "0 competitor moves" on an instance with no
 * watches configured is a number a reader believes.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;

/**
 * WeeklyReviewNumbers: one week of counting, in one read per collection.
 *
 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
 */
class WeeklyReviewNumbers {

	/**
	 * Rows read so far, per schema slug. A review counts two weeks and probes
	 * every source for emptiness, all from the same rows.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Constructor.
	 *
	 * @param ConfiguredListObjectStoreInterface $store Register-scoped object plumbing.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function __construct(
		private ConfiguredListObjectStoreInterface $store,
	) {
	}//end __construct()

	/**
	 * Forget the rows read so far, so the next count reads afresh.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function reset(): void {
		$this->rows = [];
	}//end reset()

	/**
	 * Every row of one collection, read once until the next reset().
	 *
	 * @param string $schemaSlug The schema to read.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsOf(string $schemaSlug): array {
		if (array_key_exists($schemaSlug, $this->rows) === false) {
			$this->rows[$schemaSlug] = $this->store->findAll(schemaSlug: $schemaSlug);
		}

		return $this->rows[$schemaSlug];
	}//end rowsOf()

	/**
	 * What the mailings did.
	 *
	 * @param string $from Week start, inclusive.
	 * @param string $to Week end, inclusive.
	 *
	 * @return array<string, mixed> `sent`, `clicks` and one highlight line.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function mail(string $from, string $to): array {
		$sent   = $this->sentBlasts(week: [$from, $to]);
		$clicks = $this->clickCount(week: [$from, $to]);

		$highlights = [];
		if ($sent > 0 || $clicks > 0) {
			$highlights[] = sprintf('%d mailings went out and drew %d clicks.', $sent, $clicks);
		}

		return ['sent' => $sent, 'clicks' => $clicks, 'highlights' => $highlights];
	}//end mail()

	/**
	 * How many mailings went out in the week.
	 *
	 * @param array<int, string> $week Week start and end, inclusive.
	 *
	 * @return int The count.
	 */
	private function sentBlasts(array $week): int {
		$sent = 0;
		foreach ($this->rowsOf(schemaSlug: $this->store->schemaSlug('blast_schema', 'blast')) as $blast) {
			if ($this->inWeek(value: ($blast['sentAt'] ?? ''), week: $week) === true) {
				$sent++;
			}
		}

		return $sent;
	}//end sentBlasts()

	/**
	 * How many click touchpoints fell in the week.
	 *
	 * @param array<int, string> $week Week start and end, inclusive.
	 *
	 * @return int The count.
	 */
	private function clickCount(array $week): int {
		$clicks = 0;
		foreach ($this->rowsOf(schemaSlug: $this->store->schemaSlug('touchpoint_schema', 'touchpoint')) as $touchpoint) {
			$isClick = ((string)($touchpoint['kind'] ?? '') === 'click');
			if ($isClick === true && $this->inWeek(value: ($touchpoint['occurredAt'] ?? ''), week: $week) === true) {
				$clicks++;
			}
		}

		return $clicks;
	}//end clickCount()

	/**
	 * What the social posts did.
	 *
	 * @param string $from Week start, inclusive.
	 * @param string $to Week end, inclusive.
	 *
	 * @return array<string, mixed> `published`, `views` and one highlight line.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function social(string $from, string $to): array {
		$published = 0;
		$views = 0;
		$schema = $this->store->schemaSlug('socialPublication_schema', 'socialPublication');
		foreach ($this->rowsOf(schemaSlug: $schema) as $publication) {
			if ($this->inWeek(value: ($publication['publishedAt'] ?? ''), week: [$from, $to]) === false) {
				continue;
			}

			$published++;
			$metrics = (array)($publication['metrics'] ?? []);
			$views += (int)($metrics['views'] ?? 0);
		}

		$highlights = [];
		if ($published > 0) {
			$highlights[] = sprintf('%d posts were published and were seen %d times.', $published, $views);
		}

		return ['published' => $published, 'views' => $views, 'highlights' => $highlights];
	}//end social()

	/**
	 * What search did, and the queries worth writing about.
	 *
	 * @param string $from Week start, inclusive.
	 * @param string $to Week end, inclusive.
	 *
	 * @return array<string, mixed> `clicks`, `impressions`, one highlight line
	 *         and the week's queries, most-shown first.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function search(string $from, string $to): array {
		$tally = ['clicks' => 0, 'impressions' => 0, 'byQuery' => []];
		$schema = $this->store->schemaSlug('searchQueryDaily_schema', 'searchQueryDaily');
		foreach ($this->rowsOf(schemaSlug: $schema) as $row) {
			if ($this->inWeek(value: ($row['date'] ?? ''), week: [$from, $to]) === true) {
				$tally = $this->withSearchRow(tally: $tally, row: $row);
			}
		}

		return $this->searchFigures(tally: $tally);
	}//end search()

	/**
	 * The tally with one search row: its clicks and impressions, and its
	 * impressions under its (trimmed, non-blank) query.
	 *
	 * @param array{clicks: int, impressions: int, byQuery: array<string, int>} $tally The tally so far.
	 * @param array<string, mixed>                                               $row   The search row.
	 *
	 * @return array{clicks: int, impressions: int, byQuery: array<string, int>}
	 */
	private function withSearchRow(array $tally, array $row): array {
		$tally['clicks'] += (int)($row['clicks'] ?? 0);
		$tally['impressions'] += (int)($row['impressions'] ?? 0);

		$query = trim((string)($row['query'] ?? ''));
		if ($query !== '') {
			$tally['byQuery'][$query] = (($tally['byQuery'][$query] ?? 0) + (int)($row['impressions'] ?? 0));
		}

		return $tally;
	}//end withSearchRow()

	/**
	 * The week's search figures: the totals, a highlight when the site was
	 * shown at all, and the queries by impressions as ideas.
	 *
	 * @param array{clicks: int, impressions: int, byQuery: array<string, int>} $tally The tally.
	 *
	 * @return array{clicks: int, impressions: int, highlights: array<int, string>, ideas: array<int, string>}
	 */
	private function searchFigures(array $tally): array {
		$byQuery = $tally['byQuery'];
		arsort($byQuery);

		$highlights = [];
		if ($tally['impressions'] > 0) {
			$highlights[] = sprintf('Search showed the site %d times and brought %d visits.', $tally['impressions'], $tally['clicks']);
		}

		return ['clicks' => $tally['clicks'], 'impressions' => $tally['impressions'], 'highlights' => $highlights, 'ideas' => array_keys($byQuery)];
	}//end searchFigures()

	/**
	 * What the competitors did, and what they wrote about.
	 *
	 * Phase 5 landed `watchEvent` on development, so this is a real source
	 * rather than the absent one an earlier draft of this change reported.
	 *
	 * @param string $from Week start, inclusive.
	 * @param string $to Week end, inclusive.
	 *
	 * @return array<string, mixed> `moves`, one highlight line, and the
	 *         titles worth writing about, most relevant first.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function watch(string $from, string $to): array {
		$moves = 0;
		$byTitle = [];
		$schema = $this->store->schemaSlug('watchEvent_schema', 'watchEvent');
		foreach ($this->rowsOf(schemaSlug: $schema) as $event) {
			if ($this->inWeek(value: ($event['seenAt'] ?? ''), week: [$from, $to]) === false) {
				continue;
			}

			$moves++;
			$title = trim((string)($event['title'] ?? ''));
			if ($title !== '') {
				$byTitle[$title] = max(($byTitle[$title] ?? 0), (int)($event['relevanceScore'] ?? 0));
			}
		}

		arsort($byTitle);

		$highlights = [];
		if ($moves > 0) {
			$highlights[] = sprintf('Competitors published %d things worth looking at.', $moves);
		}

		return ['moves' => $moves, 'highlights' => $highlights, 'ideas' => array_keys($byTitle)];
	}//end watch()

	/**
	 * Whether one collection has anything at all to read on this instance.
	 *
	 * @param string $schemaSlug The schema to probe.
	 *
	 * @return bool True when it holds at least one row.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-reads-four-sources-and-names-the-ones-with-nothing-in-them
	 */
	public function readable(string $schemaSlug): bool {
		return ($this->rowsOf(schemaSlug: $schemaSlug) !== []);
	}//end readable()

	/**
	 * Whether a date-ish value falls inside the week.
	 *
	 * @param mixed $value A date or date-time string.
	 * @param array{0: string, 1: string} $week Week start and end, both inclusive.
	 *
	 * @return bool True when it counts.
	 */
	private function inWeek(mixed $value, array $week): bool {
		[$from, $to] = $week;
		if (is_string($value) === false || trim($value) === '') {
			return false;
		}

		$day = substr(trim($value), 0, 10);
		return ($day >= $from && $day <= $to);
	}//end inWeek()
}//end class
