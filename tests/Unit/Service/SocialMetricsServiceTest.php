<?php

/**
 * Unit tests for SocialMetricsService.
 *
 * The normalisation is asserted against each network's OWN payload shape,
 * because that is the thing that goes wrong quietly: Meta and LinkedIn
 * withdrew reach and impressions in June 2026, and a report reading those
 * names would simply have gone blank one morning. A number a network does not
 * report has to stay zero rather than be borrowed from an adjacent one.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/social-publishing/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\BudgetService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\Social\BlueskyAdapter;
use OCA\Pipelinq\Service\Social\BrokerCredentialReader;
use OCA\Pipelinq\Service\Social\FacebookPageAdapter;
use OCA\Pipelinq\Service\Social\LinkedInAdapter;
use OCA\Pipelinq\Service\Social\MastodonAdapter;
use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use OCA\Pipelinq\Service\Social\SocialAdapterRegistry;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublicationStore;
use OCA\Pipelinq\Service\Social\XAdapter;
use OCA\Pipelinq\Service\SocialAccountService;
use OCA\Pipelinq\Service\SocialMetricsService;
use OCA\Pipelinq\Tests\Unit\Service\Social\InMemoryObjectStore;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The daily pull, the normalisation and the engagement ranking.
 *
 * @spec openspec/changes/social-publishing/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The pull joins six
 *  collaborators, so its test constructs six doubles.
 */
class SocialMetricsServiceTest extends TestCase {
	/**
	 * The in-memory store.
	 *
	 * @var InMemoryObjectStore
	 */
	private InMemoryObjectStore $store;

	/**
	 * The publication rows.
	 *
	 * @var SocialPublicationStore
	 */
	private SocialPublicationStore $publications;

	/**
	 * The scripted gateway answers, keyed by the path that was called.
	 *
	 * @var array<string, SocialGatewayResult>
	 */
	private array $answers = [];

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryObjectStore(
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class),
			new RegisterResolverService(appConfig: $this->createMock(IAppConfig::class)),
		);
		$this->publications = new SocialPublicationStore($this->store);
	}

	/**
	 * A gateway that answers per path, and fails anything unscripted.
	 *
	 * @return SocialBrokerGateway The gateway.
	 */
	private function gateway(): SocialBrokerGateway {
		$answers = &$this->answers;

		return new class(
			$this->createMock(ContainerInterface::class),
			$this->createMock(LoggerInterface::class),
			$answers,
		) extends SocialBrokerGateway {
			/**
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface $logger The logger.
			 * @param array<string, SocialGatewayResult> $answers The scripted answers.
			 */
			public function __construct(
				ContainerInterface $container,
				LoggerInterface $logger,
				private array &$answers,
			) {
				parent::__construct(container: $container, logger: $logger);
			}

			/**
			 * @param string $credentialRef The credential.
			 * @param string $method The method.
			 * @param string $path The path.
			 * @param array<string, string> $headers The headers.
			 * @param string|null $body The body.
			 * @param string|null $actingUserId The acting user.
			 * @return SocialGatewayResult The scripted answer.
			 */
			public function request(
				string $credentialRef,
				string $method,
				string $path,
				array $headers = [],
				?string $body = null,
				?string $actingUserId = null,
			): SocialGatewayResult {
				foreach ($this->answers as $prefix => $answer) {
					if (str_starts_with($path, $prefix) === true) {
						return $answer;
					}
				}

				return SocialGatewayResult::failed(
					code: SocialGatewayResult::UNAVAILABLE,
					reason: 'unscripted path: ' . $path,
				);
			}
		};
	}

	/**
	 * The service under test, over real adapters so the normalisation asserted
	 * is the one that ships.
	 *
	 * @param SocialBrokerGateway|null $gateway The gateway to use.
	 *
	 * @return SocialMetricsService The service.
	 */
	private function service(?SocialBrokerGateway $gateway = null, ?BudgetService $budget = null): SocialMetricsService {
		$gateway = ($gateway ?? $this->gateway());

		$registry = $this->createMock(SocialAdapterRegistry::class);
		$registry->method('readiness')->willReturn([]);
		$registry->method('forNetwork')->willReturnCallback(
			static function (string $network) use ($gateway): ?SocialNetworkAdapter {
				return match ($network) {
					'mastodon' => new MastodonAdapter($gateway),
					'bluesky' => new BlueskyAdapter($gateway),
					'linkedin' => new LinkedInAdapter($gateway),
					'facebook' => new FacebookPageAdapter($gateway),
					'x' => new XAdapter($gateway),
					default => null,
				};
			}
		);

		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn(true);

		$accounts = new SocialAccountService(
			$this->store,
			$registry,
			$this->createMock(BrokerCredentialReader::class),
			$policy,
			$this->createMock(IGroupManager::class),
			$this->createMock(NotificationService::class),
		);

		if ($budget === null) {
			$budget = $this->createMock(BudgetService::class);
			$budget->method('canSend')->willReturn(true);
		}

		return new SocialMetricsService(
			$this->publications,
			$accounts,
			$registry,
			$gateway,
			$budget,
			$this->createMock(IAppConfig::class),
		);
	}

	/**
	 * Seed one account and one published publication on it.
	 *
	 * @param string $network The network.
	 * @param string $externalId The network's own id for the item.
	 *
	 * @return string The publication id.
	 */
	private function seedPublished(string $network, string $externalId): string {
		$accountId = 'acc-' . $network;
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: $accountId,
			payload: [
				'network' => $network,
				'kind' => 'organisation',
				'handle' => '@conduction',
				'ownerUserId' => 'ruben',
				'credentialRef' => 'cred-1',
				'externalAccountId' => 'did:plc:abc',
				'active' => true,
				'followerCount' => 1000,
			],
		);

		$row = $this->publications->open(postId: 'post-1', accountId: $accountId, network: $network);
		$row['status'] = SocialPublicationStore::PUBLISHED;
		$row['externalId'] = $externalId;
		$saved = $this->publications->save(publication: $row);

		return $this->publications->idOf(publication: $saved);
	}

	/**
	 * Each network's own payload reduces to the same five numbers, and a
	 * number a network does not report stays zero.
	 *
	 * @return void
	 */
	public function testEachNetworkPayloadNormalisesToTheSameFiveNumbers(): void {
		$mastodonId = $this->seedPublished(network: 'mastodon', externalId: '109');
		$linkedinId = $this->seedPublished(network: 'linkedin', externalId: 'urn:li:share:7');

		$this->answers = [
			'/api/v1/statuses/109' => SocialGatewayResult::succeeded(status: 200, body: [
				'favourites_count' => 12,
				'reblogs_count' => 4,
				'replies_count' => 3,
			]),
			'/rest/socialActions/' => SocialGatewayResult::succeeded(status: 200, body: [
				'likesSummary' => ['totalLikes' => 30],
				'commentsSummary' => ['totalFirstLevelComments' => 5],
			]),
			'/api/v1/accounts/verify_credentials' => SocialGatewayResult::succeeded(
				status: 200,
				body: ['followers_count' => 900],
			),
		];

		$service = $this->service();
		$service->pullOne(publication: $this->publications->find(publicationId: $mastodonId));
		$service->pullOne(publication: $this->publications->find(publicationId: $linkedinId));

		$mastodon = $this->publications->find(publicationId: $mastodonId);
		$this->assertSame(
			['views' => 0, 'likes' => 12, 'comments' => 3, 'shares' => 4, 'clicks' => 0],
			$mastodon['metrics'],
		);
		$this->assertNotSame('', $mastodon['metricsAt']);

		$linkedin = $this->publications->find(publicationId: $linkedinId);
		$this->assertSame(
			['views' => 0, 'likes' => 30, 'comments' => 5, 'shares' => 0, 'clicks' => 0],
			$linkedin['metrics'],
			'LinkedIn withdrew impressions, so views stays zero rather than borrowing another number',
		);
	}

	/**
	 * The provider's own payload is kept beside the normalised numbers, so a
	 * later normalisation can be recomputed without a second pull.
	 *
	 * @return void
	 */
	public function testTheRawPayloadIsKeptBesideTheNormalisedNumbers(): void {
		$publicationId = $this->seedPublished(network: 'mastodon', externalId: '109');
		$this->answers = [
			'/api/v1/statuses/109' => SocialGatewayResult::succeeded(status: 200, body: [
				'favourites_count' => 1,
				'something_new_mastodon_added' => 42,
			]),
		];

		$this->service()->pullOne(publication: $this->publications->find(publicationId: $publicationId));

		$stored = $this->publications->find(publicationId: $publicationId);
		$this->assertSame(42, $stored['rawMetrics']['something_new_mastodon_added']);
		$this->assertSame(1, $stored['metrics']['likes']);
	}

	/**
	 * One failing pull does not stop the rest, and the failing one KEEPS its
	 * previous numbers rather than dropping to zero.
	 *
	 * @return void
	 */
	public function testOneFailingPullDoesNotStopTheRest(): void {
		// The failing publication is seeded first: a pull that stopped at the first failure would never reach the good one.
		$badId = $this->seedPublished(network: 'linkedin', externalId: 'urn:li:share:7');
		$goodId = $this->seedPublished(network: 'mastodon', externalId: '109');

		$stale = $this->publications->find(publicationId: $badId);
		$stale['metrics'] = ['views' => 0, 'likes' => 7, 'comments' => 0, 'shares' => 0, 'clicks' => 0];
		$this->publications->save(publication: $stale);

		$this->answers = [
			'/api/v1/statuses/109' => SocialGatewayResult::succeeded(status: 200, body: ['favourites_count' => 12]),
			'/rest/socialActions/' => SocialGatewayResult::failed(
				code: SocialGatewayResult::RELINK_NEEDED,
				reason: 'The connection has ended.',
			),
			'/api/v1/accounts/verify_credentials' => SocialGatewayResult::succeeded(
				status: 200,
				body: ['followers_count' => 900],
			),
		];

		$summary = $this->service()->pullAll();

		$this->assertSame(1, $summary['publications']);
		$this->assertSame(1, $summary['failed']);
		$this->assertSame(12, $this->publications->find(publicationId: $goodId)['metrics']['likes']);
		$this->assertSame(
			7,
			$this->publications->find(publicationId: $badId)['metrics']['likes'],
			'an unreadable pull keeps the previous numbers rather than zeroing them',
		);
		$this->assertSame(
			SocialAccountService::STATUS_RELINK_NEEDED,
			$this->store->find(SocialAccountService::SCHEMA, 'acc-linkedin')['status'],
		);
	}

	/**
	 * Follower counts are refreshed per account.
	 *
	 * @return void
	 */
	public function testFollowerCountsAreRefreshedPerAccount(): void {
		$this->seedPublished(network: 'mastodon', externalId: '109');
		$this->answers = [
			'/api/v1/accounts/verify_credentials' => SocialGatewayResult::succeeded(
				status: 200,
				body: ['followers_count' => 1234],
			),
		];

		$this->assertSame(1, $this->service()->refreshFollowerCounts());

		$account = $this->store->find(SocialAccountService::SCHEMA, 'acc-mastodon');
		$this->assertSame(1234, $account['followerCount']);
		$this->assertNotSame('', $account['followerCountAt']);
	}

	/**
	 * A network whose allow-rules reach no follower endpoint reports nothing
	 * rather than a zero that would read as a measurement.
	 *
	 * @return void
	 */
	public function testANetworkWithNoFollowerEndpointIsSkipped(): void {
		$this->seedPublished(network: 'facebook', externalId: '1_2');

		$this->assertSame(0, $this->service()->refreshFollowerCounts());
		$this->assertNull(
			(new FacebookPageAdapter($this->gateway()))->followersCall(account: ['externalAccountId' => 'p1']),
		);
	}

	/**
	 * The ranking is engagement over followers, not raw counts: 30 on 1,000
	 * outranks 40 on 4,000.
	 *
	 * @return void
	 */
	public function testTheRankingUsesEngagementRateNotRawCounts(): void {
		$small = $this->rankRow(accountId: 'acc-small', followers: 1000, likes: 30);
		$large = $this->rankRow(accountId: 'acc-large', followers: 4000, likes: 40);

		$this->assertGreaterThan($large['engagementRate'], $small['engagementRate']);
	}

	/**
	 * An account with no followers recorded shows no rate, and never an
	 * infinity that would sort to the top of every ranking it appears in.
	 *
	 * @return void
	 */
	public function testAnAccountWithNoFollowersYieldsNoRate(): void {
		$row = $this->rankRow(accountId: 'acc-none', followers: 0, likes: 5);

		$this->assertNull($row['engagementRate']);
		$this->assertSame(5, $row['engagement']);
	}

	/**
	 * Likes, comments and shares all count towards the engagement, and the rate is rounded to six decimals.
	 *
	 * @return void
	 */
	public function testEngagementSumsLikesCommentsAndSharesAndTheRateRoundsToSixDecimals(): void {
		$row = $this->service()->rankRow(
			publication: ['accountId' => 'acc-1', 'metrics' => ['likes' => 1, 'comments' => 2, 'shares' => 4]],
			followers: ['acc-1' => 3],
		);

		$this->assertSame(7, $row['engagement']);
		$this->assertSame(2.333333, $row['engagementRate']);
	}

	/**
	 * A ranking row carries the network's name and the rate as a percentage,
	 * so the manifest table shows both without arithmetic in the browser.
	 *
	 * @return void
	 */
	public function testRankRowCarriesTheNetworkLabelAndTheRateAsAPercentage(): void {
		$row = $this->service()->rankRow(
			publication: ['accountId' => 'acc-1', 'network' => 'linkedin', 'metrics' => ['likes' => 1, 'comments' => 2, 'shares' => 4]],
			followers: ['acc-1' => 3],
		);

		$this->assertSame('LinkedIn', $row['networkLabel']);
		$this->assertSame(233.33, $row['engagementPercent']);
	}

	/**
	 * With no followers recorded there is no percentage either, and an
	 * unknown network is shown by its key with a capital.
	 *
	 * @return void
	 */
	public function testRankRowWithoutFollowersHasNoPercentageAndAnUnknownNetworkKeepsItsKey(): void {
		$row = $this->service()->rankRow(
			publication: ['accountId' => 'acc-1', 'network' => 'pixelfed', 'metrics' => ['likes' => 5]],
			followers: [],
		);

		$this->assertSame('Pixelfed', $row['networkLabel']);
		$this->assertNull($row['engagementPercent']);
	}

	/**
	 * A publication with no numbers yet sorts LAST rather than disappearing:
	 * it was published, it just has nothing to say.
	 *
	 * @return void
	 */
	public function testAPublicationWithNoNumbersSortsLastRatherThanVanishing(): void {
		$this->seedPublished(network: 'mastodon', externalId: '109');
		$measured = $this->publications->forPost(postId: 'post-1')[0];
		$measured['metrics'] = ['views' => 0, 'likes' => 50, 'comments' => 0, 'shares' => 0, 'clicks' => 0];
		$this->publications->save(publication: $measured);

		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-quiet',
			payload: ['network' => 'mastodon', 'active' => true, 'followerCount' => 100],
		);
		$this->publications->open(postId: 'post-2', accountId: 'acc-quiet', network: 'mastodon');

		$ranking = $this->service()->ranking();

		$this->assertCount(2, $ranking);
		$this->assertSame('acc-mastodon', $ranking[0]['accountId']);
		$this->assertSame('acc-quiet', $ranking[1]['accountId']);
	}

	/**
	 * The per-network totals add up each network's publications in the
	 * period, carry the followers of its accounts, and leave older
	 * publications and unpublished ones out.
	 *
	 * @return void
	 */
	public function testNetworkTotalsAddUpThePeriodPerNetwork(): void {
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-mastodon',
			payload: ['network' => 'mastodon', 'active' => true, 'followerCount' => 2140],
		);
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-instagram',
			payload: ['network' => 'instagram', 'active' => false, 'status' => 'not_configured'],
		);
		$recent = (new \DateTimeImmutable('-3 days'))->format(DATE_ATOM);
		$old = (new \DateTimeImmutable('-45 days'))->format(DATE_ATOM);
		$this->publish(postId: 'post-1', publishedAt: $recent, metrics: ['views' => 6000, 'likes' => 250, 'comments' => 20, 'shares' => 60]);
		$this->publish(postId: 'post-2', publishedAt: $recent, metrics: ['views' => 3820, 'likes' => 162, 'comments' => 18, 'shares' => 36]);
		$this->publish(postId: 'post-3', publishedAt: $old, metrics: ['views' => 999, 'likes' => 99, 'comments' => 0, 'shares' => 0]);
		$this->publications->open(postId: 'post-4', accountId: 'acc-mastodon', network: 'mastodon');

		$rows = $this->service()->networkTotals(days: 30);

		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertSame(
			expected: [
				'network' => 'mastodon',
				'label' => 'Mastodon',
				'published' => 2,
				'views' => 9820,
				'likes' => 412,
				'comments' => 38,
				'shares' => 96,
				'followers' => 2140,
				'engagementPercent' => 5.6,
			],
			actual: $rows[0],
		);
	}

	/**
	 * A network whose publications report no views shows no rate.
	 *
	 * @return void
	 */
	public function testNetworkTotalsShowNoRateWithoutViews(): void {
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-mastodon',
			payload: ['network' => 'mastodon', 'active' => true, 'followerCount' => 10],
		);
		$this->publish(postId: 'post-1', publishedAt: (new \DateTimeImmutable('-1 day'))->format(DATE_ATOM), metrics: ['likes' => 4]);

		$rows = $this->service()->networkTotals(days: 30);

		$this->assertNull(actual: $rows[0]['engagementPercent']);
		$this->assertSame(expected: 4, actual: $rows[0]['likes']);
	}

	/**
	 * Record one published Mastodon publication with its numbers.
	 *
	 * @param string $postId The post.
	 * @param string $publishedAt When it went out.
	 * @param array<string, int> $metrics Its normalised numbers.
	 *
	 * @return void
	 */
	private function publish(string $postId, string $publishedAt, array $metrics): void {
		$row = $this->publications->open(postId: $postId, accountId: 'acc-mastodon', network: 'mastodon');
		$row['status'] = SocialPublicationStore::PUBLISHED;
		$row['publishedAt'] = $publishedAt;
		$row['metrics'] = $metrics;
		$this->publications->save(publication: $row);
	}

	/**
	 * One ranking row for a made-up publication and follower count.
	 *
	 * @param string $accountId The account.
	 * @param int $followers Its followers.
	 * @param int $likes The likes on the publication.
	 *
	 * @return array<string, mixed> The ranking row.
	 */
	private function rankRow(string $accountId, int $followers, int $likes): array {
		return $this->service()->rankRow(
			publication: [
				'id' => 'pub-' . $accountId,
				'accountId' => $accountId,
				'network' => 'mastodon',
				'metrics' => ['views' => 0, 'likes' => $likes, 'comments' => 0, 'shares' => 0, 'clicks' => 0],
			],
			followers: [$accountId => $followers],
		);
	}

	/**
	 * A charged read asks the spend budget first: refused, nothing is read and
	 * nothing is charged; allowed, the accepted read is charged once.
	 *
	 * @return void
	 */
	public function testAChargedReadAsksTheBudgetFirstAndChargesOnce(): void {
		$id = $this->seedPublished(network: 'x', externalId: 't-1');
		$this->answers = ['/2/tweets/t-1' => SocialGatewayResult::succeeded(status: 200, body: ['data' => ['public_metrics' => ['like_count' => 2]]])];

		$refusing = $this->createMock(BudgetService::class);
		$refusing->expects($this->once())->method('canSend')->with('default', 'x', XAdapter::COST_PER_READ_EUR)->willReturn(false);
		$refusing->expects($this->never())->method('recordSend');
		$this->assertFalse($this->service(budget: $refusing)->pullOne(publication: $this->publications->find(publicationId: $id)));

		$allowing = $this->createMock(BudgetService::class);
		$allowing->method('canSend')->willReturn(true);
		$allowing->expects($this->once())->method('recordSend')->with('default', 'x', XAdapter::COST_PER_READ_EUR);
		$this->assertTrue($this->service(budget: $allowing)->pullOne(publication: $this->publications->find(publicationId: $id)));
	}//end testAChargedReadAsksTheBudgetFirstAndChargesOnce()
	/**
	 * A pull is refused without an external id, on a network with no adapter,
	 * and on an account the adapter can read nothing for; nothing is stored.
	 *
	 * @return void
	 */
	public function testAPullWithNothingToReadReportsNoUpdate(): void {
		$service = $this->service();
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-odd',
			payload: ['network' => 'myspace', 'active' => true],
		);
		$this->store->seed(
			schemaSlug: SocialAccountService::SCHEMA,
			id: 'acc-bsky',
			payload: ['network' => 'bluesky', 'active' => true, 'externalAccountId' => ''],
		);

		$this->assertFalse($service->pullOne(publication: ['externalId' => '  ', 'accountId' => 'acc-odd']));
		$this->assertFalse($service->pullOne(publication: ['externalId' => 'e-1', 'accountId' => 'acc-odd']));
		$this->assertFalse($service->pullOne(publication: ['externalId' => 'e-1', 'accountId' => 'acc-bsky']));
	}

	/**
	 * The ranking limited to one network leaves the others out.
	 *
	 * @return void
	 */
	public function testTheRankingFiltersByNetwork(): void {
		$this->seedPublished(network: 'mastodon', externalId: '109');

		$this->assertSame([], $this->service()->ranking(network: 'linkedin'));
		$this->assertCount(1, $this->service()->ranking(network: 'mastodon'));
	}

	/**
	 * Metrics that are not an array count as none.
	 *
	 * @return void
	 */
	public function testNonArrayMetricsCountAsNone(): void {
		$row = $this->service()->rankRow(
			publication: ['accountId' => 'acc-1', 'metrics' => 'garbage'],
			followers: ['acc-1' => 100],
		);

		$this->assertSame([], $row['metrics']);
		$this->assertSame(0, $row['engagement']);
		$this->assertSame(0.0, $row['engagementRate']);
	}
}//end class
