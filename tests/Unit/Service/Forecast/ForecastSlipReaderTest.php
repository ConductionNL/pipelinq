<?php

/**
 * Unit tests for ForecastSlipReader.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Forecast
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Forecast;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Forecast\ForecastSlipReader;
use OCA\Pipelinq\Service\Forecast\ForecastSlipRows;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the slipped-deals read.
 *
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */
#[CoversClass(ForecastSlipReader::class)]
#[UsesClass(ForecastSlipRows::class)]
#[UsesClass(RegisterResolverService::class)]
class ForecastSlipReaderTest extends TestCase {

	/**
	 * A reader over an object service answering these leads, recording the config it was asked with.
	 *
	 * @param callable $answer What findAll answers, given the config
	 * @param bool     $configured Whether the register and lead schema are configured
	 *
	 * @return ForecastSlipReader The reader
	 */
	private function reader(callable $answer, bool $configured=true): ForecastSlipReader {
		$config = $this->createStub(type: IAppConfig::class);
		$config->method(constraint: 'getValueString')->willReturnCallback(
			callback: static function (string $app, string $key, string $default='') use ($configured): string {
				if ($configured === true) {
					return 'set-'.$key;
				}

				return $default;
			}
		);
		$objects = $this->createStub(type: ObjectServiceInterface::class);
		$objects->method(constraint: 'findAll')->willReturnCallback(callback: $answer);

		return new ForecastSlipReader(
			appConfig: $config,
			objectService: $objects,
			logger: $this->createStub(type: LoggerInterface::class),
			rows: new ForecastSlipRows()
		);

	}//end reader()

	/**
	 * The read asks for the quarter's slips of one seller and lists those with a reason.
	 *
	 * @return void
	 */
	public function testTheReadAsksForTheQuartersSlipsOfOneSeller(): void {
		$asked = [];
		$reader = $this->reader(
			answer: static function (array $config) use (&$asked): array {
				$asked = $config;
				$lead = new class implements JsonSerializable {

					/**
					 * The lead as data.
					 *
					 * @return array<string, string> The lead
					 */
					public function jsonSerialize(): array {
						return ['id' => 'l1', 'title' => 'Deal', 'slipped_from' => '2027-02-01', 'slip_reason' => 'Budget', 'slipped_at' => '2027-02-01T09:00:00'];
					}//end jsonSerialize()
				};

				return [$lead, ['id' => 'l2', 'slipped_from' => '2027-02-02', 'slip_reason' => '']];
			}
		);

		$rows = $reader->slipped(periodId: 'Q1-2027', ownerId: 'bob');

		$this->assertSame(expected: ['>=' => '2027-01-01', '<' => '2027-04-01'], actual: $asked['filters']['slipped_from']);
		$this->assertSame(expected: 'bob', actual: $asked['filters']['assignee']);
		$this->assertSame(expected: ['l1'], actual: array_column(array: $rows, column_key: 'id'));

	}//end testTheReadAsksForTheQuartersSlipsOfOneSeller()

	/**
	 * Nothing is read without a configured register or a readable period, and a failed read lists nothing.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredOrFailedReadListsNothing(): void {
		$never = static function (): array {
			throw new \LogicException('must not be read');
		};
		$this->assertSame(expected: [], actual: $this->reader(answer: $never, configured: false)->slipped(periodId: 'Q1-2027', ownerId: null));
		$this->assertSame(expected: [], actual: $this->reader(answer: $never)->slipped(periodId: 'nope', ownerId: null));
		$this->assertSame(expected: [], actual: $this->reader(answer: $never)->slipped(periodId: 'Q1-2027', ownerId: null));

	}//end testAnUnconfiguredOrFailedReadListsNothing()
}//end class
