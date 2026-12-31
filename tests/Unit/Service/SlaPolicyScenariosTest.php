<?php

/**
 * The policy-resolution scenarios of the SLA engine, one test each.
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
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BusinessHoursCalculator;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SlaEngineService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Policy resolution as the spec words it: tier, scope, priority and validFrom.
 *
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\SlaEngineService::class)]
#[CoversClass(\OCA\Pipelinq\Service\Sla\SlaPolicyQuery::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class SlaPolicyScenariosTest extends TestCase {

	/**
	 * Gold tier beats the wildcard baseline for a gold customer.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-gold-tier-policy-selected-over-baseline
	 *
	 * @return void
	 */
	public function testGoldTierPolicyIsSelectedOverTheBaseline(): void {
		$engine = $this->engine(
			[
				['id' => 'baseline', 'name' => 'baseline', 'appliesTo' => 'request', 'customerTier' => '*', 'priority' => 100],
				['id' => 'gold', 'name' => 'gold', 'appliesTo' => 'request', 'customerTier' => 'gold', 'priority' => 10],
			]
		);

		$chosen = $engine->resolvePolicyForObject('request', 'obj-1', ['tier' => 'gold']);

		$this->assertSame('gold', ($chosen['id'] ?? null));
	}//end testGoldTierPolicyIsSelectedOverTheBaseline()

	/**
	 * Of two equally specific policies, the lower priority number wins, whatever the register order.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-gold-tier-policy-selected-over-baseline
	 *
	 * @return void
	 */
	public function testTheLowerPriorityNumberWinsBetweenEquallySpecificPolicies(): void {
		$urgent = ['id' => 'urgent', 'name' => 'urgent', 'appliesTo' => 'request', 'priority' => 10];
		$slow = ['id' => 'slow', 'name' => 'slow', 'appliesTo' => 'request', 'priority' => 100];

		foreach ([[$urgent, $slow], [$slow, $urgent]] as $order) {
			$chosen = $this->engine($order)->resolvePolicyForObject('request', 'obj-1', ['tier' => 'gold']);
			$this->assertSame('urgent', ($chosen['id'] ?? null));
		}
	}//end testTheLowerPriorityNumberWinsBetweenEquallySpecificPolicies()

	/**
	 * A customer without a tier gets the baseline policy, without an error.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-baseline-policy-selected-when-no-tier-match
	 *
	 * @return void
	 */
	public function testBaselinePolicyIsSelectedWhenTheCustomerHasNoTier(): void {
		$engine = $this->engine(
			[
				['id' => 'baseline', 'name' => 'baseline', 'appliesTo' => 'request', 'customerTier' => '*', 'priority' => 100],
				['id' => 'gold', 'name' => 'gold', 'appliesTo' => 'request', 'customerTier' => 'gold', 'priority' => 10],
			]
		);

		$chosen = $engine->resolvePolicyForObject('request', 'obj-1', []);

		$this->assertSame('baseline', ($chosen['id'] ?? null));
	}//end testBaselinePolicyIsSelectedWhenTheCustomerHasNoTier()

	/**
	 * Of two policies equal on priority and tier, the newest validFrom wins.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-tie-breaking-by-validfrom-date
	 *
	 * @return void
	 */
	public function testTheNewestValidFromWinsATie(): void {
		$older = ['id' => 'older', 'name' => 'older', 'appliesTo' => 'request', 'priority' => 50, 'validFrom' => '2026-05-19T00:00:00Z'];
		$newer = ['id' => 'newer', 'name' => 'newer', 'appliesTo' => 'request', 'priority' => 50, 'validFrom' => '2026-05-20T00:00:00Z'];

		foreach ([[$older, $newer], [$newer, $older]] as $order) {
			$chosen = $this->engine($order)->resolvePolicyForObject('request', 'obj-1', []);
			$this->assertSame('newer', ($chosen['id'] ?? null));
		}
	}//end testTheNewestValidFromWinsATie()

	/**
	 * A policy scoped to the customer's contract beats one scoped to its organisation.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#scenario-per-customer-override-scope
	 *
	 * @return void
	 */
	public function testAContractScopeBeatsAnOrganisationScope(): void {
		$engine = $this->engine(
			[
				['id' => 'org', 'name' => 'org', 'appliesTo' => 'request', 'customerTier' => 'gold', 'priority' => 50, 'customerScope' => ['organisationIds' => ['X']]],
				['id' => 'contract', 'name' => 'contract', 'appliesTo' => 'request', 'customerTier' => 'gold', 'priority' => 50, 'customerScope' => ['contractIds' => ['Y']]],
			]
		);

		$chosen = $engine->resolvePolicyForObject('request', 'obj-1', ['tier' => 'gold', 'organisationId' => 'X', 'contractId' => 'Y']);

		$this->assertSame('contract', ($chosen['id'] ?? null));
	}//end testAContractScopeBeatsAnOrganisationScope()

	/**
	 * An engine whose policy register holds the given policies.
	 *
	 * @param array<int, array<string, mixed>> $rows The policy rows.
	 *
	 * @return SlaEngineService
	 */
	private function engine(array $rows): SlaEngineService {
		$config = ['sla_register' => 'sla', 'sla_policy_schema' => 'policy'];
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$objects = new class ($rows) {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $rows The rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * The rows.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return $this->rows;
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new SlaEngineService(
			holidays: $this->createMock(originalClassName: HolidayCalendarService::class),
			businessHours: $this->createMock(originalClassName: BusinessHoursCalculator::class),
			container: $container,
			appConfig: $appConfig,
			notifications: $this->createMock(originalClassName: INotificationManager::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end engine()
}//end class
