<?php

/**
 * Coverage tests for SocialAccountService: account creation, the refusal and
 * not-found paths, follower / messaging-status bookkeeping and status sync.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Marketing\ListObjectStore;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\Social\BrokerCredentialReader;
use OCA\Pipelinq\Service\Social\SocialAdapterRegistry;
use OCA\Pipelinq\Service\Social\SocialBrokerGateway;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\SocialAccountService;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * Branch coverage for SocialAccountService.
 */
#[CoversClass(\OCA\Pipelinq\Service\SocialAccountService::class)]
#[CoversTrait(\OCA\Pipelinq\Service\Support\ClientWritableFields::class)]
class SocialAccountServiceCoverageTest extends TestCase {

	/** @var ListObjectStore&MockObject */
	private ListObjectStore $store;

	/** @var SocialAdapterRegistry&MockObject */
	private SocialAdapterRegistry $registry;

	/** @var BrokerCredentialReader&MockObject */
	private BrokerCredentialReader $credentials;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groups;

	/** @var array<string, array<string, mixed>> */
	private array $rows = [];

	/** @var array<int, array{payload: array<string, mixed>, id: ?string}> */
	private array $saves = [];

	private bool $saveFails = false;

	private SocialAccountService $service;

	protected function setUp(): void {
		$this->store = $this->createMock(ListObjectStore::class);
		$this->store->method('schemaSlug')->willReturn('socialAccount');
		$this->store->method('find')->willReturnCallback(fn (string $s, string $id): ?array => ($this->rows[$id] ?? null));
		$this->store->method('findAll')->willReturnCallback(fn (): array => array_values($this->rows));
		$this->store->method('save')->willReturnCallback(
			function (string $schemaSlug, array $payload, ?string $id = null): ?array {
				$this->saves[] = ['payload' => $payload, 'id' => $id];
				if ($this->saveFails === true) {
					return null;
				}

				return $payload + ['id' => ($id ?? 'new-id')];
			}
		);

		$this->registry = $this->createMock(SocialAdapterRegistry::class);
		$this->registry->method('forNetwork')->willReturnCallback(
			fn (string $network): ?SocialNetworkAdapter => (in_array($network, ['mastodon', 'threads'], true) ? $this->createMock(SocialNetworkAdapter::class) : null)
		);
		$this->registry->method('readinessFor')->willReturnCallback(
			static fn (string $network): array => ($network === 'threads'
				? ['state' => SocialBrokerGateway::NOT_CONFIGURED, 'reason' => 'No app filed.']
				: ['state' => SocialBrokerGateway::READY, 'reason' => ''])
		);
		$this->registry->method('providerFor')->willReturnArgument(0);

		$this->credentials = $this->createMock(BrokerCredentialReader::class);
		$this->groups      = $this->createMock(IGroupManager::class);

		$this->service = new SocialAccountService(
			$this->store,
			$this->registry,
			$this->credentials,
			$this->createMock(ObjectOwnerAccessPolicy::class),
			$this->groups,
			$this->createMock(NotificationService::class),
		);
	}

	private function seed(string $id, array $row): void {
		$this->rows[$id] = $row + ['network' => 'mastodon', 'kind' => 'person', 'ownerUserId' => 'ruben'];
	}

	public function testListAccountsReturnsRowsAndReadiness(): void {
		$this->seed('a', []);
		$this->registry->method('readiness')->willReturn(['mastodon' => ['state' => 'ready']]);

		$this->assertSame(
			['data' => [$this->rows['a']], 'readiness' => ['mastodon' => ['state' => 'ready']]],
			$this->service->listAccounts()
		);
	}

	public function testActiveAccountsSkipsInactiveRows(): void {
		$this->seed('a', ['active' => true]);
		$this->seed('b', ['active' => false]);
		$this->seed('c', []);

		$ids = array_map(static fn (array $r): string => $r['ownerUserId'] . ':' . (($r['active'] ?? null) === false ? 'off' : 'on'), $this->service->activeAccounts());
		$this->assertCount(2, $ids);
		$this->assertNotContains('ruben:off', $ids);
	}

	public function testMayActOnRefusesABlankUid(): void {
		$this->assertFalse($this->service->mayActOn('  ', ['kind' => 'person', 'ownerUserId' => '']));
	}

	public function testCreateRefusesAnUnknownNetwork(): void {
		$this->assertSame(
			['error' => 'Pick a network Pipelinq can publish to.'],
			$this->service->createAccount(['network' => 'myspace', 'handle' => '@x'], 'ruben')
		);
		$this->assertSame([], $this->saves);
	}

	public function testCreateRefusesABlankHandle(): void {
		$this->assertSame(
			['error' => 'An account needs the handle its own network shows.'],
			$this->service->createAccount(['network' => ' mastodon ', 'handle' => '  '], 'ruben')
		);
		$this->assertSame([], $this->saves);
	}

	public function testCreateKeepsOnlyClientFieldsAndStartsPending(): void {
		$result = $this->service->createAccount(
			[
				'network'       => 'mastodon',
				'handle'        => '@me@mastodon.nl',
				'kind'          => 'person',
				'credentialRef' => 'smuggled',
				'status'        => 'active',
				'ownerUserId'   => 'mallory',
			],
			'ruben'
		);

		$saved = $result['account'];
		$this->assertSame('mastodon', $saved['network']);
		$this->assertSame('@me@mastodon.nl', $saved['handle']);
		$this->assertSame('ruben', $saved['ownerUserId']);
		$this->assertSame('', $saved['credentialRef']);
		$this->assertTrue($saved['active']);
		$this->assertSame(0, $saved['followerCount']);
		$this->assertSame(SocialAccountService::STATUS_PENDING, $saved['status']);
		$this->assertSame('', $saved['statusReason']);
		$this->assertNull($this->saves[0]['id']);
	}

	public function testCreateOnAnUnfiledNetworkRecordsNotConfigured(): void {
		$result = $this->service->createAccount(['network' => 'threads', 'handle' => '@me'], 'ruben');

		$this->assertSame(SocialAccountService::STATUS_NOT_CONFIGURED, $result['account']['status']);
		$this->assertSame('No app filed.', $result['account']['statusReason']);
	}

	public function testCreateReportsAFailedSave(): void {
		$this->saveFails = true;
		$this->assertSame(
			['error' => 'The account could not be saved.'],
			$this->service->createAccount(['network' => 'mastodon', 'handle' => '@me'], 'ruben')
		);
	}

	public function testAttachRefusesWhenNoCredentialIsFound(): void {
		$this->seed('acc', []);
		$this->credentials->expects($this->once())->method('findLatest')->with('mastodon', 'ruben')->willReturn(null);

		$this->assertSame(
			['error' => 'No connection was found for this account. Start the connection again.'],
			$this->service->attachCredential('acc', 'ruben', [])
		);
	}

	public function testAttachReportsAFailedSaveAndCopiesScopes(): void {
		$this->seed('acc', []);
		$this->credentials->method('read')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['cred-1'], array_slice($args, 0, count(['cred-1']))) ?? 
			['id' => 'cred-1', 'owner' => 'ruben', 'scopes' => ['read', 7]]
		));
		$this->saveFails = true;

		$this->assertSame(
			['error' => 'The connection could not be saved.'],
			$this->service->attachCredential('acc', 'ruben', ['credentialRef' => 'cred-1'])
		);
		$this->assertSame(['read', '7'], $this->saves[0]['payload']['scopes']);
		$this->assertSame('cred-1', $this->saves[0]['payload']['credentialRef']);
	}

	public function testRevokeRefusesAMissingAccount(): void {
		$this->assertSame(['error' => 'That account does not exist.'], $this->service->revoke('nope', 'ruben'));
	}

	public function testRevokeReportsAFailedSave(): void {
		$this->seed('acc', []);
		$this->saveFails = true;
		$this->assertSame(['error' => 'The connection could not be revoked.'], $this->service->revoke('acc', 'ruben'));
	}

	public function testRecordFollowerCountIgnoresAMissingAccount(): void {
		$this->service->recordFollowerCount('nope', 10);
		$this->assertSame([], $this->saves);
	}

	public function testRecordFollowerCountClampsNegatives(): void {
		$this->seed('acc', []);
		$this->service->recordFollowerCount('acc', -5);
		$this->assertSame(0, $this->saves[0]['payload']['followerCount']);
		$this->assertMatchesRegularExpression('/Z$/', $this->saves[0]['payload']['followerCountAt']);
	}

	public function testRecordMessagingStatusIgnoresAMissingAccount(): void {
		$this->service->recordMessagingStatus('nope', 'ok', '');
		$this->assertSame([], $this->saves);
	}

	public function testRecordMessagingStatusSkipsAnUnchangedStatus(): void {
		$this->seed('acc', ['messagingStatus' => 'blocked', 'messagingStatusReason' => 'No scope.']);
		$this->service->recordMessagingStatus('acc', 'blocked', 'No scope.');
		$this->assertSame([], $this->saves);
	}

	public function testRecordMessagingStatusSavesAChange(): void {
		$this->seed('acc', ['messagingStatus' => 'blocked', 'messagingStatusReason' => 'No scope.']);
		$this->service->recordMessagingStatus('acc', 'blocked', 'Rate limited.');

		$this->assertCount(1, $this->saves);
		$this->assertSame('acc', $this->saves[0]['id']);
		$this->assertSame('blocked', $this->saves[0]['payload']['messagingStatus']);
		$this->assertSame('Rate limited.', $this->saves[0]['payload']['messagingStatusReason']);
	}

	public function testSyncStatusReturnsNullForAMissingAccount(): void {
		$this->assertNull($this->service->syncStatus('nope'));
	}

	public function testSyncStatusLeavesAnUnconnectedAccountAlone(): void {
		$this->seed('acc', ['credentialRef' => '  ']);
		$this->credentials->expects($this->never())->method('status');
		$this->assertSame($this->rows['acc'], $this->service->syncStatus('acc'));
	}

	public function testSyncStatusLeavesAnUnchangedOrUnknownStatusAlone(): void {
		$this->seed('acc', ['credentialRef' => 'cred-1', 'status' => 'active']);
		$this->credentials->method('status')->willReturnOnConsecutiveCalls('', 'active');

		$this->assertSame($this->rows['acc'], $this->service->syncStatus('acc'));
		$this->assertSame($this->rows['acc'], $this->service->syncStatus('acc'));
		$this->assertSame([], $this->saves);
	}

	public function testSyncStatusStampsAChangedBrokerStatus(): void {
		$this->seed('acc', ['credentialRef' => 'cred-1', 'status' => 'active', 'statusReason' => 'old']);
		$this->credentials->method('status')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['cred-1'], array_slice($args, 0, count(['cred-1']))) ?? 'relink_needed'));

		$result = $this->service->syncStatus('acc');

		$this->assertSame('relink_needed', $result['status']);
		$this->assertSame('', $result['statusReason']);
		$this->assertSame('acc', $this->saves[0]['id']);
	}
}
