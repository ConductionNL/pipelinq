<?php

/**
 * Tests for WorkClientNames' fallbacks.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Worklist
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Worklist;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\Worklist\WorkClientNames;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Client names when the batched read is unavailable.
 */
#[CoversClass(\OCA\Pipelinq\Service\Worklist\WorkClientNames::class)]
#[UsesClass(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class WorkClientNamesTest extends TestCase {

	/**
	 * Without a configured client schema each client is read on its own; a
	 * read that throws names nobody, and a non-scalar client link is no link.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaReadsEachClientAndFailuresNameNobody(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$objects->expects($this->exactly(count: 2))->method('find')->willReturnCallback(
			static function (string $id): ObjectEntity {
				if ($id === 'c-gone') {
					throw new RuntimeException('not readable');
				}

				$entity = new ObjectEntity();
				$entity->setObject(['name' => 'Gemeente Zuiddrecht']);
				return $entity;
			}
		);
		$names = new WorkClientNames(objectService: $objects, appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class), registerResolver: new RegisterResolverService(appConfig: $appConfig));

		$items = $names->named(
			[
				['record' => ['client' => 'c-1']],
				['record' => ['clientId' => 'c-gone']],
				['record' => ['client' => ['id' => 'c-1']]],
				['record' => ['client' => 'c-1']],
			]
		);

		$this->assertSame(
			expected: ['Gemeente Zuiddrecht', '', '', 'Gemeente Zuiddrecht'],
			actual: array_column($items, 'clientName')
		);
	}//end testUnconfiguredSchemaReadsEachClientAndFailuresNameNobody()

	/**
	 * With a client schema configured the clients are read in one query, filtered to
	 * that register and schema, limited to the ids asked for; a read that throws falls
	 * back to reading each client on its own.
	 *
	 * @return void
	 */
	public function testConfiguredSchemaReadsAllClientsInOneQuery(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap(
			[
				['pipelinq', 'register', '', 'reg-1'],
				['pipelinq', 'client_schema', '', 'client-schema'],
			]
		);
		$asked   = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$objects->expects($this->once())->method('findAll')->willReturnCallback(
			static function (array $config) use (&$asked): array {
				$asked = $config;
				return [['uuid' => 'c-1', 'name' => 'Gemeente Zuiddrecht'], ['uuid' => 'c-2', 'title' => 'Bakkerij De Jong']];
			}
		);
		$names = new WorkClientNames(objectService: $objects, appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class), registerResolver: new RegisterResolverService(appConfig: $appConfig));

		$items = $names->named([['record' => ['client' => 'c-1']], ['record' => ['client' => 'c-2']], ['record' => ['client' => 'c-1']]]);

		$this->assertSame(expected: ['Gemeente Zuiddrecht', 'Bakkerij De Jong', 'Gemeente Zuiddrecht'], actual: array_column($items, 'clientName'));
		$this->assertSame(
			expected: ['filters' => ['register' => 'reg-1', 'schema' => 'client-schema'], 'ids' => ['c-1', 'c-2'], 'limit' => 2],
			actual: $asked
		);
	}//end testConfiguredSchemaReadsAllClientsInOneQuery()

	/**
	 * A batched read that throws is logged and each client is read on its own.
	 *
	 * @return void
	 */
	public function testAFailingBatchedReadFallsBackToOneByOne(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('x');
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$entity = new ObjectEntity();
		$entity->setObject(['name' => 'Gemeente Zuiddrecht']);
		$objects->expects($this->once())->method('find')->with('c-1')->willReturn($entity);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			message: '[WorkClientNames] batched client read failed, reading each client',
			context: ['error' => 'down']
		);
		$names = new WorkClientNames(objectService: $objects, appConfig: $appConfig, logger: $logger, registerResolver: new RegisterResolverService(appConfig: $appConfig));

		$items = $names->named([['record' => ['client' => 'c-1']]]);

		$this->assertSame(expected: ['Gemeente Zuiddrecht'], actual: array_column($items, 'clientName'));
	}//end testAFailingBatchedReadFallsBackToOneByOne()
}//end class
