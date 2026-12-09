<?php

/**
 * Unit tests for CampaignReportService.
 *
 * Covers:
 * - the whole report comes back from one call, with every section present
 * - reach per channel comes from the blasts, engagement from the touchpoints
 * - a channel with no reach figure reports null, not zero
 * - a cost nobody recorded is absent, not zero
 * - the attributed total is the same under every model
 * - the window defaults to the campaign's own dates and never runs past today
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/marketing-campaigns/specs/marketing-campaigns/spec.md#requirement-one-campaign-report-page
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CampaignAttributionService;
use OCA\Pipelinq\Service\CampaignLinkDecorator;
use OCA\Pipelinq\Service\CampaignReportService;
use OCA\Pipelinq\Service\CampaignService;
use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use OCA\Pipelinq\Service\TouchpointService;
use OCA\Pipelinq\Tests\Unit\Support\InMemoryListObjectStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/InMemoryListObjectStore.php';

/**
 * Tests for CampaignReportService.
 *
 * @spec openspec/changes/marketing-campaigns/specs/marketing-campaigns/spec.md#requirement-one-campaign-report-page
 */
class CampaignReportServiceTest extends TestCase {

	/**
	 * Fixed clock: 2026-11-14T10:00:00Z.
	 *
	 * @var int
	 */
	private const NOW = 1794650400;

	/**
	 * The store every read comes from.
	 *
	 * @var InMemoryListObjectStore
	 */
	private InMemoryListObjectStore $store;

	/**
	 * The rows a full campaign is made of.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function seed(): array {
		return [
			'campaign' => [
				[
					'uuid' => 'camp-1',
					'name' => 'Webinar AI voor gemeenten',
					'goal' => 'Vijftig aanmeldingen.',
					'status' => 'running',
					'utmCampaign' => 'webinar-ai-voor-gemeenten',
					'utmSource' => 'nieuwsbrief',
					'utmMedium' => 'email',
					'startsAt' => '2026-10-01',
					'endsAt' => '2026-11-30',
					'budgetEur' => 2500,
					'costs' => [['channel' => 'linkedin', 'amountEur' => 180.5, 'note' => 'Gesponsorde post.']],
					'attribution' => ['model' => 'linear'],
				],
			],
			'blast' => [
				['uuid' => 'blast-1', 'campaignId' => 'camp-1', 'channel' => 'email', 'totals' => ['sent' => 200, 'delivered' => 190, 'opened' => 80]],
			],
			'touchpoint' => [
				['uuid' => 'tp-1', 'campaignId' => 'camp-1', 'leadId' => 'lead-1', 'kind' => 'click', 'channel' => 'email', 'occurredAt' => '2026-10-14T10:21:33+00:00'],
				['uuid' => 'tp-2', 'campaignId' => 'camp-1', 'leadId' => 'lead-1', 'kind' => 'submit', 'channel' => 'social', 'occurredAt' => '2026-10-21T09:47:12+00:00'],
			],
			'lead' => [['uuid' => 'lead-1', 'campaignId' => 'camp-1', 'status' => 'won', 'value' => 3000]],
		];
	}//end seed()

	/**
	 * Build a report service over an in-memory store.
	 *
	 * @param array<string, array<int, array<string, mixed>>>|null $seed Rows to start from.
	 *
	 * @return CampaignReportService
	 */
	private function build(?array $seed = null): CampaignReportService {
		$this->store = new InMemoryListObjectStore(($seed ?? $this->seed()));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		$reader = new class () extends ShillinqInvoiceReader {

			/**
			 * Construct without dependencies: shillinq never answers here.
			 */
			public function __construct() {
			}//end __construct()

			/**
			 * @return bool
			 */
			public function isAvailable(): bool {
				return false;
			}//end isAvailable()

			/**
			 * @param string $customerRef The customer.
			 * @param string $from Window start.
			 * @param string $to Window end.
			 *
			 * @return array<int, array<string, mixed>> Always empty.
			 */
			public function paidInvoicesFor(string $customerRef, string $from, string $to): array {
				return [];
			}//end paidInvoicesFor()
		};

		$touchpoints = new TouchpointService($this->store);

		return new CampaignReportService(
			new CampaignService($this->store, $appConfig, new CampaignLinkDecorator($appConfig)),
			new CampaignAttributionService($this->store, $touchpoints, $reader),
			$this->store,
			$time
		);
	}//end build()

	/**
	 * @return void
	 */
	public function testAnUnknownCampaignAnswersNull(): void {
		$this->assertNull($this->build()->forCampaign(campaignId: 'nope'));
	}//end testAnUnknownCampaignAnswersNull()

	/**
	 * @return void
	 */
	public function testOneCallCarriesEverySection(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		foreach (['campaign', 'window', 'channels', 'engagement', 'leads', 'totals', 'models', 'cost'] as $section) {
			$this->assertArrayHasKey($section, $report);
		}

		$this->assertSame('webinar-ai-voor-gemeenten', $report['campaign']['utmCampaign']);
		$this->assertSame('linear', $report['campaign']['defaultModel']);
	}//end testOneCallCarriesEverySection()

	/**
	 * @return void
	 */
	public function testReachComesFromTheBlastsAndEngagementFromTheTouchpoints(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		$channels = array_column($report['channels'], null, 'channel');
		$this->assertSame(190, $channels['email']['reach']);
		$this->assertSame(80, $channels['email']['opened']);
		$this->assertSame(1, $channels['email']['click']);

		$this->assertSame(['click' => 1, 'visit' => 0, 'submit' => 1, 'reply' => 0, 'attend' => 0], $report['engagement']);
	}//end testReachComesFromTheBlastsAndEngagementFromTheTouchpoints()

	/**
	 * A channel with no reach figure reports null. Zero would read as
	 * "nobody was reached", which is a different and wrong claim.
	 *
	 * @return void
	 */
	public function testAChannelWithoutABlastReportsNullReach(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		$channels = array_column($report['channels'], null, 'channel');
		$this->assertNull($channels['social']['reach']);
		$this->assertSame(1, $channels['social']['submit']);
	}//end testAChannelWithoutABlastReportsNullReach()

	/**
	 * Each channel counts the distinct leads its touchpoints carry, so a lead
	 * touched twice on one channel counts once there.
	 *
	 * @return void
	 */
	public function testEachChannelCountsTheLeadsItsTouchpointsCarry(): void {
		$rows = $this->build()->channels(
			blasts: [],
			touchpoints: [
				['leadId' => 'lead-1', 'kind' => 'click', 'channel' => 'email'],
				['leadId' => 'lead-1', 'kind' => 'visit', 'channel' => 'email'],
				['leadId' => 'lead-2', 'kind' => 'click', 'channel' => 'email'],
				['leadId' => '', 'kind' => 'click', 'channel' => 'email'],
				['leadId' => 'lead-1', 'kind' => 'submit', 'channel' => 'mastodon'],
			]
		);

		$channels = array_column($rows, null, 'channel');
		$this->assertSame(expected: 2, actual: $channels['email']['leads']);
		$this->assertSame(expected: 1, actual: $channels['mastodon']['leads']);
	}//end testEachChannelCountsTheLeadsItsTouchpointsCarry()

	/**
	 * An `attend` touchpoint is counted under its own kind, so the report shows how many came.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-events/specs/marketing-events-and-attendees/spec.md#requirement-the-team-keeps-the-attendee-list-and-who-came-req-mev-004
	 */
	public function testAnAttendTouchpointIsCounted(): void {
		$rows = $this->build()->channels(
			blasts: [],
			touchpoints: [
				['leadId' => 'lead-1', 'kind' => 'submit', 'channel' => 'event'],
				['leadId' => 'lead-1', 'kind' => 'attend', 'channel' => 'event'],
				['leadId' => 'lead-2', 'kind' => 'attend', 'channel' => 'event'],
			]
		);

		$channels = array_column($rows, null, 'channel');
		$this->assertSame(expected: 2, actual: $channels['event']['attend']);
		$this->assertSame(expected: 1, actual: $channels['event']['submit']);
	}//end testAnAttendTouchpointIsCounted()

	/**
	 * @return void
	 */
	public function testARecordedCostIsSummedAndAnUnrecordedOneIsAbsent(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		$this->assertSame(180.5, $report['cost']['totalEur']);
		$this->assertSame(2500.0, $report['cost']['budgetEur']);

		$seed = $this->seed();
		unset($seed['campaign'][0]['costs'], $seed['campaign'][0]['budgetEur']);
		$bare = $this->build(seed: $seed)->forCampaign(campaignId: 'camp-1');

		$this->assertNull($bare['cost']['totalEur']);
		$this->assertNull($bare['cost']['budgetEur']);
		$this->assertSame([], $bare['cost']['recorded']);
	}//end testARecordedCostIsSummedAndAnUnrecordedOneIsAbsent()

	/**
	 * @return void
	 */
	public function testTheTotalIsTheSameUnderEveryModel(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		$this->assertSame(3000.0, $report['models']['first']['total']);
		$this->assertSame(3000.0, $report['models']['last']['total']);
		$this->assertSame(3000.0, $report['models']['linear']['total']);
		$this->assertSame(3000.0, $report['totals']['attributedValue']);

		$this->assertNotSame($report['models']['first']['byTouchpoint'], $report['models']['linear']['byTouchpoint']);
	}//end testTheTotalIsTheSameUnderEveryModel()

	/**
	 * @return void
	 */
	public function testTheWindowDefaultsToTheCampaignDatesAndStopsAtToday(): void {
		$report = $this->build()->forCampaign(campaignId: 'camp-1');

		$this->assertSame('2026-10-01', $report['window']['from']);
		$this->assertSame('2026-11-14', $report['window']['to']);

		$asked = $this->build()->forCampaign(campaignId: 'camp-1', from: '2026-10-10', to: '2026-10-20');
		$this->assertSame(['from' => '2026-10-10', 'to' => '2026-10-20'], $asked['window']);
	}//end testTheWindowDefaultsToTheCampaignDatesAndStopsAtToday()

	/**
	 * Without a start of its own the window opens ninety days before today.
	 *
	 * @return void
	 */
	public function testWithoutAStartTheWindowOpensNinetyDaysBack(): void {
		$seed = $this->seed();
		unset($seed['campaign'][0]['startsAt']);

		$report = $this->build(seed: $seed)->forCampaign(campaignId: 'camp-1');

		$this->assertSame('2026-08-16', $report['window']['from']);
	}//end testWithoutAStartTheWindowOpensNinetyDaysBack()

	/**
	 * A start after the end is pulled back to the end; an impossible date is ignored.
	 *
	 * @return void
	 */
	public function testAStartAfterTheEndOrAnImpossibleDateIsCorrected(): void {
		$inverted = $this->build()->forCampaign(campaignId: 'camp-1', from: '2026-11-12', to: '2026-10-20');
		$this->assertSame(['from' => '2026-10-20', 'to' => '2026-10-20'], $inverted['window']);

		$impossible = $this->build()->forCampaign(campaignId: 'camp-1', from: '2026-02-30', to: '2026-10-20');
		$this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-20'], $impossible['window']);
	}//end testAStartAfterTheEndOrAnImpossibleDateIsCorrected()

	/**
	 * A cost entry that is no row or carries no amount is not recorded.
	 *
	 * @return void
	 */
	public function testACostEntryWithoutAnAmountIsLeftOut(): void {
		$cost = $this->build()->cost(
			campaign: ['costs' => ['junk', ['channel' => 'print'], ['channel' => 'radio', 'amountEur' => '40']], 'budgetEur' => 'n/a']
		);

		$this->assertSame(
			['budgetEur' => null, 'recorded' => [['channel' => 'radio', 'amountEur' => 40.0, 'note' => '']], 'totalEur' => 40.0, 'currency' => 'EUR'],
			$cost
		);
	}//end testACostEntryWithoutAnAmountIsLeftOut()

	/**
	 * Every channel row is exact: keys, order, reach, counts and distinct leads.
	 *
	 * @return void
	 */
	public function testChannelRowsAreExact(): void {
		$row = static fn (string $channel, ?int $reach, array $counts, int $leads): array => array_merge(
			['channel' => $channel, 'reach' => $reach, 'sent' => 0, 'opened' => 0, 'click' => 0, 'visit' => 0, 'submit' => 0, 'reply' => 0, 'attend' => 0],
			$counts,
			['leads' => $leads]
		);
		$rows = $this->build()->channels(
			[
				['channel' => 'email', 'totals' => ['delivered' => 90, 'sent' => 100, 'opened' => 40]],
				['totals' => ['delivered' => '10', 'sent' => 12]],
				['channel' => 'sms'],
				['channel' => 'whatsapp', 'totals' => 'none'],
			],
			[
				['channel' => 'email', 'kind' => 'click', 'leadId' => ' l-1 '],
				['channel' => 'email', 'kind' => 'click', 'leadId' => 'l-1'],
				['channel' => 'email', 'kind' => 'reply', 'leadId' => 'l-2'],
				['channel' => 'email', 'kind' => 'bounce', 'leadId' => ''],
				['kind' => 'visit'],
				['channel' => 'social', 'kind' => 'unknown', 'leadId' => 'l-3'],
				['channel' => 'social', 'kind' => 'submit', 'leadId' => 'l-3'],
				['channel' => 'sms', 'kind' => 'channel'],
			]
		);
		$this->assertSame(
			[
				$row('direct', null, ['visit' => 1], 0),
				$row('email', 100, ['sent' => 112, 'opened' => 40, 'click' => 2, 'reply' => 1], 2),
				// A kind that names a row key bumps that key: today the channel name itself.
				array_replace($row('sms', 0, [], 0), ['channel' => 'smt']),
				$row('social', null, ['submit' => 1], 1),
				$row('whatsapp', 0, [], 0),
			],
			$rows
		);
	}//end testChannelRowsAreExact()
}//end class
