<?php

/**
 * Unit tests for LoyaltyEngineService: programme lookup guards and period buckets.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\LoyaltyAccountService;
use OCA\Pipelinq\Service\LoyaltyEngineService;
use OCA\Pipelinq\Service\PointsLedgerService;
use OCA\Pipelinq\Service\PointsRuleEngine;
use OCA\Pipelinq\Service\TierService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Programme lookup guards and the period buckets the max-per-period rule counts from.
 */
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyEngineService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Loyalty\LoyaltyPurchase::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class LoyaltyEngineServiceTest extends TestCase {

	/**
	 * Build the engine.
	 *
	 * @param string                 $register The configured register.
	 * @param ObjectServiceInterface $objects  The object service.
	 *
	 * @return LoyaltyEngineService
	 */
	private function engine(string $register, ObjectServiceInterface $objects): LoyaltyEngineService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => $register,
				'loyaltyProgramme_schema' => 'schema-programme',
				default => $default,
			}
		);

		return new LoyaltyEngineService(
			appConfig: $appConfig,
			accountService: $this->createMock(originalClassName: LoyaltyAccountService::class),
			ledgerService: $this->createMock(originalClassName: PointsLedgerService::class),
			ruleEngine: $this->createMock(originalClassName: PointsRuleEngine::class),
			tierService: $this->createMock(originalClassName: TierService::class),
			eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects,
		);
	}//end engine()

	/**
	 * Without a configured register no programme is looked up.
	 *
	 * @return void
	 */
	public function testNoRegisterProcessesNoProgramme(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');

		$engine = $this->engine(register: '', objects: $objects);

		$this->assertSame(expected: [], actual: $engine->processPosTransaction(customerId: 'cust-1', transaction: ['amount' => 10]));
	}//end testNoRegisterProcessesNoProgramme()

	/**
	 * A failing programme lookup yields no results rather than an exception.
	 *
	 * @return void
	 */
	public function testAFailingProgrammeLookupProcessesNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->willThrowException(new RuntimeException('down'));

		$engine = $this->engine(register: 'reg-1', objects: $objects);

		$this->assertSame(expected: [], actual: $engine->processPosTransaction(customerId: 'cust-1', transaction: ['amount' => 10]));
	}//end testAFailingProgrammeLookupProcessesNothing()

	/**
	 * Programmes are read for the configured register and schema: active ones only, one page of 200.
	 *
	 * @return void
	 */
	public function testOnlyActiveProgrammesOfTheConfiguredSchemaAreRead(): void {
		$asked   = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$asked = $config;
				return [];
			}
		);

		$engine = $this->engine(register: 'reg-1', objects: $objects);

		$this->assertSame(expected: [], actual: $engine->processPosTransaction(customerId: 'cust-1', transaction: ['amount' => 10]));
		$this->assertSame(
			expected: ['filters' => ['status' => 'active', 'register' => 'reg-1', 'schema' => 'schema-programme'], 'limit' => 200],
			actual: $asked
		);
	}//end testOnlyActiveProgrammesOfTheConfiguredSchemaAreRead()

	/**
	 * Month and year buckets start at the first day of the month and of January, at midnight UTC.
	 *
	 * @return void
	 */
	public function testPeriodStartForMonthAndYear(): void {
		$engine = $this->engine(register: 'reg-1', objects: $this->createMock(originalClassName: ObjectServiceInterface::class));
		$method = new ReflectionMethod($engine, 'periodStart');
		$now    = new DateTimeImmutable('now', new DateTimeZone('UTC'));

		$month = new DateTimeImmutable($method->invoke($engine, 'month'));
		$year  = new DateTimeImmutable($method->invoke($engine, 'year'));

		$this->assertSame(expected: $now->format('Y-m-01 00:00:00'), actual: $month->format('Y-m-d H:i:s'));
		$this->assertSame(expected: $now->format('Y-01-01 00:00:00'), actual: $year->format('Y-m-d H:i:s'));
	}//end testPeriodStartForMonthAndYear()
}//end class
