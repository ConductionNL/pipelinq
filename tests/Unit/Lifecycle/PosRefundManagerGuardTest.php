<?php

/**
 * Unit tests for PosRefundManagerGuard.
 *
 * Covers the manager gate and the over-refund cap on `complete`: missing or
 * unknown original receipt, missing configuration, the sum of sibling
 * completed refunds (excluding the refund itself), the cent tolerance and the
 * fail-closed path when the sibling lookup throws.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Lifecycle\PosRefundManagerGuard;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A minimal ObjectService fake for the refund guard.
 */
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class RefundGuardFakeObjectService {
	/**
	 * Transactions by id.
	 *
	 * @var array<string,mixed>
	 */
	public array $transactions = [];

	/**
	 * Completed refunds returned by findAll.
	 *
	 * @var array<int,mixed>
	 */
	public array $refunds = [];

	/**
	 * Exception findAll throws, if any.
	 *
	 * @var \Throwable|null
	 */
	public ?\Throwable $findAllFailure = null;

	/**
	 * Recorded find() arguments.
	 *
	 * @var array<int,array<string,string>>
	 */
	public array $findCalls = [];

	/**
	 * Recorded findAll() configs.
	 *
	 * @var array<int,array>
	 */
	public array $findAllCalls = [];

	/**
	 * Find one object.
	 *
	 * @param string $id       The id.
	 * @param string $register The register.
	 * @param string $schema   The schema.
	 *
	 * @return mixed The object or null.
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
		$register = $options?->register;
		$schema = $options?->schema;
		$this->findCalls[] = ['id' => $id, 'register' => $register, 'schema' => $schema];
		if ($id === 'throws') {
			throw new RuntimeException('lookup failed');
		}

		return ($this->transactions[$id] ?? null);
	}//end find()

	/**
	 * Find objects.
	 *
	 * @param array $config The query.
	 *
	 * @return array The refunds.
	 */
	public function findAll(array $config): array {
		$this->findAllCalls[] = $config;
		if ($this->findAllFailure !== null) {
			throw $this->findAllFailure;
		}

		return $this->refunds;
	}//end findAll()
}//end class

#[CoversClass(\OCA\Pipelinq\Lifecycle\PosRefundManagerGuard::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\PosAccessPolicy::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\ConfiguredGroupGate::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\ConfiguredGroup::class)]
#[UsesClass(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class PosRefundManagerGuardTest extends TestCase {

	/**
	 * App config values.
	 *
	 * @var array<string,string>
	 */
	private array $config = [
		'register'              => 'reg',
		'posTransaction_schema' => 'tx',
		'posRefund_schema'      => 'refund',
		'pos_manager_group'     => 'pos-managers',
	];

	/**
	 * The fake ObjectService.
	 *
	 * @var RefundGuardFakeObjectService
	 */
	private RefundGuardFakeObjectService $objects;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = new RefundGuardFakeObjectService();
		$this->objects->transactions['tx-1'] = ['id' => 'tx-1', 'total' => 100.0];
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the guard; `manager` is in the manager group, `clerk` is not.
	 *
	 * @return PosRefundManagerGuard The guard.
	 */
	private function guard(): PosRefundManagerGuard {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => ($uid === 'manager' && $group === 'pos-managers')
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($this->objects);

		return new PosRefundManagerGuard(
			policy: new PosAccessPolicy(appConfig: $appConfig, groupManager: $groupManager),
			container: $container,
			appConfig: $appConfig,
			logger: $this->logger,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end guard()

	/**
	 * A non-manager is refused before anything is looked up.
	 *
	 * @return void
	 */
	public function testNonManagerIsDenied(): void {
		$result = $this->guard()->check(['originalTransaction' => 'tx-1', 'refundAmount' => 1], 'complete', 'clerk');

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'Alleen een beheerder mag een retour verwerken.', actual: $result->getMessage());
		$this->assertSame(expected: [], actual: $this->objects->findCalls);
	}//end testNonManagerIsDenied()

	/**
	 * A manager passes any action other than complete without a cap check.
	 *
	 * @return void
	 */
	public function testManagerPassesNonCompleteActions(): void {
		$result = $this->guard()->check(['refundAmount' => 999], 'cancel', 'manager');

		$this->assertTrue(condition: $result->isAllowed());
		$this->assertSame(expected: [], actual: $this->objects->findCalls);
	}//end testManagerPassesNonCompleteActions()

	/**
	 * Completing without an original receipt is refused.
	 *
	 * @return void
	 */
	public function testCompleteWithoutOriginalTransactionIsDenied(): void {
		$result = $this->guard()->check(['refundAmount' => 1], 'complete', 'manager');

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'Originele kassabon ontbreekt; retour kan niet worden bevestigd.', actual: $result->getMessage());
	}//end testCompleteWithoutOriginalTransactionIsDenied()

	/**
	 * An unknown, unreadable or unconfigured original receipt is refused.
	 *
	 * @return void
	 */
	public function testCompleteWithUnresolvableOriginalIsDenied(): void {
		$expected = 'Originele kassabon niet gevonden. Kan retour niet verwerken.';

		$unknown = $this->guard()->check(['originalTransaction' => 'nope'], 'complete', 'manager');
		$this->assertFalse(condition: $unknown->isAllowed());
		$this->assertSame(expected: $expected, actual: $unknown->getMessage());
		$this->assertSame(expected: ['id' => 'nope', 'register' => 'reg', 'schema' => 'tx'], actual: $this->objects->findCalls[0]);

		$throws = $this->guard()->check(['originalTransaction' => 'throws'], 'complete', 'manager');
		$this->assertSame(expected: $expected, actual: $throws->getMessage());

		$this->config['posTransaction_schema'] = '';
		$calls = count($this->objects->findCalls);
		$unconfigured = $this->guard()->check(['originalTransaction' => 'tx-1'], 'complete', 'manager');
		$this->assertSame(expected: $expected, actual: $unconfigured->getMessage());
		$this->assertCount(expectedCount: $calls, haystack: $this->objects->findCalls);
	}//end testCompleteWithUnresolvableOriginalIsDenied()

	/**
	 * A refund within the original total is allowed; siblings are queried with the exact filters.
	 *
	 * @return void
	 */
	public function testRefundWithinTheOriginalTotalIsAllowed(): void {
		$this->objects->refunds = [
			['id' => 'r-old', 'refundAmount' => 30, 'totalTax' => 6.3],
		];

		$result = $this->guard()->check(
			['id' => 'r-new', 'originalTransaction' => 'tx-1', 'refundAmount' => 50, 'totalTax' => 10.5],
			'complete',
			'manager'
		);

		$this->assertTrue(condition: $result->isAllowed());
		$this->assertSame(
			expected: [
				[
					'filters' => [
						'register'            => 'reg',
						'schema'              => 'refund',
						'originalTransaction' => 'tx-1',
						'status'              => 'completed',
					],
				],
			],
			actual: $this->objects->findAllCalls
		);
	}//end testRefundWithinTheOriginalTotalIsAllowed()

	/**
	 * Siblings plus this refund above the original total are refused with both amounts.
	 *
	 * @return void
	 */
	public function testRefundsAboveTheOriginalTotalAreDenied(): void {
		$this->objects->refunds = [
			['id' => 'r-old', 'refundAmount' => 50, 'totalTax' => 10],
			['uuid' => 'r-older', 'refundAmount' => 1000, 'totalTax' => 0],
		];

		$result = $this->guard()->check(
			['id' => 'r-new', 'originalTransaction' => 'tx-1', 'refundAmount' => 40, 'totalTax' => 0],
			'complete',
			'manager'
		);

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(
			expected: 'Retourvolume (€1.100,00) overschrijdt originele totaal (€100,00).',
			actual: $result->getMessage()
		);
	}//end testRefundsAboveTheOriginalTotalAreDenied()

	/**
	 * The refund being completed is not counted twice when it is already among the siblings.
	 *
	 * @return void
	 */
	public function testTheRefundItselfIsExcludedFromTheSiblingSum(): void {
		$this->objects->refunds = [
			['uuid' => 'r-self', 'refundAmount' => 80, 'totalTax' => 0],
		];

		$result = $this->guard()->check(
			['uuid' => 'r-self', 'originalTransaction' => 'tx-1', 'refundAmount' => 80, 'totalTax' => 0],
			'complete',
			'manager'
		);

		$this->assertTrue(condition: $result->isAllowed());
	}//end testTheRefundItselfIsExcludedFromTheSiblingSum()

	/**
	 * Exceeding the total by at most one cent is tolerated; more is not.
	 *
	 * @return void
	 */
	public function testOneCentToleranceOnTheCap(): void {
		$within = $this->guard()->check(
			['id' => 'r', 'originalTransaction' => 'tx-1', 'refundAmount' => 100.0, 'totalTax' => 0.01],
			'complete',
			'manager'
		);
		$this->assertTrue(condition: $within->isAllowed());

		$over = $this->guard()->check(
			['id' => 'r', 'originalTransaction' => 'tx-1', 'refundAmount' => 100.0, 'totalTax' => 0.02],
			'complete',
			'manager'
		);
		$this->assertFalse(condition: $over->isAllowed());
	}//end testOneCentToleranceOnTheCap()

	/**
	 * A failing sibling lookup is logged and fails closed.
	 *
	 * @return void
	 */
	public function testSiblingLookupFailureFailsClosed(): void {
		$this->objects->findAllFailure = new RuntimeException('db down');
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Pipelinq: refund guard could not sum completed refunds (fail closed)',
				['exception' => 'db down', 'transaction' => 'tx-1']
			);

		$result = $this->guard()->check(
			['id' => 'r', 'originalTransaction' => 'tx-1', 'refundAmount' => 1],
			'complete',
			'manager'
		);

		$this->assertFalse(condition: $result->isAllowed());
	}//end testSiblingLookupFailureFailsClosed()

	/**
	 * Without a refund schema the sibling sum is unknowable and the refund is refused.
	 *
	 * @return void
	 */
	public function testMissingRefundSchemaFailsClosed(): void {
		$this->config['posRefund_schema'] = '';

		$result = $this->guard()->check(
			['id' => 'r', 'originalTransaction' => 'tx-1', 'refundAmount' => 1],
			'complete',
			'manager'
		);

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: [], actual: $this->objects->findAllCalls);
	}//end testMissingRefundSchemaFailsClosed()

	/**
	 * A till user refunds 12 euros below a 25 euro limit on their own transaction.
	 *
	 * @return void
	 */
	public function testATillUserRefundsBelowTheLimit(): void {
		$this->config['pos.refund_limit'] = '25';
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';

		$result = $this->guard()->check(['id' => 'r1', 'originalTransaction' => 'tx-1', 'refundAmount' => 10, 'totalTax' => 2], 'complete', 'clerk');

		$this->assertTrue(condition: $result->isAllowed());
		$this->assertSame(expected: [['id' => 'tx-1', 'register' => 'reg', 'schema' => 'tx']], actual: $this->objects->findCalls);
		$this->assertCount(expectedCount: 1, haystack: $this->objects->findAllCalls);
	}//end testATillUserRefundsBelowTheLimit()

	/**
	 * A refund exactly at the limit needs no manager.
	 *
	 * @return void
	 */
	public function testARefundAtTheLimitNeedsNoManager(): void {
		$this->config['pos.refund_limit'] = '25,50';
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';

		$result = $this->guard()->check(['originalTransaction' => 'tx-1', 'refundAmount' => 21.07, 'totalTax' => 4.43], 'complete', 'clerk');

		$this->assertTrue(condition: $result->isAllowed());
	}//end testARefundAtTheLimitNeedsNoManager()

	/**
	 * Above the limit the till user is refused before any lookup, and a manager can complete it.
	 *
	 * @return void
	 */
	public function testAboveTheLimitAManagerApproves(): void {
		$this->config['pos.refund_limit'] = '25';
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';
		$refund = ['originalTransaction' => 'tx-1', 'refundAmount' => 33.06, 'totalTax' => 6.94];

		$denied = $this->guard()->check($refund, 'complete', 'clerk');
		$this->assertFalse(condition: $denied->isAllowed());
		$this->assertSame(expected: 'Een retour boven €25,00 moet een beheerder verwerken.', actual: $denied->getMessage());
		$this->assertSame(expected: [], actual: $this->objects->findCalls);

		$this->assertTrue(condition: $this->guard()->check($refund, 'complete', 'manager')->isAllowed());
	}//end testAboveTheLimitAManagerApproves()

	/**
	 * With no limit, or one that is no amount, every refund needs a manager.
	 *
	 * @return void
	 */
	public function testNoUsableLimitKeepsEveryRefundWithAManager(): void {
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';
		$refund = ['originalTransaction' => 'tx-1', 'refundAmount' => 2];

		foreach (['', '  ', 'abc', '-5'] as $limit) {
			$this->config['pos.refund_limit'] = $limit;
			$result = $this->guard()->check($refund, 'complete', 'clerk');

			$this->assertFalse(condition: $result->isAllowed(), message: "limit '{$limit}'");
			$this->assertSame(expected: 'Alleen een beheerder mag een retour verwerken.', actual: $result->getMessage());
			$this->assertNull(actual: $this->guard()->refundLimit());
		}

		$this->assertSame(expected: [], actual: $this->objects->findCalls);
	}//end testNoUsableLimitKeepsEveryRefundWithAManager()

	/**
	 * Rejecting a refund stays a manager's, whatever the limit.
	 *
	 * @return void
	 */
	public function testRejectStaysWithAManager(): void {
		$this->config['pos.refund_limit'] = '25';
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';

		$result = $this->guard()->check(['originalTransaction' => 'tx-1', 'refundAmount' => 2], 'reject', 'clerk');

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'Alleen een beheerder mag een retour verwerken.', actual: $result->getMessage());
	}//end testRejectStaysWithAManager()

	/**
	 * Within the limit the till user must still be allowed to act on the transaction.
	 *
	 * @return void
	 */
	public function testATillUserWithoutAccessToTheTransactionIsRefused(): void {
		$this->config['pos.refund_limit'] = '25';
		$this->objects->transactions['tx-1']['cashier'] = 'someone-else';

		$result = $this->guard()->check(['originalTransaction' => 'tx-1', 'refundAmount' => 5], 'complete', 'clerk');

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'Je mag deze kassabon niet terugboeken.', actual: $result->getMessage());
		$this->assertSame(expected: [], actual: $this->objects->findAllCalls);
	}//end testATillUserWithoutAccessToTheTransactionIsRefused()

	/**
	 * Within the limit the till user needs an original transaction that exists.
	 *
	 * @return void
	 */
	public function testATillUserRefundWithoutItsTransactionIsRefused(): void {
		$this->config['pos.refund_limit'] = '25';

		$missing = $this->guard()->check(['refundAmount' => 5], 'complete', 'clerk');
		$this->assertSame(expected: 'Originele kassabon ontbreekt; retour kan niet worden bevestigd.', actual: $missing->getMessage());

		$unknown = $this->guard()->check(['originalTransaction' => 'tx-404', 'refundAmount' => 5], 'complete', 'clerk');
		$this->assertFalse(condition: $unknown->isAllowed());
		$this->assertSame(expected: 'Originele kassabon niet gevonden. Kan retour niet verwerken.', actual: $unknown->getMessage());
	}//end testATillUserRefundWithoutItsTransactionIsRefused()

	/**
	 * The over-refund cap still applies to a till user's refund below the limit.
	 *
	 * @return void
	 */
	public function testTheCapStillAppliesBelowTheLimit(): void {
		$this->config['pos.refund_limit'] = '25';
		$this->objects->transactions['tx-1']['cashier'] = 'clerk';
		$this->objects->refunds = [['id' => 'earlier', 'refundAmount' => 90, 'totalTax' => 0]];

		$result = $this->guard()->check(['id' => 'r2', 'originalTransaction' => 'tx-1', 'refundAmount' => 12], 'complete', 'clerk');

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'Retourvolume (€102,00) overschrijdt originele totaal (€100,00).', actual: $result->getMessage());
		$this->assertCount(expectedCount: 1, haystack: $this->objects->findCalls);
	}//end testTheCapStillAppliesBelowTheLimit()
}//end class
