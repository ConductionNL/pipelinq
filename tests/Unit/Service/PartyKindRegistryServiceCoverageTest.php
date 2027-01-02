<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\PartyKindRegistryService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Coverage tests for PartyKindRegistryService's guards, unconfigured and
 * failing reads, and the slot rule ignoring links of other kinds.
 */
#[CoversClass(\OCA\Pipelinq\Service\PartyKindRegistryService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\JsonSerializableRows::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PartyKindRegistryServiceCoverageTest extends TestCase {

	/**
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'reg-1',
		'partyKind_schema' => 'sch-kind',
		'partyKindAcceptance_schema' => 'sch-acceptance',
		'partyLink_schema' => 'sch-link',
	];

	/**
	 * findAll() rows per schema id; a Throwable is thrown.
	 *
	 * @var array<string, mixed>
	 */
	private array $rows = [];

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->rows = [
			'sch-kind' => [
				['code' => 'aanvrager', 'maxPerRecord' => 1],
				['code' => 'belanghebbende', 'maxPerRecord' => 0],
			],
		];
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$rows = ($this->rows[$config['filters']['schema'] ?? ''] ?? []);
				if ($rows instanceof \Throwable) {
					throw $rows;
				}

				return $rows;
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function registry(): PartyKindRegistryService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		return new PartyKindRegistryService($appConfig, $this->objects, $this->logger);
	}//end registry()

	public function testKindsForSkipsAcceptedKindsNobodyDeclares(): void {
		$this->rows['sch-acceptance'] = [['recordType' => 'app/case/x', 'kinds' => ['aanvrager', 'spook']]];
		$this->logger->expects($this->once())->method('warning')->with(
			'PartyKindRegistryService: an acceptance names a kind nobody declares',
			['recordType' => 'app/case/x', 'kind' => 'spook']
		);

		$this->assertSame(['aanvrager'], array_column($this->registry()->kindsFor('app/case/x'), 'code'));
	}//end testKindsForSkipsAcceptedKindsNobodyDeclares()

	public function testAcceptanceForBlankRecordTypeIsUndeclared(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertNull($this->registry()->acceptanceFor('   '));
	}//end testAcceptanceForBlankRecordTypeIsUndeclared()

	public function testAcceptanceWithNonListKindsAcceptsNothing(): void {
		$this->rows['sch-acceptance'] = [
			['recordType' => 'other', 'kinds' => ['aanvrager']],
			['recordType' => 'app/case/x', 'kinds' => 'aanvrager'],
		];

		$this->assertSame([], $this->registry()->acceptanceFor('app/case/x'));
	}//end testAcceptanceWithNonListKindsAcceptsNothing()

	public function testSingleSlotIgnoresLinksOfOtherKindsAndEndedLinks(): void {
		$this->rows['sch-link'] = [
			['kind' => 'belanghebbende', 'party' => 'p-other'],
			['kind' => 'aanvrager', 'party' => 'p-ended', 'validUntil' => '2026-01-01'],
		];

		$this->assertSame(['allowed' => true, 'reason' => ''], $this->registry()->mayLink('app/case/x', 'rec-1', 'aanvrager', 'p-new'));
	}//end testSingleSlotIgnoresLinksOfOtherKindsAndEndedLinks()

	public function testLinksOnBlankRecordIdReadsNothing(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->registry()->linksOn('app/case/x', '  '));
	}//end testLinksOnBlankRecordIdReadsNothing()

	public function testUnconfiguredSurfaceReadsNothing(): void {
		$this->config['partyKind_schema'] = '';
		$this->objects->expects($this->never())->method('findAll');
		$this->logger->expects($this->once())->method('debug')->with(
			'PartyKindRegistryService: the party kind surface is not configured',
			['schemaKey' => 'partyKind_schema']
		);

		$this->assertSame([], $this->registry()->vocabulary());
	}//end testUnconfiguredSurfaceReadsNothing()

	public function testFailedReadIsLoggedAndEmpty(): void {
		$this->rows['sch-kind'] = new RuntimeException('db down');
		$this->logger->expects($this->once())->method('warning')->with(
			'PartyKindRegistryService: the read failed',
			['schemaKey' => 'partyKind_schema', 'exception' => 'db down']
		);

		$this->assertSame([], $this->registry()->vocabulary());
	}//end testFailedReadIsLoggedAndEmpty()
}//end class
