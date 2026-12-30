<?php

/**
 * Unit tests for ContractSlaScope.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\Quote\ContractSlaScope;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A signed contract joins the scope of a contract-scoped SLA policy, and only that.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\ContractSlaScope::class)]
final class ContractSlaScopeTest extends TestCase {

	/**
	 * A contract-scoped policy gains the contract once.
	 *
	 * @return void
	 */
	public function testContractScopedPolicyGainsTheContract(): void {
		$policy = ['name' => 'Zuiddrecht', 'customerScope' => ['contractIds' => ['c-1']]];

		$scoped = ContractSlaScope::scopedTo(policy: $policy, contractId: 'c-2');

		$this->assertSame(['c-1', 'c-2'], $scoped['customerScope']['contractIds']);
		$this->assertNotSame('', $scoped['justification']);
		$this->assertNull(ContractSlaScope::scopedTo(policy: $scoped, contractId: 'c-2'));
	}//end testContractScopedPolicyGainsTheContract()

	/**
	 * A policy without a scope, or scoped to organisations only, is left as it is.
	 *
	 * @return void
	 */
	public function testOtherPoliciesAreLeftAlone(): void {
		$this->assertNull(ContractSlaScope::scopedTo(policy: ['name' => 'Baseline'], contractId: 'c-2'));
		$this->assertNull(ContractSlaScope::scopedTo(policy: ['customerScope' => ['organisationIds' => ['o-1']]], contractId: 'c-2'));
		$this->assertNull(ContractSlaScope::scopedTo(policy: ['customerScope' => ['contractIds' => ['c-1']]], contractId: ''));
	}//end testOtherPoliciesAreLeftAlone()

	/**
	 * activate() reads the quote's policy and stores it with the contract.
	 *
	 * @return void
	 */
	public function testActivateStoresThePolicy(): void {
		$policy = new ObjectEntity();
		$policy->setObject(['id' => 'p-1', 'customerScope' => ['contractIds' => ['c-1']]]);

		$saved   = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($policy);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved): ObjectEntity {
				$saved = $object;
				return new ObjectEntity();
			}
		);

		$this->assertTrue($this->scope(objects: $objects)->activate(quote: ['slaPolicy' => 'p-1'], contractId: 'c-2'));
		$this->assertSame(['c-1', 'c-2'], $saved['customerScope']['contractIds']);
	}//end testActivateStoresThePolicy()

	/**
	 * A quote without a policy stores nothing.
	 *
	 * @return void
	 */
	public function testQuoteWithoutPolicyStoresNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$objects->expects($this->never())->method('saveObject');

		$this->assertFalse($this->scope(objects: $objects)->activate(quote: [], contractId: 'c-2'));
	}//end testQuoteWithoutPolicyStoresNothing()

	/**
	 * The scope with configured SLA ids.
	 *
	 * @param ObjectServiceInterface $objects The store double.
	 *
	 * @return ContractSlaScope
	 */
	private function scope(ObjectServiceInterface $objects): ContractSlaScope {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['sla_register' => 'r-sla', 'sla_policy_schema' => 's-pol'][$key] ?? $default
		);

		return new ContractSlaScope(objects: $objects, appConfig: $config);
	}//end scope()
}//end class
