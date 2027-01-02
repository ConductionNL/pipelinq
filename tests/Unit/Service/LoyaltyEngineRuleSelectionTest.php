<?php

/**
 * Rule selection, rule conditions and the tier multiplier of a POS credit,
 * through the real rule engine and tier service.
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
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-points-credit-on-transaction-req-loy-002
 * @spec openspec/specs/loyalty-program/spec.md#requirement-tier-reclassification-req-loy-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Loyalty\LedgerOrigin;
use OCA\Pipelinq\Service\Loyalty\PointsPosting;
use OCA\Pipelinq\Service\LoyaltyAccountService;
use OCA\Pipelinq\Service\LoyaltyEngineService;
use OCA\Pipelinq\Service\PointsLedgerService;
use OCA\Pipelinq\Service\PointsRuleEngine;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TierService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * processPosTransaction over a real PointsRuleEngine and TierService: only the
 * ledger, the account lookup and OpenRegister are faked. Asserts which credit
 * reaches the ledger.
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-points-credit-on-transaction-req-loy-002
 */
class LoyaltyEngineRuleSelectionTest extends TestCase {

	/**
	 * The creditPoints calls: [accountId, amount, ruleId].
	 *
	 * @var array<int, array{0: string, 1: int, 2: ?string}>
	 */
	private array $credits = [];

	/**
	 * Run one POS transaction against one programme with these rules, tiers and account.
	 *
	 * @param array<int, array<string, mixed>> $rules       The programme's points rules.
	 * @param array<string, mixed>             $transaction The POS transaction.
	 * @param array<string, mixed>             $account     Account overrides.
	 * @param array<int, array<string, mixed>> $tiers       The programme's tier rules.
	 *
	 * @return array<int, array<string, mixed>> The engine's answer.
	 */
	private function process(array $rules, array $transaction, array $account = [], array $tiers = []): array {
		$this->credits = [];

		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => [
				'register' => 'reg',
				'loyaltyProgramme_schema' => 'programme',
				'pointsRule_schema' => 'rule',
				'tierRule_schema' => 'tier',
			][$key] ?? $default
		);

		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => [
				'programme' => [['uuid' => 'prog-1', 'status' => 'active']],
				'rule' => $rules,
				'tier' => $tiers,
			][$config['filters']['schema'] ?? ''] ?? []
		);

		$logger = $this->createMock(type: LoggerInterface::class);
		$events = $this->createMock(type: IEventDispatcher::class);

		$accounts = $this->createMock(type: LoyaltyAccountService::class);
		$accounts->method('findAccountByKlantAndProgramme')->willReturn($account + ['uuid' => 'acc-1', 'status' => 'active']);

		$ledger = $this->createMock(type: PointsLedgerService::class);
		$ledger->method('forOperation')->willReturnSelf();
		$ledger->method('getLedgerHistory')->willReturn([]);
		$ledger->method('creditPoints')->willReturnCallback(
			function (PointsPosting $posting, LedgerOrigin $origin): array {
				$this->credits[] = [$posting->accountId, $posting->amount, $origin->ruleId];
				return ['type' => 'credit', 'count' => $posting->amount, 'balanceAfter' => $posting->amount];
			}
		);

		$tierService = $this->getMockBuilder(className: TierService::class)
			->setConstructorArgs([$appConfig, $accounts, $events, $logger, $objects, new RegisterResolverService(appConfig: $appConfig)])
			->onlyMethods(['updateTierIfNeeded'])
			->getMock();
		$tierService->method('updateTierIfNeeded')->willReturn(['from' => null, 'to' => null, 'changed' => false]);

		$engine = new LoyaltyEngineService(
			appConfig: $appConfig,
			accountService: $accounts,
			ledgerService: $ledger,
			ruleEngine: new PointsRuleEngine(appConfig: $appConfig, logger: $logger, objectService: $objects),
			tierService: $tierService,
			eventDispatcher: $events,
			logger: $logger,
			objectService: $objects,
		);

		return $engine->processPosTransaction(customerId: 'anna', transaction: $transaction);
	}//end process()

	/**
	 * REQ-LOY-002-02: on a Tuesday the Tuesday bonus (priority 2, 2 points per
	 * EUR) beats the base rule (priority 1, 1 point per EUR): a EUR 50 purchase
	 * credits 100 points once, under the bonus rule's id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-points-credit-on-transaction-req-loy-002
	 */
	public function testOnlyTheHighestPriorityMatchingRuleIsCredited(): void {
		$rules = [
			['uuid' => 'rule-1', 'priority' => 1, 'formula' => ['type' => 'percentage', 'value' => 1]],
			['uuid' => 'rule-2', 'priority' => 2, 'formula' => ['type' => 'percentage', 'value' => 2], 'condition' => ['dayOfWeek' => 'tuesday']],
		];

		$result = $this->process(rules: $rules, transaction: ['amount' => 50, 'timestamp' => '2026-05-19T10:00:00+00:00', 'posTransactionId' => 'tx-1']);

		$this->assertSame(expected: [['acc-1', 100, 'rule-2']], actual: $this->credits);
		$this->assertSame(expected: 'credited', actual: $result[0]['status']);
		$this->assertSame(expected: 'rule-2', actual: $result[0]['ruleId']);
	}//end testOnlyTheHighestPriorityMatchingRuleIsCredited()

	/**
	 * REQ-LOY-002-03: a rule that excludes the gift-card category awards nothing
	 * for a EUR 30 gift-card purchase; no ledger entry is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-points-credit-on-transaction-req-loy-002
	 */
	public function testAnExcludedCategoryAwardsNoPoints(): void {
		$rules = [
			['uuid' => 'rule-x', 'priority' => 1, 'formula' => ['type' => 'percentage', 'value' => 1], 'condition' => ['excludeCategory' => ['gift-card']]],
		];

		$result = $this->process(rules: $rules, transaction: ['amount' => 30, 'category' => 'gift-card', 'posTransactionId' => 'tx-2']);

		$this->assertSame(expected: [], actual: $this->credits);
		$this->assertSame(expected: 'skipped', actual: $result[0]['status']);
		$this->assertSame(expected: 'no matching rule', actual: $result[0]['reason']);
	}//end testAnExcludedCategoryAwardsNoPoints()

	/**
	 * REQ-LOY-003-03: an account in a tier with pointsMultiplier 1.25 earns 125
	 * points on a EUR 100 purchase under a 1-point-per-EUR rule; the multiplier
	 * comes from the account's currentTierId at transaction time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-tier-reclassification-req-loy-003
	 */
	public function testTheCurrentTiersMultiplierIsApplied(): void {
		$rules = [['uuid' => 'rule-1', 'priority' => 1, 'formula' => ['type' => 'percentage', 'value' => 1]]];
		$tiers = [
			['uuid' => 'tier-silver', 'sequence' => 1, 'benefits' => ['pointsMultiplier' => 1.1]],
			['uuid' => 'tier-gold', 'sequence' => 2, 'benefits' => ['pointsMultiplier' => 1.25]],
		];

		$gold = $this->process(
			rules: $rules,
			transaction: ['amount' => 100, 'posTransactionId' => 'tx-3'],
			account: ['currentTierId' => 'tier-gold'],
			tiers: $tiers
		);
		$this->assertSame(expected: [['acc-1', 125, 'rule-1']], actual: $this->credits);
		$this->assertSame(expected: 1.25, actual: $gold[0]['multiplier']);

		$this->process(
			rules: $rules,
			transaction: ['amount' => 100, 'posTransactionId' => 'tx-4'],
			account: ['currentTierId' => 'tier-silver'],
			tiers: $tiers
		);
		$this->assertSame(expected: [['acc-1', 110, 'rule-1']], actual: $this->credits);
	}//end testTheCurrentTiersMultiplierIsApplied()
}//end class
