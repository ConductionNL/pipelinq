<?php

/**
 * Pipelinq marketing: the blast performance overview in one answer.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\Contracts\AttributionServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastPerformanceOverviewInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SegmentServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;

/**
 * Answers the Blast performance page in one read: one overview row per
 * blast sent in the period, one row per A/B pair with its chi-square
 * verdict, and the deals attributed per blast and in total. The blasts come
 * from the blast listing, which only returns what the caller may read, so a
 * blast the caller cannot read is never counted.
 *
 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
 */
final class BlastPerformanceOverview implements BlastPerformanceOverviewInterface {
	/**
	 * The listing page size.
	 */
	private const PAGE_SIZE = 100;

	/**
	 * The most listing pages one overview reads.
	 */
	private const MAX_PAGES = 20;

	/**
	 * Deliveries each variant needs before the verdict is final.
	 */
	public const AB_MIN_DELIVERED = 500;

	/**
	 * Seconds both variants must have been out before the verdict is final.
	 */
	public const AB_MIN_ELAPSED_SECONDS = 86400;

	/**
	 * The p-value under which a difference counts as significant.
	 */
	public const P_VALUE_ALPHA = 0.05;

	/**
	 * Segment names read so far, by segment id.
	 *
	 * @var array<string, string>
	 */
	private array $segmentNames = [];

	/**
	 * Constructor.
	 *
	 * @param BlastServiceInterface       $blastService       The blast listing.
	 * @param AttributionServiceInterface $attributionService The attribution roll-up.
	 * @param SegmentServiceInterface     $segmentService     The segment lookup.
	 * @param AbTestStatistics            $statistics         The A/B arithmetic.
	 * @param ITimeFactory                $timeFactory        The clock.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function __construct(
		private readonly BlastServiceInterface $blastService,
		private readonly AttributionServiceInterface $attributionService,
		private readonly SegmentServiceInterface $segmentService,
		private readonly AbTestStatistics $statistics,
		private readonly ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * The overview, A/B verdicts and attribution of the blasts sent in a period.
	 *
	 * @param string|null $from Period start `YYYY-MM-DD`, inclusive; open when null.
	 * @param string|null $to   Period end `YYYY-MM-DD`, inclusive; open when null.
	 *
	 * @return array{overview: list<array<string, mixed>>, abTests: list<array<string, mixed>>, attribution: array<string, mixed>}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	#[Override]
	public function forPeriod(?string $from, ?string $to): array {
		$blasts = $this->blastsInPeriod(from: $this->dayStart(day: $from), to: $this->dayEnd(day: $to));

		return [
			'overview' => $this->overview(blasts: $blasts),
			'abTests' => $this->abTests(blasts: $blasts),
			'attribution' => $this->attribution(blasts: $blasts),
		];
	}//end forPeriod()

	/**
	 * Every readable blast whose send moment falls in the period.
	 *
	 * @param int|null $from Period start as a timestamp, or null.
	 * @param int|null $to   Period end as a timestamp, or null.
	 *
	 * @return list<array<string, mixed>> The blasts, newest first.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function blastsInPeriod(?int $from, ?int $to): array {
		$found = [];
		$pages = 1;
		for ($page = 1; $page <= min($pages, self::MAX_PAGES); $page++) {
			$envelope = $this->blastService->listBlasts(status: null, page: $page, limit: self::PAGE_SIZE);
			$pages    = (int)($envelope['pagination']['pages'] ?? 1);
			foreach (($envelope['data'] ?? []) as $blast) {
				if ($this->inPeriod(sent: $this->sentAt(blast: $blast), period: [$from, $to]) === true) {
					$found[] = $blast;
				}
			}
		}

		return $found;
	}//end blastsInPeriod()

	/**
	 * Whether a send moment falls in a period with open ends.
	 *
	 * @param int|null                      $sent   The send moment, or null when the blast has none.
	 * @param array{0: int|null, 1: int|null} $period The start and end, null when open.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function inPeriod(?int $sent, array $period): bool {
		if ($sent === null) {
			return false;
		}

		return ($period[0] === null || $sent >= $period[0]) && ($period[1] === null || $sent <= $period[1]);
	}//end inPeriod()

	/**
	 * One row per blast: its counts and its open and click rate over delivered.
	 *
	 * @param list<array<string, mixed>> $blasts The blasts.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function overview(array $blasts): array {
		$rows = [];
		foreach ($blasts as $blast) {
			$rows[] = [
				'id' => $this->idOf(blast: $blast),
				'name' => (string)($blast['name'] ?? ''),
				'segmentName' => $this->segmentName(segmentId: (string)($blast['segmentId'] ?? '')),
				'status' => (string)($blast['status'] ?? 'draft'),
			] + $this->counts(totals: $this->totalsOf(blast: $blast));
		}

		return $rows;
	}//end overview()

	/**
	 * The counts of a blast's totals, with the open and click rate over delivered.
	 *
	 * @param array<string, mixed> $totals The totals.
	 *
	 * @return array{sent: int, delivered: int, opens: int, clicks: int, unsubscribed: int, openRate: float, clickRate: float}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function counts(array $totals): array {
		$delivered = (int)($totals['delivered'] ?? 0);
		$opens     = (int)($totals['opened'] ?? 0);
		$clicks    = (int)($totals['clicked'] ?? 0);

		return [
			'sent' => (int)($totals['sent'] ?? 0),
			'delivered' => $delivered,
			'opens' => $opens,
			'clicks' => $clicks,
			'unsubscribed' => (int)($totals['unsubscribed'] ?? 0),
			'openRate' => $this->statistics->rate(count: $opens, delivered: $delivered),
			'clickRate' => $this->statistics->rate(count: $clicks, delivered: $delivered),
		];
	}//end counts()

	/**
	 * A segment's name, read once per segment; its id when it has none.
	 *
	 * @param string $segmentId The segment id, empty when the blast names none.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function segmentName(string $segmentId): string {
		if ($segmentId === '') {
			return '';
		}

		if (array_key_exists($segmentId, $this->segmentNames) === false) {
			$segment = $this->segmentService->getSegmentById(segmentId: $segmentId);
			$this->segmentNames[$segmentId] = (string)($segment['name'] ?? $segmentId);
		}

		return $this->segmentNames[$segmentId];
	}//end segmentName()

	/**
	 * One row per A/B pair: a parent in the period and its first variant.
	 *
	 * @param list<array<string, mixed>> $blasts The blasts.
	 *
	 * @return list<array<string, mixed>> The pairs, in blast order.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function abTests(array $blasts): array {
		$byId = [];
		foreach ($blasts as $blast) {
			$byId[$this->idOf(blast: $blast)] = $blast;
		}

		$pairs = [];
		foreach ($blasts as $variant) {
			$parentId = (string)($variant['abVariantOf'] ?? '');
			if (isset($byId[$parentId]) === true && isset($pairs[$parentId]) === false) {
				$pairs[$parentId] = $this->abPair(parent: $byId[$parentId], variant: $variant);
			}
		}

		return array_values($pairs);
	}//end abTests()

	/**
	 * The figures and verdict of one A/B pair.
	 *
	 * @param array<string, mixed> $parent  Variant A, the parent blast.
	 * @param array<string, mixed> $variant Variant B.
	 *
	 * @return array<string, mixed> The pair.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function abPair(array $parent, array $variant): array {
		$a      = $this->statistics->variantStats(blast: $parent);
		$b      = $this->statistics->variantStats(blast: $variant);
		$pValue = $this->statistics->chiSquarePValue(a: $a, b: $b);

		return [
			'id' => $this->idOf(blast: $parent),
			'name' => (string)($parent['name'] ?? ''),
			'variantA' => ['id' => $this->idOf(blast: $parent)] + $a,
			'variantB' => ['id' => $this->idOf(blast: $variant)] + $b,
			'pValue' => $pValue,
			'higherVariant' => $this->statistics->higherVariant(a: $a, b: $b),
			'significant' => $pValue !== null && $pValue < self::P_VALUE_ALPHA,
			'final' => $this->isFinal(blasts: [$parent, $variant], stats: [$a, $b]),
		];
	}//end abPair()

	/**
	 * Whether an A/B verdict is final: 500 delivered per variant, both out for a day.
	 *
	 * @param list<array<string, mixed>>     $blasts Both blasts of the pair.
	 * @param list<array{delivered: int}> $stats  Both variants' stats.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function isFinal(array $blasts, array $stats): bool {
		foreach ($stats as $variant) {
			if ($variant['delivered'] < self::AB_MIN_DELIVERED) {
				return false;
			}
		}

		foreach ($blasts as $blast) {
			if ($this->outLongEnough(blast: $blast) === false) {
				return false;
			}
		}

		return true;
	}//end isFinal()

	/**
	 * Attributed deals and value per blast that brought any, and in total.
	 *
	 * @param list<array<string, mixed>> $blasts The blasts.
	 *
	 * @return array{blasts: list<array<string, mixed>>, dealCount: int, attributedValue: float, currency: string}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function attribution(array $blasts): array {
		$result = ['blasts' => [], 'dealCount' => 0, 'attributedValue' => 0.0, 'currency' => 'EUR'];
		foreach ($blasts as $blast) {
			$row = $this->attributionRow(blast: $blast);
			$result['currency'] = $row['currency'];
			unset($row['currency']);
			if ($row['dealCount'] > 0 || $row['attributedValue'] !== 0.0) {
				$result['blasts'][]         = $row;
				$result['dealCount']       += $row['dealCount'];
				$result['attributedValue'] += $row['attributedValue'];
			}
		}

		return $result;
	}//end attribution()

	/**
	 * One blast's attributed deals and value.
	 *
	 * @param array<string, mixed> $blast The blast.
	 *
	 * @return array{id: string, name: string, dealCount: int, attributedValue: float, currency: string}
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function attributionRow(array $blast): array {
		$id      = $this->idOf(blast: $blast);
		$summary = $this->attributionService->getBlastAttributionSummary(blastId: $id);

		return [
			'id' => $id,
			'name' => (string)($blast['name'] ?? $id),
			'dealCount' => (int)($summary['dealCount'] ?? 0),
			'attributedValue' => (float)($summary['attributedValue'] ?? 0),
			'currency' => (string)($summary['currency'] ?? 'EUR'),
		];
	}//end attributionRow()

	/**
	 * A blast's totals, or none when it has no totals object.
	 *
	 * @param array<string, mixed> $blast The blast.
	 *
	 * @return array<string, mixed> The totals.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function totalsOf(array $blast): array {
		$totals = ($blast['totals'] ?? []);
		if (is_array($totals) === false) {
			return [];
		}

		return $totals;
	}//end totalsOf()

	/**
	 * Whether a blast went out at least a day ago.
	 *
	 * @param array<string, mixed> $blast The blast.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function outLongEnough(array $blast): bool {
		$sent = $this->sentAt(blast: $blast);
		if ($sent === null) {
			return false;
		}

		return ($this->timeFactory->getTime() - $sent) >= self::AB_MIN_ELAPSED_SECONDS;
	}//end outLongEnough()

	/**
	 * When a blast went out, from `sentAt`, else `completedAt`, else `scheduledFor`.
	 *
	 * @param array<string, mixed> $blast The blast.
	 *
	 * @return int|null The timestamp, or null when it has none.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function sentAt(array $blast): ?int {
		foreach (['sentAt', 'completedAt', 'scheduledFor'] as $key) {
			$value = $blast[$key] ?? null;
			if (is_string($value) === true && $value !== '') {
				$time = strtotime($value);
				if ($time === false) {
					return null;
				}

				return $time;
			}
		}

		return null;
	}//end sentAt()

	/**
	 * The start of a `YYYY-MM-DD` day in UTC, or null for an open start.
	 *
	 * @param string|null $day The day.
	 *
	 * @return int|null The timestamp.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function dayStart(?string $day): ?int {
		$date = $this->day(day: $day);
		return $date?->setTime(0, 0, 0)->getTimestamp();
	}//end dayStart()

	/**
	 * The last second of a `YYYY-MM-DD` day in UTC, or null for an open end.
	 *
	 * @param string|null $day The day.
	 *
	 * @return int|null The timestamp.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function dayEnd(?string $day): ?int {
		$date = $this->day(day: $day);
		return $date?->setTime(23, 59, 59)->getTimestamp();
	}//end dayEnd()

	/**
	 * A `YYYY-MM-DD` string as a UTC date, or null when empty or malformed.
	 *
	 * @param string|null $day The day.
	 *
	 * @return DateTimeImmutable|null The date.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function day(?string $day): ?DateTimeImmutable {
		if ($day === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return null;
		}

		$date = date_create_immutable_from_format('!Y-m-d', $day, new DateTimeZone('UTC'));
		if ($date === false) {
			return null;
		}

		return $date;
	}//end day()

	/**
	 * A blast's id, uuid or slug.
	 *
	 * @param array<string, mixed> $blast The blast.
	 *
	 * @return string The identifier.
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	private function idOf(array $blast): string {
		return (string)($blast['id'] ?? $blast['uuid'] ?? $blast['slug'] ?? '');
	}//end idOf()
}//end class
