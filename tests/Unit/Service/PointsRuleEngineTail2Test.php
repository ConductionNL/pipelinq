<?php

/**
 * Tail tests for PointsRuleEngine: validity windows, odd conditions and unreadable timestamps.
 *
 * @category Test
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
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\PointsRuleEngine;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Rules outside their window are skipped; a garbled timestamp falls back to now.
 *
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-002
 */
#[CoversClass(\OCA\Pipelinq\Service\PointsRuleEngine::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class PointsRuleEngineTail2Test extends TestCase {

	/**
	 * An engine over a fixed list of rules.
	 *
	 * @param array<int, array<string, mixed>> $rules The stored rules.
	 *
	 * @return PointsRuleEngine
	 */
	private function engine(array $rules=[]): PointsRuleEngine {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => (['register' => 'r', 'pointsRule_schema' => 's'][$key] ?? $default)
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn($rules);

		return new PointsRuleEngine(
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			objectService: $objects
		);
	}//end engine()

	/**
	 * Only the rules whose window holds the context's date match; a non-array condition matches everything.
	 *
	 * @return void
	 */
	public function testValidityWindowAndNonArrayCondition(): void {
		$engine = $this->engine(
			[
				['name' => 'future', 'validFrom' => '2026-07-01'],
				['name' => 'expired', 'validTo' => '2026-05-31'],
				['name' => 'inside', 'validFrom' => '2026-06-01', 'validTo' => '2026-06-30', 'priority' => 3],
				['name' => 'odd-condition', 'condition' => 'not an array'],
			]
		);

		$matches = $engine->evaluateRules(programmeId: 'p', trigger: 'purchase', context: ['timestamp' => '2026-06-15T12:00:00Z']);

		$this->assertSame(['inside', 'odd-condition'], array_column($matches, 'name'));
	}//end testValidityWindowAndNonArrayCondition()

	/**
	 * A garbled timestamp is read as now for the day-of-week check.
	 *
	 * @return void
	 */
	public function testGarbledTimestampMeansTodayForDayOfWeek(): void {
		$today = strtolower((new DateTimeImmutable('now'))->format('l'));
		$engine = $this->engine();

		$this->assertTrue($engine->evaluateCondition(condition: ['dayOfWeek' => [ucfirst($today)]], context: ['timestamp' => 'not-a-date']));
		$this->assertFalse($engine->evaluateCondition(condition: ['dayOfWeek' => ['noday']], context: ['timestamp' => 'not-a-date']));
	}//end testGarbledTimestampMeansTodayForDayOfWeek()

	/**
	 * A garbled timestamp is read as now for the time-range check; a range without one dash always passes.
	 *
	 * @return void
	 */
	public function testTimeRangeFallbacks(): void {
		$engine = $this->engine();

		$this->assertTrue($engine->evaluateCondition(condition: ['timeRange' => '00:00-23:59'], context: ['timestamp' => 'not-a-date']));
		$this->assertFalse($engine->evaluateCondition(condition: ['timeRange' => '25:00-26:00'], context: ['timestamp' => 'not-a-date']));
		$this->assertTrue($engine->evaluateCondition(condition: ['timeRange' => 'all day'], context: ['timestamp' => '2026-06-15T03:00:00Z']));
		$this->assertTrue($engine->evaluateCondition(condition: ['timeRange' => '01-02-03'], context: ['timestamp' => '2026-06-15T03:00:00Z']));
	}//end testTimeRangeFallbacks()
}//end class
