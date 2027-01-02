<?php

/**
 * Unit tests for LoyaltyController.
 *
 * Wire contract tests for the loyalty REST surface: account + history reads,
 * redemption option listing, redemption reserve/validate/settle, and the
 * gift-card validate/redeem/activate/issue endpoints. Every test asserts the
 * HTTP status code AND the response body shape the wire contract promises.
 *
 * Value-bearing endpoints (points, redemption codes, gift-card balances) are
 * additionally driven through the REAL service stack against an in-memory
 * OpenRegister object store, so replay, over-redemption and balance arithmetic
 * are exercised end to end rather than asserted against a mock's own return.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Controller\LoyaltyController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\GiftCardIssue;
use OCA\Pipelinq\Service\GiftCardService;
use OCA\Pipelinq\Service\LoyaltyAccountService;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Service\PointsLedgerService;
use OCA\Pipelinq\Service\RedemptionService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectDeletion as PublishedObjectDeletion;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;

/**
 * Contract tests for every network-facing LoyaltyController endpoint.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires the full loyalty
 *  service stack the controller depends on.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)   One or more contract tests
 *  per registered endpoint.
 */
class LoyaltyControllerTest extends TestCase {

	/**
	 * The CRM privilege check of the last controller built.
	 *
	 * @var CrmPrivilegeCheck
	 */
	private CrmPrivilegeCheck $check;

	/**
	 * The translator of the last controller built.
	 *
	 * @var IL10N
	 */
	private IL10N $l10n;

	/**
	 * Call an action as a request does: the CRM privilege middleware runs first, with the real check.
	 *
	 * @param LoyaltyController $controller The controller.
	 * @param string            $method     The action's method name.
	 * @param callable          $call       Calls the action.
	 *
	 * @return JSONResponse The refusal the middleware answers, or the action's response.
	 */
	private function guarded(LoyaltyController $controller, string $method, callable $call): JSONResponse {
		$middleware = new CrmPrivilegeMiddleware(check: $this->check, l10n: $this->l10n);
		try {
			$middleware->beforeController($controller, $method);
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, $method, $refused);
		}

		return $call();
	}//end guarded()
	/**
	 * Build the controller with a programmed GiftCardService mock and request params.
	 *
	 * @param GiftCardService $giftCardService The (pre-programmed) gift card service.
	 * @param array<string, mixed> $params Request params.
	 * @param bool $authenticated Whether a user session is present.
	 *
	 * @return LoyaltyController
	 */
	private function build(GiftCardService $giftCardService, array $params, bool $authenticated = true): LoyaltyController {
		return $this->buildController(
			giftCardService: $giftCardService,
			params: $params,
			authenticated: $authenticated
		);
	}//end build()

	/**
	 * Build the controller with any subset of its collaborators replaced.
	 *
	 * @param ?LoyaltyAccountService $accountService The account service.
	 * @param ?PointsLedgerService $ledgerService The ledger service.
	 * @param ?RedemptionService $redemptionService The redemption service.
	 * @param ?GiftCardService $giftCardService The gift card service.
	 * @param ?LoyaltyProgrammeService $programmeService The programme service.
	 * @param array<string, mixed> $params Request params.
	 * @param bool $authenticated Whether a user session is present.
	 * @param string $uid The session user id.
	 *
	 * @return LoyaltyController
	 */
	private function buildController(
		?LoyaltyAccountService $accountService = null,
		?PointsLedgerService $ledgerService = null,
		?RedemptionService $redemptionService = null,
		?GiftCardService $giftCardService = null,
		?LoyaltyProgrammeService $programmeService = null,
		array $params = [],
		bool $authenticated = true,
		string $uid = 'mallory',
		bool $privileged = true,
	): LoyaltyController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params) {
				return ($params[$key] ?? $default);
			}
		);

		$userSession = $this->createMock(IUserSession::class);
		if ($authenticated === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$userSession->method('getUser')->willReturn($user);
		} else {
			$userSession->method('getUser')->willReturn(null);
		}

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->check = new CrmPrivilegeCheck($userSession, $this->createConfiguredMock(
			ObjectOwnerAccessPolicy::class,
			['isPrivileged' => $privileged, 'mayAccess' => $privileged]
		));
		$this->l10n = $l10n;

		return new LoyaltyController($request,
			($accountService ?? $this->createMock(LoyaltyAccountService::class)),
			($ledgerService ?? $this->createMock(PointsLedgerService::class)),
			($redemptionService ?? $this->createMock(RedemptionService::class)),
			($giftCardService ?? $this->createMock(GiftCardService::class)),
			($programmeService ?? $this->createMock(LoyaltyProgrammeService::class)),
			$userSession,
			$l10n
		);
	}//end buildController()

	/**
	 * Build an IAppConfig stub mapping every *_schema key to itself and
	 * `register` to a stable id, matching the house fake used elsewhere.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') {
				if ($key === 'register') {
					return 'reg';
				}

				return $key;
			}
		);

		return $appConfig;
	}//end appConfig()

	/**
	 * Build a container resolving the OpenRegister ObjectService to the store.
	 *
	 * @param ObjectServiceInterface $store The in-memory object store.
	 *
	 * @return ContainerInterface
	 */
	private function containerWithStore(ObjectServiceInterface $store): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($store) {
				if ($id === 'OCA\OpenRegister\Service\ObjectService') {
					return $store;
				}

				throw new \RuntimeException('unexpected service ' . $id);
			}
		);

		return $container;
	}//end containerWithStore()

	/**
	 * Wire the REAL redemption stack (account + ledger + redemption services)
	 * over an in-memory object store and return the controller.
	 *
	 * @param LoyaltyObjectStoreFake $store The seeded store.
	 * @param array<string, mixed> $params Request params.
	 *
	 * @return LoyaltyController
	 */
	private function realRedemptionController(
		LoyaltyObjectStoreFake $store,
		array $params = [],
		bool $privileged = true,
	): LoyaltyController {
		$container = $this->containerWithStore($store);
		$appConfig = $this->appConfig();
		$logger = $this->createMock(LoggerInterface::class);
		$accountService = new LoyaltyAccountService($appConfig, $logger,
			objectService: $store,
		);
		$ledgerService = new PointsLedgerService($appConfig, $accountService, $logger,
			objectService: $store,
			aggregationRunner: $this->createMock(AggregationRunner::class),
			locking: new \OCA\Pipelinq\Tests\Unit\Support\InMemoryLockingProvider(),
		);

		return $this->buildController(
			accountService: $accountService,
			ledgerService: $ledgerService,
			redemptionService: new RedemptionService($appConfig, $accountService, $ledgerService, $logger,
			objectService: $store,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		),
			params: $params,
			privileged: $privileged
		);
	}//end realRedemptionController()

	/**
	 * Wire the REAL GiftCardService over an in-memory object store.
	 *
	 * @param LoyaltyObjectStoreFake $store The seeded store.
	 * @param array<string, mixed> $params Request params.
	 *
	 * @return LoyaltyController
	 */
	private function realGiftCardController(LoyaltyObjectStoreFake $store, array $params = []): LoyaltyController {
		return $this->buildController(
			giftCardService: new GiftCardService($this->appConfig(),
				$this->createMock(LoggerInterface::class),
			objectService: $store,
				registerResolver: new RegisterResolverService(appConfig: $this->appConfig()),
		),
			params: $params
		);
	}//end realGiftCardController()

	/*
	 * ---------------------------------------------------------------------
	 * getAccount
	 * ---------------------------------------------------------------------
	 */

	/**
	 * GET /api/loyalty/accounts/{accountId} returns the account and strips the
	 * opt-in terms version from the wire body.
	 *
	 * @return void
	 */
	public function testGetAccountReturnsAccountWithoutOptInTermsVersion(): void {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$accountService->expects($this->once())
			->method('getAccount')
			->with('acc-1')
			->willReturn(
				[
					'@self' => ['id' => 'acc-1'],
					'customerId' => 'mallory',
					'programmeId' => 'prog-1',
					'currentBalance' => 1250,
					'lifetimePoints' => 4000,
					'status' => 'active',
					'optInTermsVersion' => '1.0',
				]
			);

		$controller = $this->buildController(accountService: $accountService);
		$response = $controller->getAccount(accountId: 'acc-1');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertSame(1250, $data['currentBalance']);
		$this->assertSame('active', $data['status']);
		$this->assertSame('prog-1', $data['programmeId']);
		$this->assertArrayNotHasKey('optInTermsVersion', $data);
	}//end testGetAccountReturnsAccountWithoutOptInTermsVersion()

	/**
	 * An unknown account UUID answers 404 with an error body, never an empty 200.
	 *
	 * @return void
	 */
	public function testGetAccountReturnsNotFoundForUnknownAccount(): void {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$accountService->method('getAccount')->willReturn(null);

		$controller = $this->buildController(accountService: $accountService);
		$response = $controller->getAccount(accountId: 'does-not-exist');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Account not found'], $response->getData());
	}//end testGetAccountReturnsNotFoundForUnknownAccount()

	/**
	 * An anonymous caller is refused with 401 and the account is never read.
	 *
	 * @return void
	 */
	public function testGetAccountRequiresAuthentication(): void {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$accountService->expects($this->never())->method('getAccount');

		$controller = $this->buildController(accountService: $accountService, authenticated: false);
		$response = $this->guarded($controller, 'getAccount', static fn () => $controller->getAccount(accountId: 'acc-1'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testGetAccountRequiresAuthentication()

	/**
	 * An authenticated but UNPRIVILEGED caller is refused, and the balance is
	 * never read.
	 *
	 * `#[NoAdminRequired]` puts this route in reach of every account on the
	 * instance, so the group check in the controller is the only thing between
	 * a logged-in stranger and a customer's balance.
	 *
	 * This replaces a test that asserted a privileged caller must be refused
	 * ANOTHER CUSTOMER's account. That is not this app's model and asserting it
	 * would have driven a harmful fix: a loyalty account belongs to a customer,
	 * the Nextcloud users reaching this endpoint are STAFF, and the controller
	 * says so in as many words ("this is a group check and not an ownership
	 * one"). Staff reading a customer's balance is the feature. What had no
	 * coverage at all was the group check itself, because the fixture mocked
	 * `isPrivileged => true` for every caller.
	 *
	 * @return void
	 */
	public function testGetAccountRefusesAnUnprivilegedCaller(): void {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$accountService->expects($this->never())->method('getAccount');

		$controller = $this->buildController(
			accountService: $accountService,
			uid: 'mallory',
			privileged: false
		);
		$response = $this->guarded($controller, 'getAccount', static fn () => $controller->getAccount(accountId: 'acc-victim'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertArrayNotHasKey('currentBalance', $response->getData());
	}//end testGetAccountRefusesAnUnprivilegedCaller()

	/*
	 * ---------------------------------------------------------------------
	 * getAccountHistory
	 * ---------------------------------------------------------------------
	 */

	/**
	 * GET .../history returns the ledger entries under an `entries` key.
	 *
	 * @return void
	 */
	public function testGetAccountHistoryReturnsLedgerEntries(): void {
		$entries = [
			['type' => 'credit', 'count' => 100, 'balanceAfter' => 100, 'timestamp' => '2026-01-01T00:00:00+00:00'],
			['type' => 'debit', 'count' => -40, 'balanceAfter' => 60, 'timestamp' => '2026-02-01T00:00:00+00:00'],
		];

		$ledgerService = $this->createMock(PointsLedgerService::class);
		$ledgerService->expects($this->once())
			->method('getLedgerHistory')
			->with('acc-1')
			->willReturn($entries);

		$controller = $this->buildController(ledgerService: $ledgerService);
		$response = $controller->getAccountHistory(accountId: 'acc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertArrayHasKey('entries', $data);
		$this->assertCount(2, $data['entries']);
		$this->assertSame('credit', $data['entries'][0]['type']);
		$this->assertSame(-40, $data['entries'][1]['count']);
		$this->assertSame(60, $data['entries'][1]['balanceAfter']);
	}//end testGetAccountHistoryReturnsLedgerEntries()

	/**
	 * An account with no movements answers 200 with an empty `entries` list,
	 * not a bare array or a null.
	 *
	 * @return void
	 */
	public function testGetAccountHistoryReturnsEmptyEntriesList(): void {
		$ledgerService = $this->createMock(PointsLedgerService::class);
		$ledgerService->method('getLedgerHistory')->willReturn([]);

		$controller = $this->buildController(ledgerService: $ledgerService);
		$response = $controller->getAccountHistory(accountId: 'acc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['entries' => []], $response->getData());
	}//end testGetAccountHistoryReturnsEmptyEntriesList()

	/**
	 * An anonymous caller is refused with 401 and no ledger is read.
	 *
	 * @return void
	 */
	public function testGetAccountHistoryRequiresAuthentication(): void {
		$ledgerService = $this->createMock(PointsLedgerService::class);
		$ledgerService->expects($this->never())->method('getLedgerHistory');

		$controller = $this->buildController(ledgerService: $ledgerService, authenticated: false);
		$response = $this->guarded($controller, 'getAccountHistory', static fn () => $controller->getAccountHistory(accountId: 'acc-1'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testGetAccountHistoryRequiresAuthentication()

	/**
	 * The transaction history of another customer must not be readable by an
	 * unrelated authenticated caller.
	 *
	 * @return void
	 */
	public function testGetAccountHistoryRefusesAnUnprivilegedCaller(): void {
		$accountService = $this->createMock(LoyaltyAccountService::class);
		$ledgerService = $this->createMock(PointsLedgerService::class);
		$ledgerService->expects($this->never())->method('getLedgerHistory');

		$controller = $this->buildController(
			accountService: $accountService,
			ledgerService: $ledgerService,
			uid: 'mallory',
			privileged: false
		);
		$response = $this->guarded($controller, 'getAccountHistory', static fn () => $controller->getAccountHistory(accountId: 'acc-victim'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertArrayNotHasKey('entries', $response->getData());
	}//end testGetAccountHistoryRefusesAnUnprivilegedCaller()

	/*
	 * ---------------------------------------------------------------------
	 * getRedemptionOptions
	 * ---------------------------------------------------------------------
	 */

	/**
	 * GET the redemption options returns the affordable options under `options`.
	 *
	 * @return void
	 */
	public function testGetRedemptionOptionsReturnsAffordableOptions(): void {
		$redemptionService = $this->createMock(RedemptionService::class);
		$redemptionService->expects($this->once())
			->method('getValidRedemptionOptions')
			->with('acc-1', 'prog-1')
			->willReturn(
				[
					['@self' => ['id' => 'opt-1'], 'name' => 'Free coffee', 'costInPoints' => 100],
					['@self' => ['id' => 'opt-2'], 'name' => 'Free lunch', 'costInPoints' => 900],
				]
			);

		$controller = $this->buildController(redemptionService: $redemptionService);
		$response = $controller->getRedemptionOptions(programmeId: 'prog-1', accountId: 'acc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertArrayHasKey('options', $data);
		$this->assertCount(2, $data['options']);
		$this->assertSame('Free coffee', $data['options'][0]['name']);
		$this->assertSame(100, $data['options'][0]['costInPoints']);
	}//end testGetRedemptionOptionsReturnsAffordableOptions()

	/**
	 * An anonymous caller is refused with 401 and no options are computed.
	 *
	 * @return void
	 */
	public function testGetRedemptionOptionsRequiresAuthentication(): void {
		$redemptionService = $this->createMock(RedemptionService::class);
		$redemptionService->expects($this->never())->method('getValidRedemptionOptions');

		$controller = $this->buildController(redemptionService: $redemptionService, authenticated: false);
		$response = $this->guarded($controller, 'getRedemptionOptions', static fn () => $controller->getRedemptionOptions(programmeId: 'prog-1', accountId: 'acc-1'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testGetRedemptionOptionsRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * initiateRedemption
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Reserving a redemption answers 201 with the reserved record, debits the
	 * points once and leaves the account balance non-negative. Driven through
	 * the real account + ledger + redemption services.
	 *
	 * @return void
	 */
	public function testInitiateRedemptionReservesPointsAndReturnsCreated(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'klantLoyaltyAccount_schema',
			'acc-1',
			['customerId' => 'mallory', 'programmeId' => 'prog-1', 'currentBalance' => 500, 'lifetimePoints' => 500, 'status' => 'active']
		);
		$store->seed(
			'redemptionOption_schema',
			'opt-1',
			['programmeId' => 'prog-1', 'name' => 'Free coffee', 'costInPoints' => 120]
		);

		$controller = $this->realRedemptionController($store);
		$response = $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());

		$data = $response->getData();
		$this->assertSame('reserved', $data['status']);
		$this->assertSame(120, $data['costInPoints']);
		$this->assertSame('acc-1', $data['accountId']);
		$this->assertMatchesRegularExpression('/^RDM-[0-9A-F]{8}$/', (string)$data['rewardCode']);

		// The points were debited exactly once and the balance stayed positive.
		$account = $store->row('klantLoyaltyAccount_schema', 'acc-1');
		$this->assertSame(380, $account['currentBalance']);
		$this->assertCount(1, $store->rows('pointsLedgerEntry_schema'));
	}//end testInitiateRedemptionReservesPointsAndReturnsCreated()

	/**
	 * An over-redemption is refused with 400 before any points move, and the
	 * balance can never go negative.
	 *
	 * @return void
	 */
	public function testInitiateRedemptionRejectsOverRedemption(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'klantLoyaltyAccount_schema',
			'acc-1',
			['customerId' => 'mallory', 'programmeId' => 'prog-1', 'currentBalance' => 100, 'status' => 'active']
		);
		$store->seed(
			'redemptionOption_schema',
			'opt-expensive',
			['programmeId' => 'prog-1', 'name' => 'TV', 'costInPoints' => 5000]
		);

		$controller = $this->realRedemptionController($store);
		$response = $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-expensive');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Insufficient balance.'], $response->getData());

		// Nothing was reserved and nothing was debited.
		$account = $store->row('klantLoyaltyAccount_schema', 'acc-1');
		$this->assertSame(100, $account['currentBalance']);
		$this->assertSame([], $store->rows('redemption_schema'));
		$this->assertSame([], $store->rows('pointsLedgerEntry_schema'));
	}//end testInitiateRedemptionRejectsOverRedemption()

	/**
	 * Reserving the same option repeatedly drains the balance to exactly zero
	 * and is then refused — the balance never goes negative.
	 *
	 * @return void
	 */
	public function testInitiateRedemptionCannotDriveBalanceNegative(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'klantLoyaltyAccount_schema',
			'acc-1',
			['customerId' => 'mallory', 'programmeId' => 'prog-1', 'currentBalance' => 200, 'status' => 'active']
		);
		$store->seed(
			'redemptionOption_schema',
			'opt-1',
			['programmeId' => 'prog-1', 'name' => 'Free coffee', 'costInPoints' => 100]
		);

		$controller = $this->realRedemptionController($store);

		$this->assertSame(Http::STATUS_CREATED, $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-1')->getStatus());
		$this->assertSame(Http::STATUS_CREATED, $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-1')->getStatus());

		$third = $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $third->getStatus());
		$this->assertSame(['error' => 'Insufficient balance.'], $third->getData());

		$account = $store->row('klantLoyaltyAccount_schema', 'acc-1');
		$this->assertSame(0, $account['currentBalance']);
		$this->assertGreaterThanOrEqual(0, $account['currentBalance']);
	}//end testInitiateRedemptionCannotDriveBalanceNegative()

	/**
	 * An anonymous caller is refused with 401 and no redemption is reserved.
	 *
	 * @return void
	 */
	public function testInitiateRedemptionRequiresAuthentication(): void {
		$redemptionService = $this->createMock(RedemptionService::class);
		$redemptionService->expects($this->never())->method('initiateRedemption');

		$controller = $this->buildController(redemptionService: $redemptionService, authenticated: false);
		$response = $this->guarded($controller, 'initiateRedemption', static fn () => $controller->initiateRedemption(accountId: 'acc-1', optionId: 'opt-1'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testInitiateRedemptionRequiresAuthentication()

	/**
	 * A caller must not be able to spend the points of an account they do not
	 * own; the accountId is taken straight off the URL.
	 *
	 * @return void
	 */
	public function testInitiateRedemptionRefusesAnUnprivilegedCaller(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'klantLoyaltyAccount_schema',
			'acc-victim',
			[
				'customerId' => 'victim',
				'programmeId' => 'prog-1',
				'currentBalance' => 5000,
				'status' => 'active',
			]
		);
		$store->seed(
			'redemptionOption_schema',
			'opt-1',
			['programmeId' => 'prog-1', 'name' => 'Free coffee', 'costInPoints' => 100]
		);

		$controller = $this->realRedemptionController($store, privileged: false);
		$response = $this->guarded($controller, 'initiateRedemption', static fn () => $controller->initiateRedemption(accountId: 'acc-victim', optionId: 'opt-1'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		// Run over the REAL services and a real store, so the balance is the
		// proof: a refused redemption must not have spent anything.
		$this->assertSame(5000, $store->row('klantLoyaltyAccount_schema', 'acc-victim')['currentBalance']);
	}//end testInitiateRedemptionRefusesAnUnprivilegedCaller()

	/*
	 * ---------------------------------------------------------------------
	 * lookupRedemptionCode
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Validating a reserved code answers 200 with the validation triple.
	 *
	 * @return void
	 */
	public function testLookupRedemptionCodeReturnsValidationShape(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'redemption_schema',
			'rdm-1',
			[
				'accountId' => 'acc-1',
				'rewardCode' => 'RDM-DEADBEEF',
				'costInPoints' => 100,
				'status' => 'reserved',
				'validTo' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realRedemptionController($store);
		$response = $controller->lookupRedemptionCode(code: 'RDM-DEADBEEF');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertTrue($data['valid']);
		$this->assertNull($data['reason']);
		$this->assertSame('reserved', $data['redemption']['status']);
		$this->assertSame(100, $data['redemption']['costInPoints']);
	}//end testLookupRedemptionCodeReturnsValidationShape()

	/**
	 * An unknown code answers 200 with valid=false and a reason, never a 500.
	 *
	 * @return void
	 */
	public function testLookupRedemptionCodeReportsUnknownCode(): void {
		$controller = $this->realRedemptionController(new LoyaltyObjectStoreFake());
		$response = $controller->lookupRedemptionCode(code: 'RDM-NOPE');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['valid' => false, 'redemption' => null, 'reason' => 'Code not found'],
			$response->getData()
		);
	}//end testLookupRedemptionCodeReportsUnknownCode()

	/**
	 * An anonymous caller is refused with 401.
	 *
	 * @return void
	 */
	public function testLookupRedemptionCodeRequiresAuthentication(): void {
		$redemptionService = $this->createMock(RedemptionService::class);
		$redemptionService->expects($this->never())->method('validateCode');

		$controller = $this->buildController(redemptionService: $redemptionService, authenticated: false);
		$response = $this->guarded($controller, 'lookupRedemptionCode', static fn () => $controller->lookupRedemptionCode(code: 'RDM-DEADBEEF'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testLookupRedemptionCodeRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * useRedemptionCode
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Settling a reserved code answers 200 and marks the redemption gebruikt.
	 *
	 * @return void
	 */
	public function testUseRedemptionCodeMarksTheCodeUsed(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'redemption_schema',
			'rdm-1',
			[
				'accountId' => 'acc-1',
				'rewardCode' => 'RDM-DEADBEEF',
				'costInPoints' => 100,
				'status' => 'reserved',
				'validTo' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realRedemptionController($store, ['posTransactionId' => 'pos-777']);
		$response = $controller->useRedemptionCode(code: 'RDM-DEADBEEF');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertSame('used', $data['status']);
		$this->assertSame('pos-777', $data['posTransactionId']);
		$this->assertArrayHasKey('usedOn', $data);
		$this->assertSame('used', $store->row('redemption_schema', 'rdm-1')['status']);
	}//end testUseRedemptionCodeMarksTheCodeUsed()

	/**
	 * A second settlement of the SAME code must be refused with 400 and an
	 * error body — the reward must not be handed out twice.
	 *
	 * @return void
	 */
	public function testUseRedemptionCodeRefusesReplayOfAnAlreadyUsedCode(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'redemption_schema',
			'rdm-1',
			[
				'accountId' => 'acc-1',
				'rewardCode' => 'RDM-DEADBEEF',
				'costInPoints' => 100,
				'status' => 'reserved',
				'validTo' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realRedemptionController($store, ['posTransactionId' => 'pos-777']);

		$first = $controller->useRedemptionCode(code: 'RDM-DEADBEEF');
		$this->assertSame(Http::STATUS_OK, $first->getStatus());
		$this->assertSame('used', $first->getData()['status']);

		$replay = $controller->useRedemptionCode(code: 'RDM-DEADBEEF');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $replay->getStatus());
		$this->assertSame(['error' => 'Status is used'], $replay->getData());
	}//end testUseRedemptionCodeRefusesReplayOfAnAlreadyUsedCode()

	/**
	 * An expired code is refused with 400 and an explanatory error body.
	 *
	 * @return void
	 */
	public function testUseRedemptionCodeRefusesAnExpiredCode(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'redemption_schema',
			'rdm-old',
			[
				'accountId' => 'acc-1',
				'rewardCode' => 'RDM-EXPIRED0',
				'costInPoints' => 100,
				'status' => 'reserved',
				'validTo' => '2000-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realRedemptionController($store);
		$response = $controller->useRedemptionCode(code: 'RDM-EXPIRED0');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Redemption code expired'], $response->getData());
		$this->assertSame('lapsed', $store->row('redemption_schema', 'rdm-old')['status']);
	}//end testUseRedemptionCodeRefusesAnExpiredCode()

	/**
	 * An unknown code is refused with 400 and never settled.
	 *
	 * @return void
	 */
	public function testUseRedemptionCodeRefusesAnUnknownCode(): void {
		$controller = $this->realRedemptionController(new LoyaltyObjectStoreFake());
		$response = $controller->useRedemptionCode(code: 'RDM-NOPE');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Code not found'], $response->getData());
	}//end testUseRedemptionCodeRefusesAnUnknownCode()

	/**
	 * An anonymous caller is refused with 401 and nothing is settled.
	 *
	 * @return void
	 */
	public function testUseRedemptionCodeRequiresAuthentication(): void {
		$redemptionService = $this->createMock(RedemptionService::class);
		$redemptionService->expects($this->never())->method('validateCode');
		$redemptionService->expects($this->never())->method('markRedemptionUsed');

		$controller = $this->buildController(redemptionService: $redemptionService, authenticated: false);
		$response = $this->guarded($controller, 'useRedemptionCode', static fn () => $controller->useRedemptionCode(code: 'RDM-DEADBEEF'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testUseRedemptionCodeRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * lookupGiftCard
	 * ---------------------------------------------------------------------
	 */

	/**
	 * POST /api/loyalty/gift-card/validate answers 200 with the validation shape.
	 *
	 * @return void
	 */
	public function testLookupGiftCardReturnsValidationShape(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->once())
			->method('validateBySerial')
			->with('GC-00000042', '123456')
			->willReturn(
				[
					'valid' => true,
					'balance' => 42.5,
					'expiryDate' => '2027-01-01T00:00:00+00:00',
					'giftCardId' => 'gc-1',
					'reason' => null,
				]
			);

		$controller = $this->buildController(
			giftCardService: $giftCardService,
			params: ['serial' => 'GC-00000042', 'pin' => '123456']
		);
		$response = $controller->lookupGiftCard();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertTrue($data['valid']);
		$this->assertSame(42.5, $data['balance']);
		$this->assertSame('gc-1', $data['giftCardId']);
		$this->assertArrayNotHasKey('pin', $data);
	}//end testLookupGiftCardReturnsValidationShape()

	/**
	 * A missing serial or pin is refused with 400 and the card is never read.
	 *
	 * @return void
	 */
	public function testLookupGiftCardRequiresSerialAndPin(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('validateBySerial');

		$controller = $this->buildController(
			giftCardService: $giftCardService,
			params: ['serial' => 'GC-00000042']
		);
		$response = $controller->lookupGiftCard();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'serial and pin are required'], $response->getData());
	}//end testLookupGiftCardRequiresSerialAndPin()

	/**
	 * A wrong PIN answers 200 with valid=false and never leaks the balance.
	 *
	 * @return void
	 */
	public function testLookupGiftCardWithWrongPinLeaksNoBalance(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 40.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store, ['serial' => 'GC-00000042', 'pin' => '999999']);
		$response = $controller->lookupGiftCard();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertFalse($data['valid']);
		$this->assertSame('Invalid PIN', $data['reason']);
		$this->assertSame(0.0, $data['balance']);
		$this->assertNull($data['giftCardId']);
	}//end testLookupGiftCardWithWrongPinLeaksNoBalance()

	/**
	 * An anonymous caller is refused with 401.
	 *
	 * @return void
	 */
	public function testLookupGiftCardRequiresAuthentication(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('validateBySerial');

		$controller = $this->buildController(
			giftCardService: $giftCardService,
			params: ['serial' => 'GC-00000042', 'pin' => '123456'],
			authenticated: false
		);
		$response = $this->guarded($controller, 'lookupGiftCard', static fn () => $controller->lookupGiftCard());

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testLookupGiftCardRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * redeemGiftCard
	 * ---------------------------------------------------------------------
	 */

	/**
	 * A partial redemption answers 200 with the four-key settlement contract
	 * and debits the stored balance exactly once.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardDebitsTheStoredBalance(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 40.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store,
			['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '15.00', 'posTransactionId' => 'pos-1']
		);
		$response = $controller->redeemGiftCard();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'amountApplied' => 15.0,
				'balanceAfter' => 25.0,
				'changeAmount' => 0.0,
				'status' => 'active',
			],
			$response->getData()
		);
		$this->assertSame(25.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
	}//end testRedeemGiftCardDebitsTheStoredBalance()

	/**
	 * Redeeming more than the remaining balance clamps to the balance, returns
	 * the shortfall as changeAmount and never drives the card negative.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardCannotDriveTheBalanceNegative(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 10.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store,
			['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '25.00']
		);
		$response = $controller->redeemGiftCard();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertSame(10.0, $data['amountApplied']);
		$this->assertSame(0.0, $data['balanceAfter']);
		$this->assertSame(15.0, $data['changeAmount']);
		$this->assertSame('depleted', $data['status']);
		$this->assertSame(0.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
		$this->assertGreaterThanOrEqual(0.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
	}//end testRedeemGiftCardCannotDriveTheBalanceNegative()

	/**
	 * A depleted card cannot be redeemed again: the second call is refused.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardRefusesADepletedCard(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 10.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store,
			['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '10.00']
		);

		$this->assertSame(Http::STATUS_OK, $controller->redeemGiftCard()->getStatus());

		$second = $controller->redeemGiftCard();
		$this->assertSame(Http::STATUS_BAD_REQUEST, $second->getStatus());
		$this->assertSame(['error' => 'Gift card is not active.'], $second->getData());
		$this->assertSame(0.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
	}//end testRedeemGiftCardRefusesADepletedCard()

	/**
	 * A retried POS settlement carrying the SAME posTransactionId must debit
	 * the card once, not twice.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardIsIdempotentOnPosTransactionId(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 100.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store,
			['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '25.00', 'posTransactionId' => 'pos-retry-1']
		);

		$controller->redeemGiftCard();
		$controller->redeemGiftCard();

		// Contract: the same POS transaction must settle at most once.
		$this->assertSame(75.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
	}//end testRedeemGiftCardIsIdempotentOnPosTransactionId()

	/**
	 * An invalid PIN is refused with 400 and the balance is untouched.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardRefusesAnInvalidPin(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]),
				'currentBalance' => 40.0,
				'status' => 'active',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store,
			['giftCardId' => 'gc-1', 'pin' => '000000', 'amount' => '15.00']
		);
		$response = $controller->redeemGiftCard();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Invalid PIN.'], $response->getData());
		$this->assertSame(40.0, $store->row('giftCard_schema', 'gc-1')['currentBalance']);
	}//end testRedeemGiftCardRefusesAnInvalidPin()

	/**
	 * A missing or non-positive amount is refused with 400 before any lookup.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardRejectsNonPositiveAmount(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('redeemGiftCard');

		$controller = $this->buildController(
			giftCardService: $giftCardService,
			params: ['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '0']
		);
		$response = $controller->redeemGiftCard();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'giftCardId, pin and amount (>0) are required'],
			$response->getData()
		);
	}//end testRedeemGiftCardRejectsNonPositiveAmount()

	/**
	 * An anonymous caller is refused with 401 and nothing is debited.
	 *
	 * @return void
	 */
	public function testRedeemGiftCardRequiresAuthentication(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('redeemGiftCard');

		$controller = $this->buildController(
			giftCardService: $giftCardService,
			params: ['giftCardId' => 'gc-1', 'pin' => '123456', 'amount' => '15'],
			authenticated: false
		);
		$response = $this->guarded($controller, 'redeemGiftCard', static fn () => $controller->redeemGiftCard());

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testRedeemGiftCardRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * activateGiftCard
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Activating an issued card answers 200 and flips the stored status.
	 *
	 * @return void
	 */
	public function testActivateGiftCardReturnsTheActivatedCard(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-1',
			[
				'serial' => 'GC-00000042',
				'currentBalance' => 50.0,
				'status' => 'issued',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store, ['posTransactionId' => 'pos-9']);
		$response = $controller->activateGiftCard(giftCardId: 'gc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$data = $response->getData();
		$this->assertSame('active', $data['status']);
		$this->assertSame('GC-00000042', $data['serial']);
		$this->assertSame(50.0, $data['currentBalance']);
		$this->assertSame('active', $store->row('giftCard_schema', 'gc-1')['status']);
	}//end testActivateGiftCardReturnsTheActivatedCard()

	/**
	 * An unknown card answers 404 with an error body.
	 *
	 * @return void
	 */
	public function testActivateGiftCardReturnsNotFoundForUnknownCard(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->method('activateGiftCard')->willReturn(null);

		$controller = $this->buildController(giftCardService: $giftCardService);
		$response = $controller->activateGiftCard(giftCardId: 'gc-nope');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Gift card not found'], $response->getData());
	}//end testActivateGiftCardReturnsNotFoundForUnknownCard()

	/**
	 * Activating a BLOCKED card must not answer a success the POS reads as
	 * "activated" — a blocked card is not activatable.
	 *
	 * @return void
	 */
	public function testActivateGiftCardRefusesABlockedCard(): void {
		$store = new LoyaltyObjectStoreFake();
		$store->seed(
			'giftCard_schema',
			'gc-blocked',
			[
				'serial' => 'GC-00000043',
				'currentBalance' => 50.0,
				'status' => 'blocked',
				'expiresOn' => '2099-01-01T00:00:00+00:00',
			]
		);

		$controller = $this->realGiftCardController($store);
		$response = $controller->activateGiftCard(giftCardId: 'gc-blocked');

		// Contract: activation of a blocked card must be refused.
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testActivateGiftCardRefusesABlockedCard()

	/**
	 * An anonymous caller is refused with 401 and no card is activated.
	 *
	 * @return void
	 */
	public function testActivateGiftCardRequiresAuthentication(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('activateGiftCard');

		$controller = $this->buildController(giftCardService: $giftCardService, authenticated: false);
		$response = $this->guarded($controller, 'activateGiftCard', static fn () => $controller->activateGiftCard(giftCardId: 'gc-1'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testActivateGiftCardRequiresAuthentication()

	/*
	 * ---------------------------------------------------------------------
	 * issueGiftCard (pre-existing coverage)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * POST /api/loyalty/gift-card/issue mints a card and returns it with the one-time PIN.
	 *
	 * @return void
	 */
	public function testIssueGiftCardCreatesCardAndReturnsPin(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->once())
			->method('issueGiftCard')
			->with(new GiftCardIssue(null, 50.0, 365, 'purchased', 'Bram'))
			->willReturn(
				[
					'card' => ['@self' => ['id' => 'gc-1'], 'serial' => 'GC-00000042', 'status' => 'issued', 'currentBalance' => 50.0],
					'pin' => '123456',
				]
			);

		$controller = $this->build(
			giftCardService: $giftCardService,
			params: [
				'initialBalance' => '50',
				'issuedIn' => 'Bram',
			]
		);

		$response = $controller->issueGiftCard();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('123456', $data['pin']);
		$this->assertSame('GC-00000042', $data['card']['serial']);
		$this->assertSame('issued', $data['card']['status']);
	}//end testIssueGiftCardCreatesCardAndReturnsPin()

	/**
	 * A non-positive initialBalance is rejected with 400 and never touches the service.
	 *
	 * @return void
	 */
	public function testIssueGiftCardRejectsNonPositiveBalance(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('issueGiftCard');

		$controller = $this->build(
			giftCardService: $giftCardService,
			params: ['initialBalance' => '0']
		);

		$response = $controller->issueGiftCard();
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testIssueGiftCardRejectsNonPositiveBalance()

	/**
	 * An unauthenticated caller is rejected with 401 before any issuance.
	 *
	 * @return void
	 */
	public function testIssueGiftCardRequiresAuthentication(): void {
		$giftCardService = $this->createMock(GiftCardService::class);
		$giftCardService->expects($this->never())->method('issueGiftCard');

		$controller = $this->build(
			giftCardService: $giftCardService,
			params: ['initialBalance' => '50'],
			authenticated: false
		);

		$response = $this->guarded($controller, 'issueGiftCard', static fn () => $controller->issueGiftCard());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testIssueGiftCardRequiresAuthentication()

	/**
	 * Activating a programme answers the activated programme, stamped with the acting user.
	 *
	 * @return void
	 */
	public function testActivateProgrammeReturnsTheProgramme(): void {
		$programmes = $this->createMock(LoyaltyProgrammeService::class);
		$programmes->expects($this->once())->method('activate')
			->with('prog-1', 'mallory')
			->willReturn(['id' => 'prog-1', 'status' => 'active']);

		$response = $this->buildController(programmeService: $programmes)->activateProgramme(programmeId: 'prog-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'prog-1', 'status' => 'active'], $response->getData());
	}//end testActivateProgrammeReturnsTheProgramme()

	/**
	 * A programme that fails validation is answered 400 with the reason.
	 *
	 * @return void
	 */
	public function testActivateProgrammeRefusesAnInvalidProgramme(): void {
		$programmes = $this->createMock(LoyaltyProgrammeService::class);
		$programmes->method('activate')->willThrowException(new \RuntimeException('Programme not found.'));

		$response = $this->buildController(programmeService: $programmes)->activateProgramme(programmeId: 'prog-x');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Programme not found.'], $response->getData());
	}//end testActivateProgrammeRefusesAnInvalidProgramme()

	/**
	 * The two admin endpoints name the delegated settings class, so an admin
	 * can delegate them like the app's other admin endpoints.
	 *
	 * @return void
	 */
	public function testTheAdminEndpointsNameTheDelegatedSettingsClass(): void {
		foreach (['issueGiftCard', 'activateProgramme'] as $name) {
			$attributes = (new \ReflectionMethod(LoyaltyController::class, $name))->getAttributes(AuthorizedAdminSetting::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $name);
			$this->assertSame(expected: ['settings' => AdminSettings::class], actual: $attributes[0]->getArguments(), message: $name);
		}
	}//end testTheAdminEndpointsNameTheDelegatedSettingsClass()
}//end class

/**
 * In-memory OpenRegister object store used by the value-bearing contract tests.
 *
 * Mirrors the subset of ObjectService semantics the loyalty services rely on:
 * `find()` by UUID within a schema, `findAll()` with equality filters (the
 * reserved `register`/`schema` filter keys select the table, exactly as
 * OpenRegister's prepareFindAllConfig() treats them), `saveObject()` as an
 * upsert keyed on UUID, and `deleteObject()`.
 */
class LoyaltyObjectStoreFake extends ObjectService {
	/**
	 * Rows keyed by schema then UUID.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $tables = [];

	/**
	 * Monotonic id source for created objects.
	 *
	 * @var int
	 */
	private int $sequence = 0;

	/**
	 * Seed a row into a schema table.
	 *
	 * @param string $schema The schema key.
	 * @param string $uuid The object UUID.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return void
	 */
	public function seed(string $schema, string $uuid, array $data): void {
		$data['@self'] = ['id' => $uuid];
		$this->tables[$schema][$uuid] = $data;
	}//end seed()

	/**
	 * Read a stored row.
	 *
	 * @param string $schema The schema key.
	 * @param string $uuid The object UUID.
	 *
	 * @return array<string, mixed>
	 */
	public function row(string $schema, string $uuid): array {
		return ($this->tables[$schema][$uuid] ?? []);
	}//end row()

	/**
	 * Read every stored row for a schema.
	 *
	 * @param string $schema The schema key.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(string $schema): array {
		return array_values($this->tables[$schema] ?? []);
	}//end rows()

	/**
	 * Find a single object by UUID within a schema.
	 *
	 * @param int|string $id The object UUID.
	 * @param array<string, mixed>|null $_extend Unused.
	 * @param bool $files Unused.
	 * @param string|int|null $register The register id (unused; single-register fake).
	 * @param string|int|null $schema The schema key.
	 * @param bool $_rbac Unused.
	 * @param bool $_multitenancy Unused.
	 * @param bool $_render Unused.
	 * @param bool $_audit Unused.
	 *
	 * @return ObjectEntityInterface|null
	 */
	public function find(
		int|string $id,
		ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?ObjectEntityInterface {
		$_extend = $options?->extend ?? [];
		$files = $options?->files ?? false;
		$register = $options?->register;
		$schema = $options?->schema;
		$_render = $options?->render ?? true;
		$_audit = $options?->audit ?? true;
		$row = ($this->tables[(string) $schema][(string) $id] ?? null);
		if ($row === null) {
			return null;
		}

		$entity = new ObjectEntity();
		$entity->setUuid((string) $id);
		$entity->setObject($row);

		return $entity;
	}//end find()

	/**
	 * Find all objects matching equality filters within a schema.
	 *
	 * @param array<string, mixed> $config The findAll config.
	 * @param bool $_rbac Unused.
	 * @param bool $_multitenancy Unused.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$filters = ($config['filters'] ?? []);
		$schema = (string)($filters['schema'] ?? '');
		unset($filters['register'], $filters['schema']);

		$rows = array_values($this->tables[$schema] ?? []);
		foreach ($filters as $key => $value) {
			$rows = array_values(
				array_filter($rows,
					static fn (array $row): bool => (($row[$key] ?? null) === $value)
				)
			);
		}

		$limit = (int)($config['limit'] ?? 0);
		if ($limit > 0) {
			$rows = array_slice($rows, 0, $limit);
		}

		return $rows;
	}//end findAll()

	/**
	 * Upsert an object into a schema table.
	 *
	 * @param array<string, mixed>|object $object The payload.
	 * @param array<string, mixed>|null $extend Unused.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param string|null $uuid Update target, or null to create.
	 * @param bool $_rbac Unused.
	 * @param bool $_multitenancy Unused.
	 * @param bool $silent Unused.
	 * @param array<string, mixed>|null $uploadedFiles Unused.
	 * @param object|null $currentUser Unused.
	 *
	 * @return array<string, mixed>|object
	 */
	public function saveObject(
		array|ObjectEntity $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		$extend = $options->extend ?? [];
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$silent = $options->policy->silent ?? false;
		$_validation = $options->policy->validation ?? true;
		$uploadedFiles = $options->uploadedFiles;
		$currentUser = $options->actor->currentUser;
		$failIfExists = $options->policy->failIfExists ?? false;
		$_unowned = $options->actor->unowned ?? false;
		$_dedupOverride = $options->policy->dedupOverride ?? false;
		$_owner = $options->actor->owner;
		$schemaKey = (string)$schema;
		$payload = (array)$object;

		$key = $uuid;
		if ($key === null || $key === '') {
			$this->sequence++;
			$key = 'obj-' . $this->sequence;
		}

		$payload['@self'] = ['id' => $key];
		$this->tables[$schemaKey][$key] = $payload;

		// The contract returns an entity, not the payload. Wrapping here keeps
		// the fake's own storage array-shaped (which every seed() and read in
		// this file depends on) while handing callers what ObjectService now
		// hands them.
		$entity = new ObjectEntity();
		$entity->setUuid($key);
		$entity->setObject($payload);

		return $entity;
	}//end saveObject()

	/**
	 * Delete an object from a schema table.
	 *
	 * ⚠️ THE SIGNATURE IS THE CONTRACT, AND IT MOVED. This fake extends
	 * `OCA\OpenRegister\Service\ObjectService`, so PHP checks compatibility at
	 * CLASS-LOAD time — a drifted signature is a fatal that kills the whole
	 * PHPUnit process before one test runs, which is why the failure reads
	 * "Process completed with exit code 255" with no test output at all:
	 *
	 *   Declaration of ...LoyaltyObjectStoreFake::deleteObject(...) must be
	 *   compatible with ...ObjectService::deleteObject(..., bool $_rbac = true,
	 *   bool $_multitenancy = true, bool $_retentionSweep = false,
	 *   ?IUser $currentUser = null, bool $permanent = false)
	 *
	 * The five trailing parameters are accepted and ignored on purpose: this fake
	 * is an in-memory table, so there is no RBAC, tenancy, retention sweep or
	 * soft-delete for them to steer. Declaring them keeps the fake loadable AND
	 * keeps it honest — a caller that passes `permanent: true` here gets the same
	 * removal it would get from a real store, because for a plain array they are
	 * the same operation.
	 *
	 * @param string $uuid The object UUID.
	 * @param string|int|null $register Unused.
	 * @param string|int|null $schema The schema key.
	 * @param bool $_rbac Unused — no authorization layer in an in-memory table.
	 * @param bool $_multitenancy Unused — no tenancy layer in an in-memory table.
	 * @param bool $_retentionSweep Unused — the fake keeps no retention state.
	 * @param IUser|null $currentUser Unused — no acting identity to impersonate.
	 * @param bool $permanent Unused — the fake has no soft-delete, so every
	 *                        removal is already permanent.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Every parameter after
	 *   `$schema` exists to satisfy the parent's signature; see the note above.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Same — the flags are the
	 *   parent's, not this fake's design.
	 */
	public function deleteObject(
		ObjectDeletion|PublishedObjectDeletion $deletion,
		bool $_rbac = true,
		bool $_multitenancy = true,
		bool $_retentionSweep = false
	): bool {
		$uuid = $deletion->uuid;
		$register = $deletion->target->register;
		$schema = $deletion->target->schema;
		$currentUser = $deletion->currentUser;
		$permanent = $deletion->permanent ?? false;
		unset($this->tables[(string)$schema][$uuid]);
		return true;
	}//end deleteObject()
}//end class
