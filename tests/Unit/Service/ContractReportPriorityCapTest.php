<?php

/**
 * Pipelinq ContractReportPriorityCapTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\ContractReportPriorityCap;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A client's contract caps the priority of an outage it reports.
 */
class ContractReportPriorityCapTest extends TestCase {

	/**
	 * The cap over a fake object service that answers the given contracts.
	 *
	 * @param array<int, array<string, mixed>>|null $contracts The client's contracts, or null to make the read fail.
	 * @param string                                $register  The configured register.
	 *
	 * @return ContractReportPriorityCap The cap.
	 */
	private function cap(?array $contracts, string $register = 'pipelinq'): ContractReportPriorityCap {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$store = new class ($contracts) {
			/**
			 * The fake object service.
			 *
			 * @param array<int, array<string, mixed>>|null $rows The rows to answer.
			 */
			public function __construct(private readonly ?array $rows) {
			}//end __construct()

			/**
			 * Answer the rows, or fail.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function findAll(array $config): array {
				if ($this->rows === null) {
					throw new RuntimeException('down');
				}

				return $this->rows;
			}//end findAll()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$resolver = $this->createMock(RegisterResolverServiceInterface::class);
		$resolver->method('resolve')->willReturn($register);

		return new ContractReportPriorityCap($config, $container, $resolver, $this->createMock(LoggerInterface::class));
	}//end cap()

	/**
	 * A contract that says `high` files an outage as high, not urgent.
	 *
	 * @return void
	 */
	public function testTheContractCapsThePriority(): void {
		$cap = $this->cap([['status' => 'active', 'highestReportPriority' => 'high']]);

		$this->assertSame('high', $cap->capped('client-1', 'urgent'));
	}//end testTheContractCapsThePriority()

	/**
	 * A cap above the wanted priority never raises it.
	 *
	 * @return void
	 */
	public function testTheCapNeverRaisesThePriority(): void {
		$cap = $this->cap([['status' => 'active', 'highestReportPriority' => 'urgent']]);

		$this->assertSame('normal', $cap->capped('client-1', 'normal'));
	}//end testTheCapNeverRaisesThePriority()

	/**
	 * Without a cap, with no running contract or without a client the outage stays urgent.
	 *
	 * @return void
	 */
	public function testNoCapKeepsUrgent(): void {
		$this->assertSame('urgent', $this->cap([['status' => 'active']])->capped('client-1', 'urgent'));
		$this->assertSame('urgent', $this->cap([])->capped('client-1', 'urgent'));
		$this->assertSame('urgent', $this->cap([['status' => 'active', 'highestReportPriority' => 'low']])->capped('', 'urgent'));
	}//end testNoCapKeepsUrgent()

	/**
	 * Only a running contract counts: a churned one with a cap is ignored.
	 *
	 * @return void
	 */
	public function testOnlyARunningContractCaps(): void {
		$cap = $this->cap(
			[
				['status' => 'churned', 'highestReportPriority' => 'low'],
				['status' => 'expiring', 'highestReportPriority' => 'normal'],
			]
		);

		$this->assertSame('normal', $cap->capped('client-1', 'urgent'));
	}//end testOnlyARunningContractCaps()

	/**
	 * Two running contracts: the more generous cap wins, and one without a cap lifts it.
	 *
	 * @return void
	 */
	public function testTheMoreGenerousContractWins(): void {
		$both = $this->cap(
			[
				['status' => 'active', 'highestReportPriority' => 'low'],
				['status' => 'active', 'highestReportPriority' => 'high'],
			]
		);
		$this->assertSame('high', $both->capped('client-1', 'urgent'));

		$open = $this->cap([['status' => 'active', 'highestReportPriority' => 'low'], ['status' => 'active']]);
		$this->assertSame('urgent', $open->capped('client-1', 'urgent'));
	}//end testTheMoreGenerousContractWins()

	/**
	 * When OpenRegister cannot be read, or the register is unknown, the outage stays urgent.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoreKeepsUrgent(): void {
		$this->assertSame('urgent', $this->cap(null)->capped('client-1', 'urgent'));
		$this->assertSame('urgent', $this->cap([['status' => 'active', 'highestReportPriority' => 'low']], '')->capped('client-1', 'urgent'));
	}//end testAnUnreadableStoreKeepsUrgent()

	/**
	 * A priority that is not a ticket priority is returned as it came.
	 *
	 * @return void
	 */
	public function testAnUnknownPriorityIsLeftAlone(): void {
		$this->assertSame('critical', $this->cap([['status' => 'active', 'highestReportPriority' => 'low']])->capped('client-1', 'critical'));
	}//end testAnUnknownPriorityIsLeftAlone()
}//end class
