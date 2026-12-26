<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Relationship;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\Relationship\PartyRelationshipReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One stored relationship reads with each party's own label.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md
 */
#[CoversClass(PartyRelationshipReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PartyRelationshipReaderTest extends TestCase {

	/**
	 * A reader over the given rows, filtered as findAll() would.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored relationships.
	 *
	 * @return PartyRelationshipReader
	 */
	private function reader(array $rows): PartyRelationshipReader {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($rows): array {
				$filters = $config['filters'];
				$field   = isset($filters['fromContact']) ? 'fromContact' : 'toContact';
				return array_values(array_filter($rows, fn ($r) => $r[$field] === $filters[$field]));
			}
		);

		return new PartyRelationshipReader(
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5']),
			logger: $this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5'])),
		);
	}//end reader()

	/**
	 * A guardian reads "voogd van", the ward "onder voogdij van", from one row.
	 *
	 * @return void
	 */
	public function testOneRowReadsFromBothSides(): void {
		$reader = $this->reader([
			['id' => 'r1', 'fromContact' => 'pieter', 'toContact' => 'sophie', 'type' => 'voogd van', 'inverseType' => 'onder voogdij van'],
		]);

		$pieter = $reader->read('pieter')['current'];
		$sophie = $reader->read('sophie')['current'];

		$this->assertSame([['voogd van', 'sophie', 'outgoing']], array_map(fn ($i) => [$i['label'], $i['party'], $i['direction']], $pieter));
		$this->assertSame([['onder voogdij van', 'pieter', 'incoming']], array_map(fn ($i) => [$i['label'], $i['party'], $i['direction']], $sophie));
	}//end testOneRowReadsFromBothSides()

	/**
	 * A row and its mirror are listed once.
	 *
	 * @return void
	 */
	public function testAPairIsListedOnce(): void {
		$reader = $this->reader([
			['id' => 'r1', 'fromContact' => 'pieter', 'toContact' => 'sophie', 'type' => 'ouder', 'inverseType' => 'kind'],
			['id' => 'r2', 'fromContact' => 'sophie', 'toContact' => 'pieter', 'type' => 'kind', 'inverseType' => 'ouder'],
		]);

		$this->assertSame(['ouder'], array_column($reader->read('pieter')['current'], 'label'));
		$this->assertSame(['kind'], array_column($reader->read('sophie')['current'], 'label'));
	}//end testAPairIsListedOnce()

	/**
	 * An ended relationship is history; one ending today or later is current.
	 *
	 * @return void
	 */
	public function testAnEndedRelationshipIsHistory(): void {
		$reader = $this->reader([
			['id' => 'r1', 'fromContact' => 'anna', 'toContact' => 'bv', 'type' => 'werknemer', 'inverseType' => 'werkgever', 'endDate' => '2024-06-30'],
			['id' => 'r2', 'fromContact' => 'anna', 'toContact' => 'nv', 'type' => 'werknemer', 'inverseType' => 'werkgever', 'endDate' => '2026-12-05'],
		]);

		$read = $reader->read('anna', new DateTimeImmutable('2026-12-05'));

		$this->assertSame(['nv'], array_column($read['current'], 'party'));
		$this->assertSame(['bv'], array_column($read['history'], 'party'));
	}//end testAnEndedRelationshipIsHistory()

	/**
	 * Rows not ending at the party are ignored; a missing inverse label falls back to the type.
	 *
	 * @return void
	 */
	public function testFromEitherSideSkipsForeignRowsAndFallsBackToTheType(): void {
		$items = PartyRelationshipReader::fromEitherSide(
			partyId: 'anna',
			outgoing: [
				['id' => 'x1', 'fromContact' => 'someone-else', 'toContact' => 'bv', 'type' => 'werknemer'],
			],
			incoming: [
				['id' => 'x2', 'fromContact' => 'bv', 'toContact' => 'someone-else', 'type' => 'werkgever'],
				['@self' => ['id' => 'x3'], 'fromContact' => 'piet', 'fromType' => 'organisation', 'toContact' => 'anna', 'type' => 'buur', 'inverseType' => ''],
			]
		);

		$this->assertCount(1, $items);
		$this->assertSame('x3', $items[0]['id']);
		$this->assertSame('buur', $items[0]['label']);
		$this->assertSame('piet', $items[0]['party']);
		$this->assertSame('organisation', $items[0]['partyType']);
		$this->assertSame('incoming', $items[0]['direction']);
	}//end testFromEitherSideSkipsForeignRowsAndFallsBackToTheType()

	/**
	 * Without a configured register nothing is read.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterReadsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');

		$reader = new PartyRelationshipReader(
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '']),
			logger: $this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => ''])),
		);

		$this->assertSame(['current' => [], 'history' => []], $reader->read('anna'));
	}//end testAnUnconfiguredRegisterReadsNothing()

	/**
	 * A failed read is logged and reads as no relationships.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndEmpty(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new \RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')
			->with('PartyRelationshipReader: relationships could not be read', ['exception' => 'down']);

		$reader = new PartyRelationshipReader(
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5']),
			logger: $logger,
			registerResolver: new RegisterResolverService(appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5'])),
		);

		$this->assertSame(['current' => [], 'history' => []], $reader->read('anna'));
	}//end testAFailedReadIsLoggedAndEmpty()

	/**
	 * Object entities are serialised; non-array rows are dropped.
	 *
	 * @return void
	 */
	public function testEntitiesAreSerialisedAndJunkDropped(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'r9', 'fromContact' => 'anna', 'toContact' => 'bv', 'type' => 'eigenaar'];
			}
		};
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($entity): array {
				if (isset($config['filters']['fromContact']) === false) {
					return [];
				}

				return [$entity, 'junk'];
			}
		);

		$reader = new PartyRelationshipReader(
			objectService: $objects,
			appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5']),
			logger: $this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5'])),
		);

		$current = $reader->read('anna')['current'];
		$this->assertSame(['r9'], array_column($current, 'id'));
		$this->assertSame(['eigenaar'], array_column($current, 'label'));
	}//end testEntitiesAreSerialisedAndJunkDropped()
}//end class
