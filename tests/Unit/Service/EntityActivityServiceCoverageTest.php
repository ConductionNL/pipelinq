<?php

/**
 * EntityActivityService: notes without a schema and odd result rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\EntityActivityService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\EntityActivityService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ActivityPage::class)]
#[UsesClass(\OCA\Pipelinq\Service\EntityActivityQuery::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
class EntityActivityServiceCoverageTest extends TestCase {

	/**
	 * The service over this config and these findAll rows.
	 *
	 * @param array<string, string> $config The app config.
	 * @param array<int, mixed>     $rows   What findAll answers.
	 *
	 * @return EntityActivityService
	 */
	private function service(array $config, array $rows): EntityActivityService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$tickets = $this->createMock(TicketService::class);
		$tickets->method('getSchemaId')->willReturn('tickets');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn($rows);
		$objects->expects($this->never())->method('find');

		return new EntityActivityService($appConfig, $this->createMock(LoggerInterface::class), $tickets, $objects);
	}//end service()

	/**
	 * A lead without a configured schema has no notes, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testNotesWithoutSchemaAreEmpty(): void {
		$result = $this->service(['register' => 'reg'], [])->getActivity(['entityType' => 'lead', 'entityId' => 'l1', 'type' => 'notes'], ['page' => 1, 'limit' => 10]);
		self::assertSame(['total' => 0, 'page' => 1, 'pages' => 1, 'results' => []], $result);
	}//end testNotesWithoutSchemaAreEmpty()

	/**
	 * Scalar rows are dropped and plain objects are read as arrays.
	 *
	 * @return void
	 */
	public function testScalarRowsDroppedAndPlainObjectsCast(): void {
		$plain = new \stdClass();
		$plain->id = 'cm-1';
		$plain->title = 'Gebeld';
		$plain->occurredAt = '2026-12-01T10:00:00Z';

		$result = $this->service(['register' => 'reg'], ['not-a-row', 42, $plain])->getActivity(['entityType' => 'client', 'entityId' => 'c1', 'type' => 'contactmomenten'], ['page' => 1, 'limit' => 10]);

		self::assertSame(1, $result['total']);
		self::assertSame('cm-1', $result['results'][0]['id']);
		self::assertSame('Gebeld', $result['results'][0]['subject']);
		self::assertSame('interaction', $result['results'][0]['type']);
	}//end testScalarRowsDroppedAndPlainObjectsCast()

	/**
	 * An entity whose notes field is not a list has no notes.
	 *
	 * @return void
	 */
	public function testNotesThatAreNotAListAreEmpty(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['register' => 'reg', 'lead_schema' => 'leads'][$key] ?? $default)
		);
		$entity = new ObjectEntity();
		$entity->setObject(['notes' => 'not a list']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willReturn($entity);

		$service = new EntityActivityService($appConfig, $this->createMock(LoggerInterface::class), $this->createMock(TicketService::class), $objects);
		self::assertSame(0, $service->getActivity(['entityType' => 'lead', 'entityId' => 'l1', 'type' => 'notes'], ['page' => 1, 'limit' => 10])['total']);
	}//end testNotesThatAreNotAListAreEmpty()
}//end class
