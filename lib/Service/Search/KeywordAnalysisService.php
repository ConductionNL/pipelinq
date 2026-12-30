<?php

/**
 * Pipelinq KeywordAnalysisService.
 *
 * The four derivations phase 5 makes over the `searchQueryDaily` rows phase 2
 * imports: position buckets, striking distance, cannibalisation and content
 * gaps.
 *
 * EVERY METHOD IS PURE. It takes rows and returns findings; it resolves no
 * service, reads no configuration and writes nothing. That is not tidiness:
 * these four predicates are the substance of the phase and each can be wrong
 * in a way no integration test would notice, so every threshold is an argument
 * with a documented default and every boundary is asserted from both sides in
 * the unit suite.
 *
 * NOTHING HERE CREATES A KEYWORD TARGET. A finding is a proposal. A striking-
 * distance list recomputed daily would otherwise create and delete records
 * under the marketer's hands, and a keyword target is a commitment somebody is
 * going to write a page against. {@see KeywordTargetService::confirm()} is the
 * only write path.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Search
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-queries-are-grouped-into-position-buckets
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Search;

/**
 * Position buckets, striking distance, cannibalisation and content gaps.
 *
 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-queries-are-grouped-into-position-buckets
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Four independent
 *  derivations over one row shape, each a short predicate with its own
 *  thresholds. They are together because they share the per-query and
 *  per-page aggregation and because a marketer reads them as one answer;
 *  splitting them into four classes would duplicate that aggregation four
 *  times and let the four copies drift, which is the defect this class is
 *  written to avoid.
 * @SuppressWarnings(PHPMD.StaticAccess) `ExpectedCtrCurve::rateAt()` is a
 *  pure lookup over a documented constant table. It holds no state and no
 *  collaborators, so there is nothing an injected instance could carry;
 *  making it a service would add DI wiring around a table.
 */
class KeywordAnalysisService {

	/**
	 * The bucket labels, in order, with their inclusive upper bound. A
	 * boundary belongs to the LOWER bucket, so exactly 3.0 is `1-3`.
	 *
	 * @var array<string, float>
	 */
	public const BUCKETS = [
		'1-3' => 3.0,
		'4-10' => 10.0,
		'11-20' => 20.0,
	];

	/**
	 * The bucket everything above the last bound falls into.
	 *
	 * @var string
	 */
	public const TAIL_BUCKET = '21+';

	/**
	 * Impressions a query needs over the window before any derivation calls
	 * it a finding. A hundred is roughly "somebody would notice this".
	 *
	 * @var int
	 */
	public const DEFAULT_MIN_IMPRESSIONS = 100;

	/**
	 * The lowest position that counts as striking distance. Above position
	 * eight there is little left to win by writing.
	 *
	 * @var float
	 */
	public const STRIKING_FROM = 8.0;

	/**
	 * The highest position that counts. Beyond twenty a paragraph is not what
	 * is missing.
	 *
	 * @var float
	 */
	public const STRIKING_TO = 20.0;

	/**
	 * The share of a query's impressions a second page must carry before it
	 * makes the query a cannibalisation finding.
	 *
	 * @var float
	 */
	public const DEFAULT_MIN_PAGE_SHARE = 0.20;

	/**
	 * How far below the better page's rate the combined rate must fall before
	 * the loss counts as material.
	 *
	 * @var float
	 */
	public const DEFAULT_MATERIALITY = 0.10;

	/**
	 * Tokens shorter than this never decide whether a page carries a query.
	 *
	 * @var int
	 */
	public const MIN_TOKEN_LENGTH = 3;

	/**
	 * Dutch and English words that carry no topic. Deliberately short: a long
	 * stop list starts removing terms people actually search for.
	 *
	 * @var array<int, string>
	 */
	public const STOP_WORDS = [
		'aan', 'als', 'bij', 'dat', 'deze', 'die', 'een', 'het', 'hoe', 'ik',
		'kan', 'met', 'niet', 'om', 'ook', 'van', 'voor', 'wat', 'zijn',
		'and', 'are', 'can', 'for', 'how', 'the', 'was', 'what', 'which',
		'with', 'you', 'your',
	];

	/**
	 * Group the queries of a window into position buckets.
	 *
	 * @param array<int, array<string, mixed>> $rows `searchQueryDaily` rows.
	 *
	 * @return array<int, array{bucket: string, queries: int, clicks: int, impressions: int}> One entry per bucket, in order.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-queries-are-grouped-into-position-buckets
	 */
	public function positionBuckets(array $rows): array {
		$labels = array_merge(array_keys(self::BUCKETS), [self::TAIL_BUCKET]);
		$out = [];
		foreach ($labels as $label) {
			$out[$label] = ['bucket' => $label, 'queries' => 0, 'clicks' => 0, 'impressions' => 0];
		}

		foreach ($this->byQuery(rows: $rows) as $entry) {
			if ($entry['impressions'] <= 0) {
				continue;
			}

			$label = $this->bucketOf(position: $entry['position']);
			$out[$label]['queries']++;
			$out[$label]['clicks'] += $entry['clicks'];
			$out[$label]['impressions'] += $entry['impressions'];
		}

		return array_values($out);
	}//end positionBuckets()

	/**
	 * The bucket a position falls in. A boundary belongs to the lower bucket.
	 *
	 * @param float $position The impressions-weighted mean position.
	 *
	 * @return string One of {@see BUCKETS} or {@see TAIL_BUCKET}.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-queries-are-grouped-into-position-buckets
	 */
	public function bucketOf(float $position): string {
		foreach (self::BUCKETS as $label => $bound) {
			if ($position <= $bound) {
				return $label;
			}
		}

		return self::TAIL_BUCKET;
	}//end bucketOf()

	/**
	 * Queries that sit one push away from page one.
	 *
	 * @param array<int, array<string, mixed>> $rows `searchQueryDaily` rows.
	 * @param int $minImpressions Impressions a query needs to qualify.
	 *
	 * @return array<int, array<string, mixed>> Findings, most impressions first.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-striking-distance-queries-are-queries-one-push-from-page-one
	 */
	public function strikingDistance(array $rows, int $minImpressions = self::DEFAULT_MIN_IMPRESSIONS): array {
		$out = [];
		foreach ($this->byQuery(rows: $rows) as $entry) {
			$finding = self::strikingFinding(entry: $entry, minImpressions: $minImpressions);
			if ($finding !== null) {
				$out[] = $finding;
			}
		}

		usort(
			$out,
			static function (array $a, array $b): int {
				return [$b['impressions'], $b['shortfall'], $a['query']] <=> [$a['impressions'], $a['shortfall'], $b['query']];
			}
		);

		return $out;
	}//end strikingDistance()

	/**
	 * The striking-distance finding for one query, or null when it does not qualify.
	 *
	 * @param array<string, mixed> $entry          One query's aggregate.
	 * @param int                  $minImpressions Impressions a query needs to qualify.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function strikingFinding(array $entry, int $minImpressions): ?array {
		if (self::inStrikingRange(entry: $entry, minImpressions: $minImpressions) === false) {
			return null;
		}

		$ctr = ($entry['clicks'] / $entry['impressions']);
		$expected = ExpectedCtrCurve::rateAt(position: $entry['position']);
		if ($ctr >= $expected) {
			return null;
		}

		return [
			'query' => $entry['query'],
			'clicks' => $entry['clicks'],
			'impressions' => $entry['impressions'],
			'ctr' => round($ctr, 4),
			'position' => round($entry['position'], 1),
			'expectedCtr' => round($expected, 4),
			'shortfall' => round(($expected - $ctr), 4),
			'topPage' => $entry['topPage'],
		];
	}//end strikingFinding()

	/**
	 * Whether a query has enough impressions and sits between the striking positions.
	 *
	 * @param array<string, mixed> $entry          One query's aggregate.
	 * @param int                  $minImpressions Impressions a query needs to qualify.
	 *
	 * @return bool
	 */
	private static function inStrikingRange(array $entry, int $minImpressions): bool {
		if ($entry['impressions'] < $minImpressions || $entry['impressions'] <= 0) {
			return false;
		}

		return $entry['position'] >= self::STRIKING_FROM && $entry['position'] <= self::STRIKING_TO;
	}//end inStrikingRange()

	/**
	 * Queries where two of our pages are competing and costing each other
	 * clicks.
	 *
	 * The naive predicate, "the combined rate is below the better page's
	 * rate", is true for nearly every query with two pages: a combined rate
	 * is a weighted average and an average sits below its maximum whenever
	 * the terms differ. Two guards make the finding mean something. A page
	 * must carry a real share of the impressions, so one stray page cannot
	 * create a finding, and the loss must be material.
	 *
	 * @param array<int, array<string, mixed>> $rows `searchQueryDaily` rows.
	 * @param int $minImpressions Impressions the query needs to qualify.
	 * @param float $minPageShare The share a second page must carry.
	 * @param float $materiality How far below the better rate the combined rate must fall.
	 *
	 * @return array<int, array<string, mixed>> Findings, most impressions first.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-cannibalisation-names-two-pages-competing-for-one-query
	 */
	public function cannibalisation(
		array $rows,
		int $minImpressions = self::DEFAULT_MIN_IMPRESSIONS,
		float $minPageShare = self::DEFAULT_MIN_PAGE_SHARE,
		float $materiality = self::DEFAULT_MATERIALITY,
	): array {
		return $this->cannibalisationFindings(
			rows: $rows,
			thresholds: ['minImpressions' => $minImpressions, 'minPageShare' => $minPageShare, 'materiality' => $materiality]
		);
	}//end cannibalisation()

	/**
	 * The cannibalisation findings of every query, most impressions first.
	 *
	 * @param array<int, array<string, mixed>>                                 $rows       `searchQueryDaily` rows.
	 * @param array{minImpressions: int, minPageShare: float, materiality: float} $thresholds The qualifying thresholds.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cannibalisationFindings(array $rows, array $thresholds): array {
		$out = [];
		foreach ($this->byQueryAndPage(rows: $rows) as $query => $pages) {
			$finding = $this->cannibalised(pages: $pages, thresholds: $thresholds);
			if ($finding !== null) {
				$out[] = (['query' => $query] + $finding);
			}
		}

		return self::mostImpressionsFirst(findings: $out);
	}//end cannibalisationFindings()

	/**
	 * The cannibalisation finding (without its query) for one query's pages, or null.
	 *
	 * @param array<string, array<string, mixed>>                              $pages      The query's per-page entries.
	 * @param array{minImpressions: int, minPageShare: float, materiality: float} $thresholds The qualifying thresholds.
	 *
	 * @return array<string, mixed>|null
	 */
	private function cannibalised(array $pages, array $thresholds): ?array {
		$totals = $this->pageTotals(pages: $pages);
		if ($totals['impressions'] < $thresholds['minImpressions'] || $totals['impressions'] <= 0) {
			return null;
		}

		$contenders = $this->contenders(pages: $pages, minPageShare: $thresholds['minPageShare']);
		return $this->materialLoss(contest: new QueryContest(totals: $totals, contenders: $contenders), materiality: $thresholds['materiality']);
	}//end cannibalised()

	/**
	 * The cannibalisation finding (without its query) when at least two pages
	 * compete and the combined rate falls materially below the best page's.
	 *
	 * @param QueryContest $contest     The query's totals and contending pages.
	 * @param float        $materiality How far below the better rate the combined rate must fall.
	 *
	 * @return array<string, mixed>|null
	 */
	private function materialLoss(QueryContest $contest, float $materiality): ?array {
		if (count($contest->contenders) < 2) {
			return null;
		}

		$totals = $contest->totals;
		$combined = ($totals['clicks'] / $totals['impressions']);
		$best = $this->bestPage(contenders: $contest->contenders);
		if ($combined > ($best['ctr'] * (1.0 - $materiality))) {
			return null;
		}

		return [
			'clicks' => $totals['clicks'],
			'impressions' => $totals['impressions'],
			'combinedCtr' => round($combined, 4),
			'bestPage' => $best['page'],
			'bestPageCtr' => round($best['ctr'], 4),
			'pages' => array_values($contest->contenders),
		];
	}//end materialLoss()

	/**
	 * Queries with demand that no page of ours answers.
	 *
	 * A page carries a query when EVERY significant token of the query
	 * appears in that page's title-and-headings text. Requiring every token
	 * rather than any is deliberate: "woo verzoek indienen" is not answered
	 * by a page whose title merely contains "verzoek".
	 *
	 * @param array<int, array<string, mixed>> $rows `searchQueryDaily` rows.
	 * @param array<int, array<string, mixed>> $pages Crawled pages, each with `url` and `text`.
	 * @param int $minImpressions Impressions the query needs to qualify.
	 *
	 * @return array<int, array<string, mixed>> Gaps, most impressions first.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-a-content-gap-is-a-query-no-page-of-ours-answers
	 */
	public function contentGaps(array $rows, array $pages, int $minImpressions = self::DEFAULT_MIN_IMPRESSIONS): array {
		if ($pages === []) {
			return [];
		}

		$haystacks = $this->haystacksOf(pages: $pages);
		$entries = self::withImpressions(entries: $this->byQuery(rows: $rows), minImpressions: $minImpressions);

		return self::mostImpressionsFirst(findings: $this->gapsAmong(entries: $entries, haystacks: $haystacks));
	}//end contentGaps()

	/**
	 * The query entries with at least the impressions to qualify.
	 *
	 * @param array<int|string, array<string, mixed>> $entries        The query entries.
	 * @param int                                     $minImpressions Impressions a query needs.
	 *
	 * @return array<int|string, array<string, mixed>> The qualifying entries.
	 */
	private static function withImpressions(array $entries, int $minImpressions): array {
		return array_filter(
			$entries,
			static fn (array $entry): bool => ($entry['impressions'] < $minImpressions) === false
		);
	}//end withImpressions()

	/**
	 * The gap findings of the qualifying queries.
	 *
	 * @param array<array-key, array<string, mixed>> $entries   The per-query entries with enough impressions.
	 * @param array<string, string>                  $haystacks The normalised text per page URL.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function gapsAmong(array $entries, array $haystacks): array {
		$out = [];
		foreach ($entries as $entry) {
			$gap = $this->gapFinding(entry: $entry, haystacks: $haystacks);
			if ($gap !== null) {
				$out[] = $gap;
			}
		}

		return $out;
	}//end gapsAmong()

	/**
	 * Normalised title-and-headings text per crawled page URL.
	 *
	 * @param array<int, array<string, mixed>> $pages Crawled pages, each with `url` and `text`.
	 *
	 * @return array<string, string>
	 */
	private function haystacksOf(array $pages): array {
		$haystacks = [];
		foreach ($pages as $page) {
			$haystacks[(string)($page['url'] ?? '')] = $this->normalise(value: (string)($page['text'] ?? ''));
		}

		return $haystacks;
	}//end haystacksOf()

	/**
	 * The gap for one query, or null when it has no significant tokens or a page carries them all.
	 *
	 * @param array<string, mixed>  $entry     One query's aggregate.
	 * @param array<string, string> $haystacks Normalised page text by URL.
	 *
	 * @return array<string, mixed>|null
	 */
	private function gapFinding(array $entry, array $haystacks): ?array {
		$tokens = $this->significantTokens(value: $entry['query']);
		if ($tokens === [] || $this->anyPageCarries(tokens: $tokens, haystacks: $haystacks) === true) {
			return null;
		}

		return [
			'query' => $entry['query'],
			'clicks' => $entry['clicks'],
			'impressions' => $entry['impressions'],
			'position' => round($entry['position'], 1),
			'terms' => $tokens,
		];
	}//end gapFinding()

	/**
	 * Findings sorted most impressions first, then by query.
	 *
	 * @param array<int, array<string, mixed>> $findings The findings.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function mostImpressionsFirst(array $findings): array {
		usort(
			$findings,
			static function (array $a, array $b): int {
				return [$b['impressions'], $a['query']] <=> [$a['impressions'], $b['query']];
			}
		);

		return $findings;
	}//end mostImpressionsFirst()

	/**
	 * The significant tokens of a phrase: normalised, short ones and stop
	 * words dropped.
	 *
	 * @param string $value The phrase.
	 *
	 * @return array<int, string> The tokens, deduplicated, in order.
	 *
	 * @spec openspec/specs/marketing-keyword-intelligence/spec.md#requirement-a-content-gap-is-a-query-no-page-of-ours-answers
	 */
	public function significantTokens(string $value): array {
		$parts = preg_split('/[^a-z0-9]+/', $this->normalise(value: $value));
		if (is_array($parts) === false) {
			return [];
		}

		$out = [];
		foreach ($parts as $part) {
			if (strlen($part) < self::MIN_TOKEN_LENGTH || in_array($part, self::STOP_WORDS, true) === true) {
				continue;
			}

			$out[$part] = true;
		}

		return array_keys($out);
	}//end significantTokens()

	/**
	 * Lowercase, strip diacritics, collapse whitespace.
	 *
	 * @param string $value The text.
	 *
	 * @return string The normalised text.
	 */
	private function normalise(string $value): string {
		$lower = mb_strtolower($value, 'UTF-8');
		$folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $lower);
		if (is_string($folded) === false) {
			$folded = $lower;
		}

		$collapsed = preg_replace('/\s+/', ' ', $folded);
		if (is_string($collapsed) === false) {
			$collapsed = $folded;
		}

		return trim($collapsed);
	}//end normalise()

	/**
	 * Whether any crawled page carries every token.
	 *
	 * @param array<int, string> $tokens The query's significant tokens.
	 * @param array<string, string> $haystacks Normalised page text by URL.
	 *
	 * @return bool
	 */
	private function anyPageCarries(array $tokens, array $haystacks): bool {
		foreach ($haystacks as $text) {
			$carries = true;
			foreach ($tokens as $token) {
				if (str_contains($text, $token) === false) {
					$carries = false;
					break;
				}
			}

			if ($carries === true) {
				return true;
			}
		}

		return false;
	}//end anyPageCarries()

	/**
	 * Aggregate rows per query: clicks and impressions summed, position as
	 * the impressions-weighted mean, and the page with the most impressions.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array{query: string, clicks: int, impressions: int, position: float, topPage: string}>
	 */
	private function byQuery(array $rows): array {
		$acc = [];
		foreach ($rows as $row) {
			$query = trim((string)($row['query'] ?? ''));
			if ($query !== '') {
				$acc[$query] = self::addQueryRow(
					entry: ($acc[$query] ?? ['query' => $query, 'clicks' => 0, 'impressions' => 0, 'weighted' => 0.0, 'pages' => []]),
					row: $row
				);
			}
		}

		return array_map(static fn (array $entry): array => self::queryAggregate(entry: $entry), array_values($acc));
	}//end byQuery()

	/**
	 * Add one row to a query's running totals and its per-page impressions.
	 *
	 * @param array<string, mixed> $entry The running totals.
	 * @param array<string, mixed> $row   The row.
	 *
	 * @return array<string, mixed>
	 */
	private static function addQueryRow(array $entry, array $row): array {
		$impressions = max(0, (int)($row['impressions'] ?? 0));
		$entry['clicks'] += max(0, (int)($row['clicks'] ?? 0));
		$entry['impressions'] += $impressions;
		$entry['weighted'] += ((float)($row['position'] ?? 0.0) * (float)$impressions);
		$page = (string)($row['page'] ?? '');
		if ($page !== '') {
			$entry['pages'][$page] = (($entry['pages'][$page] ?? 0) + $impressions);
		}

		return $entry;
	}//end addQueryRow()

	/**
	 * A query's aggregate: weighted mean position and the page with the most impressions.
	 *
	 * @param array<string, mixed> $entry The running totals.
	 *
	 * @return array{query: string, clicks: int, impressions: int, position: float, topPage: string}
	 */
	private static function queryAggregate(array $entry): array {
		$position = 0.0;
		if ($entry['impressions'] > 0) {
			$position = ($entry['weighted'] / $entry['impressions']);
		}

		arsort($entry['pages']);

		return [
			'query' => $entry['query'],
			'clicks' => (int)$entry['clicks'],
			'impressions' => (int)$entry['impressions'],
			'position' => $position,
			'topPage' => (string)(array_key_first($entry['pages']) ?? ''),
		];
	}//end queryAggregate()

	/**
	 * Aggregate rows per query and page.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, array{page: string, clicks: int, impressions: int, weighted: float}>>
	 */
	private function byQueryAndPage(array $rows): array {
		$acc = [];
		foreach ($rows as $row) {
			$query = trim((string)($row['query'] ?? ''));
			$page = trim((string)($row['page'] ?? ''));
			if ($query === '' || $page === '') {
				continue;
			}

			$impressions = max(0, (int)($row['impressions'] ?? 0));
			$entry = ($acc[$query][$page] ?? ['page' => $page, 'clicks' => 0, 'impressions' => 0, 'weighted' => 0.0]);
			$entry['clicks'] += max(0, (int)($row['clicks'] ?? 0));
			$entry['impressions'] += $impressions;
			$entry['weighted'] += ((float)($row['position'] ?? 0.0) * (float)$impressions);
			$acc[$query][$page] = $entry;
		}

		return $acc;
	}//end byQueryAndPage()

	/**
	 * Clicks and impressions summed over a query's pages.
	 *
	 * @param array<string, array<string, mixed>> $pages The per-page entries.
	 *
	 * @return array{clicks: int, impressions: int}
	 */
	private function pageTotals(array $pages): array {
		$clicks = 0;
		$impressions = 0;
		foreach ($pages as $entry) {
			$clicks += (int)$entry['clicks'];
			$impressions += (int)$entry['impressions'];
		}

		return ['clicks' => $clicks, 'impressions' => $impressions];
	}//end pageTotals()

	/**
	 * The pages carrying at least the minimum share of the query.
	 *
	 * @param array<string, array<string, mixed>> $pages The per-page entries of a query with impressions.
	 * @param float $minPageShare The minimum share.
	 *
	 * @return array<string, array<string, mixed>> The contenders, with their rates.
	 */
	private function contenders(array $pages, float $minPageShare): array {
		$queryImpressions = $this->pageTotals(pages: $pages)['impressions'];
		$out = [];
		foreach ($pages as $page => $entry) {
			$impressions = (int)$entry['impressions'];
			if ($impressions <= 0 || ($impressions / $queryImpressions) < $minPageShare) {
				continue;
			}

			$out[$page] = [
				'page' => (string)$entry['page'],
				'clicks' => (int)$entry['clicks'],
				'impressions' => $impressions,
				'ctr' => round(((int)$entry['clicks'] / $impressions), 4),
				'position' => round(((float)$entry['weighted'] / (float)$impressions), 1),
			];
		}

		return $out;
	}//end contenders()

	/**
	 * The contender with the best click-through rate.
	 *
	 * @param array<string, array<string, mixed>> $contenders The contenders.
	 *
	 * @return array{page: string, ctr: float}
	 */
	private function bestPage(array $contenders): array {
		$best = ['page' => '', 'ctr' => 0.0];
		foreach ($contenders as $entry) {
			$ctr = (float)$entry['ctr'];
			if ($ctr > $best['ctr']) {
				$best = ['page' => (string)$entry['page'], 'ctr' => $ctr];
			}
		}

		return $best;
	}//end bestPage()
}//end class
