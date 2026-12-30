<?php

/**
 * Unit tests for the subtotal and total of a POS transaction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pos-transaction-core/spec.md#scenario-subtotal-reflects-all-lines
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Service\PosTransactionService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The totals panel figures: the subtotal sums every line, the total adds the tax.
 */
class PosTransactionSubtotalTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var PosTransactionService
	 */
	private PosTransactionService $service;

	/**
	 * Build the service with mocked collaborators; computeTotals reads none of them.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$policy = new PosAccessPolicy(
			appConfig: $appConfig,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
		);

		$this->service = new PosTransactionService(
			container: $this->createMock(originalClassName: ContainerInterface::class),
			appConfig: $appConfig,
			policy: $policy,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
		);
	}//end setUp()

	/**
	 * Three lines totalling 6.43, 13.90 and 46.94 give a subtotal of 67.27.
	 *
	 * The lines carry no BTW, so each line total is its net amount and the
	 * scenario's figures hold for the subtotal and the total alike.
	 *
	 * @return void
	 */
	public function testSubtotalSumsEveryLine(): void {
		$totals = $this->service->computeTotals(lines: [
			['quantity' => 1, 'unitPrice' => 6.43, 'taxRate' => 0],
			['quantity' => 2, 'unitPrice' => 6.95, 'taxRate' => 0],
			['quantity' => 1, 'unitPrice' => 46.94, 'taxRate' => 0],
		]);

		self::assertSame(expected: 67.27, actual: $totals['subtotal']);
		self::assertSame(expected: 0.0, actual: $totals['totalTax']);
		self::assertSame(expected: 67.27, actual: $totals['total']);
	}//end testSubtotalSumsEveryLine()

	/**
	 * With BTW on the lines, the total is the subtotal plus the total tax.
	 *
	 * @return void
	 */
	public function testTotalIsSubtotalPlusTax(): void {
		$totals = $this->service->computeTotals(lines: [
			['quantity' => 3, 'unitPrice' => 4.25, 'taxRate' => 9],
			['quantity' => 1, 'unitPrice' => 10.00, 'taxRate' => 21],
			['quantity' => 2, 'unitPrice' => 5.00, 'taxRate' => 0],
		]);

		self::assertSame(expected: 32.75, actual: $totals['subtotal']);
		self::assertSame(expected: 3.25, actual: $totals['totalTax']);
		self::assertSame(expected: round($totals['subtotal'] + $totals['totalTax'], 2), actual: $totals['total']);
		self::assertSame(expected: 36.0, actual: $totals['total']);
	}//end testTotalIsSubtotalPlusTax()
}//end class
