<?php

/**
 * Pipelinq SocialMetricsService.
 *
 * What a published post did, pulled once a day and normalised to five numbers.
 *
 * THE NORMALISATION IS NOT COSMETIC. Meta and LinkedIn withdrew reach and
 * impressions in June 2026. A report built on those names would simply have
 * gone blank one morning with nothing to say why. So every network's payload
 * is reduced to views, likes, comments, shares and clicks, and the untouched
 * payload is kept beside it: when a network changes what it reports, the
 * normalisation can be recomputed from stored data instead of from a pull that
 * can no longer be made.
 *
 * A NUMBER A NETWORK DOES NOT REPORT STAYS ZERO. Mastodon publishes no view
 * count and LinkedIn no longer publishes impressions, and neither is inferred
 * from something adjacent. A zero that means "not reported" is honest; a
 * borrowed number is a measurement that looks real and is not.
 *
 * THE RANKING DIVIDES BY FOLLOWERS. Comparing a company page with 900
 * followers against a spokesperson with 4,000 on raw counts answers the wrong
 * question, so the ranking is engagement over the follower count the same pull
 * recorded. An account with no followers recorded shows no rate rather than an
 * error or an infinity, and a publication with no numbers yet sorts last
 * rather than disappearing.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\Contracts\SocialMetricsServiceInterface;
use OCA\Pipelinq\Service\Social\MeteredRead;
use OCA\Pipelinq\Service\Social\NetworkTotals;
use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use OCA\Pipelinq\Service\Social\SocialAdapterRegistry;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublicationStore;
use OCA\Pipelinq\Util\ConfiguredTenantId;
use OCA\Pipelinq\Service\Support\SocialSpendBudget;
use OCP\IAppConfig;
use Override;

/**
 * The daily metrics pull, the normalisation and the engagement ranking.
 *
 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The pull is a join across
 *  publications, accounts, adapters, the broker and the spend budget; each is
 *  consulted once per row and none of them is incidental.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `SocialGatewayResult` and
 *  `SocialPublishOutcome` are value objects with NAMED CONSTRUCTORS
 *  (`succeeded`, `failed`, `published`, `refused`). Those are static by
 *  definition, and the alternative PHPMD is asking for, a factory injected
 *  into every adapter, would add a collaborator that constructs a struct.
 */
class SocialMetricsService implements SocialMetricsServiceInterface {
	use ConfiguredTenantId;
	use SocialSpendBudget;

	/**
	 * Constructor.
	 *
	 * @param SocialPublicationStore $publications The per-account result rows.
	 * @param SocialAccountService $accounts The connected accounts.
	 * @param SocialAdapterRegistry $registry The network adapters.
	 * @param SocialBrokerGateway $gateway The brokered egress seam.
	 * @param BudgetService $budget The per-tenant spend budget, for the network that charges to read.
	 * @param IAppConfig $appConfig App config, for the tenant id.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SocialPublicationStore $publications,
		private readonly SocialAccountService $accounts,
		private readonly SocialAdapterRegistry $registry,
		private readonly SocialBrokerGateway $gateway,
		private readonly BudgetService $budget,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Pull every published publication's numbers, and every account's follower
	 * count.
	 *
	 * One row failing never stops the rest: the loop records what it could and
	 * leaves the rest alone, because a pull that aborts on the first dead grant
	 * would leave a whole morning's report empty for one bad account.
	 *
	 * @return array{publications: int, accounts: int, failed: int} What the run did.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
	 */
	#[Override]
	public function pullAll(): array {
		$updated = 0;
		$failed = 0;

		foreach ($this->publications->findAll(filters: ['status' => SocialPublicationStore::PUBLISHED]) as $publication) {
			if ($this->pullOne(publication: $publication) === true) {
				$updated++;
				continue;
			}

			$failed++;
		}

		return [
			'publications' => $updated,
			'accounts' => $this->refreshFollowerCounts(),
			'failed' => $failed,
		];
	}//end pullAll()

	/**
	 * Read one publication's numbers back and store them.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 *
	 * @return bool True when fresh numbers were stored.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
	 */
	public function pullOne(array $publication): bool {
		$externalId = trim((string)($publication['externalId'] ?? ''));
		$accountId = (string)($publication['accountId'] ?? '');
		$account = $this->accounts->getAccount(accountId: $accountId);
		if ($externalId === '' || $account === null) {
			return false;
		}

		$read = $this->meteredReadFor(account: $account, externalId: $externalId);
		if ($read === null) {
			return false;
		}

		return $this->pullAndStore(publication: $publication, read: $read, account: $account);
	}//end pullOne()

	/**
	 * Read the numbers through the metered read and store them; a rejected read is recorded as a failed pull.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 * @param MeteredRead          $read        The metered read.
	 * @param array<string, mixed> $account     The account.
	 *
	 * @return bool True when fresh numbers were stored.
	 */
	private function pullAndStore(array $publication, MeteredRead $read, array $account): bool {
		$externalId = trim((string)($publication['externalId'] ?? ''));
		$result     = $this->read(read: $read, account: $account);
		if ($result->accepted === false) {
			return $this->rejectPull(result: $result, accountId: (string)($publication['accountId'] ?? ''));
		}

		return $this->storeMetrics(
			publication: $publication,
			reading: [
				'metrics' => $read->adapter->normaliseMetrics(payload: $result->body, externalId: $externalId),
				'rawMetrics' => $result->body,
				'cost' => $read->adapter->costPerRead(),
			]
		);
	}//end pullAndStore()

	/**
	 * The metered metrics read for a publication, or null when the network cannot report one.
	 *
	 * @param array<string, mixed> $account The social account.
	 * @param string $externalId The publication's external id.
	 *
	 * @return MeteredRead|null The read.
	 */
	private function meteredReadFor(array $account, string $externalId): MeteredRead|null {
		$adapter = $this->registry->forNetwork(network: (string)($account['network'] ?? ''));
		if ($adapter === null) {
			return null;
		}

		$call = $adapter->metricsCall(externalId: $externalId, account: $account);
		if ($call === null) {
			// This network reports nothing Pipelinq can reach. That is not a
			// failure and it does not clear the numbers already stored.
			return null;
		}

		return new MeteredRead(call: $call, adapter: $adapter);
	}//end meteredReadFor()

	/**
	 * Handle a refused pull: flag the account for relinking when asked; always false.
	 *
	 * The previous numbers are kept. An unreadable pull is not a drop
	 * to zero, which would read as a post that lost its engagement.
	 *
	 * @param SocialGatewayResult $result The refused result.
	 * @param string $accountId The account id.
	 *
	 * @return bool Always false.
	 */
	private function rejectPull(SocialGatewayResult $result, string $accountId): bool {
		if ($result->failureCode === SocialGatewayResult::RELINK_NEEDED) {
			$this->accounts->markRelinkNeeded(accountId: $accountId, reason: $result->failureReason);
		}

		return false;
	}//end rejectPull()

	/**
	 * Store the normalised and raw metrics and the read cost on the publication.
	 *
	 * @param array<string, mixed> $publication The publication.
	 * @param array{metrics: array<string, mixed>, rawMetrics: array<string, mixed>, cost: float} $reading Metrics, raw metrics, cost.
	 *
	 * @return bool True when the publication was saved.
	 */
	private function storeMetrics(array $publication, array $reading): bool {
		$publication['metrics'] = $reading['metrics'];
		$publication['rawMetrics'] = $reading['rawMetrics'];
		$publication['metricsAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$publication['cost'] = ((float)($publication['cost'] ?? 0) + $reading['cost']);

		return ($this->publications->save(publication: $publication) !== null);
	}//end storeMetrics()

	/**
	 * Refresh the follower count on every connected account that can report one.
	 *
	 * @return int How many accounts were updated.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
	 */
	public function refreshFollowerCounts(): int {
		$updated = 0;

		foreach ($this->accounts->activeAccounts() as $account) {
			$adapter = $this->registry->forNetwork(network: (string)($account['network'] ?? ''));
			$call = $adapter?->followersCall(account: $account);
			if ($adapter === null || $call === null) {
				continue;
			}

			$result = $this->read(read: new MeteredRead(call: $call, adapter: $adapter), account: $account);
			if ($result->accepted === false) {
				continue;
			}

			$this->accounts->recordFollowerCount(
				accountId: (string)($account['id'] ?? $account['uuid'] ?? ''),
				followers: $adapter->readFollowers(payload: $result->body),
			);
			$updated++;
		}

		return $updated;
	}//end refreshFollowerCounts()

	/**
	 * Publications ranked by engagement rate, highest first.
	 *
	 * The follower count comes off the account row the same pull recorded, so
	 * the page reads publications once and never walks them to fetch their
	 * accounts one at a time (pipelinq#1781).
	 *
	 * @param string $network A network to limit the ranking to, or an empty string for all.
	 * @param int $limit How many rows to return.
	 *
	 * @return array<int, array<string, mixed>> The ranked rows.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-posts-are-ranked-by-engagement-rate-per-network
	 */
	#[Override]
	public function ranking(string $network = '', int $limit = 50): array {
		$followers = [];
		foreach ($this->accounts->listAccounts()['data'] as $account) {
			$id = (string)($account['id'] ?? $account['uuid'] ?? '');
			$followers[$id] = (int)($account['followerCount'] ?? 0);
		}

		$rows = [];
		foreach ($this->publications->findAll() as $publication) {
			if ($network !== '' && (string)($publication['network'] ?? '') !== $network) {
				continue;
			}

			$rows[] = $this->rankRow(publication: $publication, followers: $followers);
		}

		usort(
			$rows,
			static function (array $left, array $right): int {
				// A row with no rate sorts last rather than being dropped: it
				// was published, it just has nothing to say yet.
				$leftRate = ($left['engagementRate'] ?? -1.0);
				$rightRate = ($right['engagementRate'] ?? -1.0);

				return ($rightRate <=> $leftRate);
			}
		);

		return array_slice($rows, 0, max(1, $limit));
	}//end ranking()

	/**
	 * Each network's publications of the last `$days` days, summed.
	 *
	 * One row per network that published in the period, most publications
	 * first: the count, the summed numbers, the follower count of the
	 * network's accounts and the interaction rate (likes, comments and shares
	 * over views, in percent to one decimal; null without views).
	 *
	 * @param int $days The period in days, ending now.
	 *
	 * @return array<int, array<string, mixed>> The per-network rows.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-social-performance-is-summed-per-network-for-a-period
	 */
	#[Override]
	public function networkTotals(int $days = 30): array {
		$since = (new DateTimeImmutable('-' . max(1, $days) . ' days'))->getTimestamp();

		$totals = new NetworkTotals(since: $since);
		foreach ($this->publications->findAll() as $publication) {
			$totals->add(publication: $publication);
		}

		$totals->addFollowers(accounts: $this->accounts->listAccounts()['data']);

		return $totals->rows();
	}//end networkTotals()

	/**
	 * One ranking row: the publication, its engagement and its rate.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 * @param array<string, int> $followers Follower counts by account id.
	 *
	 * @return array<string, mixed> The ranking row.
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-posts-are-ranked-by-engagement-rate-per-network
	 */
	public function rankRow(array $publication, array $followers): array {
		$metrics = $this->metricsOf(publication: $publication);
		$engagement = $this->engagementOf(metrics: $metrics);
		$audience = (int)($followers[(string)($publication['accountId'] ?? '')] ?? 0);

		$rate = $this->rateOf(engagement: $engagement, audience: $audience);

		return $this->identityOf(publication: $publication) + [
			'networkLabel' => NetworkTotals::labelOf(network: (string)($publication['network'] ?? '')),
			'metrics' => $metrics,
			'engagement' => $engagement,
			'followerCount' => $audience,
			'engagementRate' => $rate,
			'engagementPercent' => $this->percentOf(rate: $rate),
		];
	}//end rankRow()

	/**
	 * The metrics of a publication, empty when the row carries none that are an array.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 *
	 * @return array<string, mixed> The metrics.
	 */
	private function metricsOf(array $publication): array {
		$metrics = ($publication['metrics'] ?? []);
		if (is_array($metrics) === false) {
			return [];
		}

		return $metrics;
	}//end metricsOf()

	/**
	 * The fields that say which post a ranking row is about.
	 *
	 * @param array<string, mixed> $publication The publication row.
	 *
	 * @return array<string, string> The identity fields.
	 */
	private function identityOf(array $publication): array {
		return [
			'publicationId' => $this->publications->idOf(publication: $publication),
			'postId' => (string)($publication['postId'] ?? ''),
			'accountId' => (string)($publication['accountId'] ?? ''),
			'network' => (string)($publication['network'] ?? ''),
			'url' => (string)($publication['url'] ?? ''),
			'publishedAt' => (string)($publication['publishedAt'] ?? ''),
		];
	}//end identityOf()

	/**
	 * The engagement of one publication: likes, comments and shares.
	 *
	 * @param array<string, mixed> $metrics The publication's metrics.
	 *
	 * @return int The engagement.
	 */
	private function engagementOf(array $metrics): int {
		return (
			(int)($metrics['likes'] ?? 0)
			+ (int)($metrics['comments'] ?? 0)
			+ (int)($metrics['shares'] ?? 0)
		);
	}//end engagementOf()

	/**
	 * The engagement rate over an audience, or null when no followers are recorded.
	 *
	 * No followers recorded means no rate. Dividing anyway would produce an
	 * infinity that sorts to the top of every ranking it appears in.
	 *
	 * @param int $engagement The engagement.
	 * @param int $audience   The follower count.
	 *
	 * @return float|null The rate.
	 */
	private function rateOf(int $engagement, int $audience): ?float {
		if ($audience > 0) {
			return round(($engagement / $audience), 6);
		}

		return null;
	}//end rateOf()

	/**
	 * A rate as the percentage a table shows, or null when there is no rate.
	 *
	 * @param float|null $rate The engagement rate, a fraction.
	 *
	 * @return float|null The rate times 100, to two decimals.
	 */
	private function percentOf(?float $rate): ?float {
		if ($rate === null) {
			return null;
		}

		return round(($rate * 100.0), 2);
	}//end percentOf()

	/**
	 * Make one metered read through the broker.
	 *
	 * The spend budget is asked BEFORE the call for the network that charges to
	 * read, so an exhausted hard stop costs nothing at all rather than one more
	 * read than it should have.
	 *
	 * @param MeteredRead          $read    The request and the adapter, for its read cost.
	 * @param array<string, mixed> $account The account, for its credential and owner.
	 *
	 * @return SocialGatewayResult What came back.
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-to-x-stops-at-the-tenants-spend-budget
	 */
	private function read(MeteredRead $read, array $account): SocialGatewayResult {
		$adapter = $read->adapter;
		$cost = $adapter->costPerRead();
		$stop = $this->budgetStop(adapter: $adapter, cost: $cost);
		if ($stop !== null) {
			return $stop;
		}

		$result = $this->brokered(call: $read->call, account: $account);
		if ($cost > 0.0 && $result->accepted === true) {
			$this->budget->recordSend(
				tenantId: $this->getTenantId(),
				providerId: $adapter->network(),
				costEur: $cost,
			);
		}

		return $result;
	}//end read()

	/**
	 * The refusal when a charged read would pass the spend budget; null when it may go.
	 *
	 * @param SocialNetworkAdapter $adapter The adapter.
	 * @param float                $cost    What one read costs.
	 *
	 * @return SocialGatewayResult|null
	 */
	private function budgetStop(SocialNetworkAdapter $adapter, float $cost): ?SocialGatewayResult {
		if ($this->withinBudget(adapter: $adapter, cost: $cost) === true) {
			return null;
		}

		return SocialGatewayResult::failed(
			code: SocialGatewayResult::BUDGET_EXHAUSTED,
			reason: 'The spend budget for ' . $adapter->network() . ' is reached, so nothing was read.',
		);
	}//end budgetStop()

	/**
	 * Hand the read to the broker as the account's owner, when it has one.
	 *
	 * @param SocialAdapterCall    $call    The request.
	 * @param array<string, mixed> $account The account, for its credential and owner.
	 *
	 * @return SocialGatewayResult
	 */
	private function brokered(SocialAdapterCall $call, array $account): SocialGatewayResult {
		$owner = trim((string)($account['ownerUserId'] ?? ''));
		$acting = null;
		if ($owner !== '') {
			$acting = $owner;
		}

		return $this->gateway->request(
			credentialRef: (string)($account['credentialRef'] ?? ''),
			method: $call->method,
			path: $call->path,
			headers: $call->requestHeaders(),
			body: $call->body(),
			actingUserId: $acting,
		);
	}//end brokered()
}//end class
