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

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\InvalidTenderException;
use OCA\Pipelinq\Service\PosTenderService;
use OCA\Pipelinq\Service\TenderTypeNotFoundException;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Scriptable ObjectService fake: per-method canned results or throws.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Mirrors the real ObjectService signature.
 */
class TenderCoverageObjectService {

	/**
	 * Rows keyed by schema then id, returned by find().
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $byId = [];

	/**
	 * Canned findAll() results keyed by schema (filters.schema or top-level schema).
	 *
	 * @var array<string, mixed>
	 */
	public array $findAllResult = [];

	/**
	 * Schemas whose find() throws.
	 *
	 * @var array<int, string>
	 */
	public array $findThrows = [];

	/**
	 * Schemas whose findAll() throws.
	 *
	 * @var array<int, string>
	 */
	public array $findAllThrows = [];

	/**
	 * Whether saveObject() throws.
	 *
	 * @var bool
	 */
	public bool $saveThrows = false;

	/**
	 * Whether deleteObject() throws.
	 *
	 * @var bool
	 */
	public bool $deleteThrows = false;

	/**
	 * The uuids deleteObject() was asked to delete.
	 *
	 * @var array<int, string>
	 */
	public array $deleted = [];

	/**
	 * Saved payloads in call order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Find one object.
	 *
	 * @param int|string $id Id.
	 * @param ObjectFindOptions|null $options Options.
	 *
	 * @return mixed
	 */
	public function find(int|string $id, ?ObjectFindOptions $options = null): mixed {
		$schema = (string)$options?->schema;
		if (in_array($schema, $this->findThrows, true) === true) {
			throw new RuntimeException('find failed');
		}

		return ($this->byId[$schema][(string)$id] ?? null);
	}//end find()

	/**
	 * Find all.
	 *
	 * @param array<string, mixed> $config Config.
	 *
	 * @return mixed
	 */
	public function findAll(array $config): mixed {
		$schema = (string)($config['filters']['schema'] ?? ($config['schema'] ?? ''));
		if (in_array($schema, $this->findAllThrows, true) === true) {
			throw new RuntimeException('findAll failed');
		}

		return ($this->findAllResult[$schema] ?? []);
	}//end findAll()

	/**
	 * Save.
	 *
	 * @param array<string, mixed> $object Payload.
	 * @param ObjectSaveOptions $options Options.
	 *
	 * @return mixed
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
		if ($this->saveThrows === true) {
			throw new RuntimeException('save failed');
		}

		$this->saved[] = $object;
		return $object;
	}//end saveObject()

	/**
	 * Delete.
	 *
	 * @param ObjectDeletion $deletion Deletion.
	 *
	 * @return void
	 */
	public function deleteObject(ObjectDeletion $deletion): void {
		if ($this->deleteThrows === true) {
			throw new RuntimeException('delete failed');
		}

		$this->deleted[] = $deletion->uuid;
	}//end deleteObject()
}//end class

/**
 * Coverage tests for PosTenderService error branches and normalisation helpers.
 *
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
#[CoversClass(\OCA\Pipelinq\Service\PosTenderService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\RandomUuid::class)]
#[UsesClass(\OCA\Pipelinq\Event\TenderPostedEvent::class)]
#[UsesClass(\OCA\Pipelinq\Service\InvalidTenderException::class)]
#[UsesClass(\OCA\Pipelinq\Service\TenderTypeNotFoundException::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PosTenderServiceCoverageTest extends TestCase {

	private TenderCoverageObjectService $objects;

	/**
	 * Webhook fake or a throwing stand-in; null makes the container throw.
	 *
	 * @var object|null
	 */
	private ?object $webhook = null;

	private bool $containerThrows = false;

	/**
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'reg',
		'posTender_schema' => 'posTender',
		'posTenderType_schema' => 'posTenderType',
		'posTransaction_schema' => 'posTransaction',
	];

	private IEventDispatcher $dispatcher;

	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->objects = new TenderCoverageObjectService();
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function service(): PosTenderService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => ($this->config[$key] ?? $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					if ($this->containerThrows === true) {
						throw new RuntimeException('no OR');
					}

					return $this->objects;
				}

				if ($this->webhook === null) {
					throw new RuntimeException('no webhook service');
				}

				return $this->webhook;
			}
		);

		return new PosTenderService(
			container: $container,
			appConfig: $appConfig,
			eventDispatcher: $this->dispatcher,
			logger: $this->logger,
		);
	}//end service()

	public function testListTenderTypesReturnsEmptyAndWarnsWhenFindAllThrows(): void {
		$this->objects->findAllThrows = ['posTenderType'];
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq POS tender: failed to list tender types');

		$this->assertSame([], $this->service()->listTenderTypes());
	}//end testListTenderTypesReturnsEmptyAndWarnsWhenFindAllThrows()

	public function testListTenderTypesNormalisesEveryRowShape(): void {
		$json = new class implements JsonSerializable {
			public function jsonSerialize(): mixed {
				return ['code' => 'JSON', 'sortOrder' => 3];
			}
		};
		$jsonScalar = new class implements JsonSerializable {
			public $code = 'FALLBACK';
			public $sortOrder = 4;

			public function jsonSerialize(): mixed {
				return 'not-an-array';
			}
		};
		$entity = new class {
			public function getObject(): array {
				return ['code' => 'ENTITY', 'sortOrder' => 2];
			}
		};
		$plain = new \stdClass();
		$plain->code = 'PLAIN';
		$plain->sortOrder = 1;

		$this->objects->findAllResult['posTenderType'] = [
			'results' => [$json, $jsonScalar, $entity, $plain, 42],
		];

		$codes = array_column($this->service()->listTenderTypes(), 'code');

		$this->assertSame(['PLAIN', 'ENTITY', 'JSON', 'FALLBACK'], $codes);
	}//end testListTenderTypesNormalisesEveryRowShape()

	public function testListTenderTypesReturnsEmptyForNonArrayResult(): void {
		$this->objects->findAllResult['posTenderType'] = 'garbage';

		$this->assertSame([], $this->service()->listTenderTypes());
	}//end testListTenderTypesReturnsEmptyForNonArrayResult()

	public function testGetTenderTypeByIdRejectsEmptyId(): void {
		$this->expectException(TenderTypeNotFoundException::class);
		$this->service()->getTenderTypeById('');
	}//end testGetTenderTypeByIdRejectsEmptyId()

	public function testGetTenderTypeByIdTreatsFindErrorAsNotFound(): void {
		$this->objects->findThrows = ['posTenderType'];

		$this->expectException(TenderTypeNotFoundException::class);
		$this->service()->getTenderTypeById('t1');
	}//end testGetTenderTypeByIdTreatsFindErrorAsNotFound()

	public function testGetTenderTypeByCodeRejectsEmptyCode(): void {
		$this->expectException(TenderTypeNotFoundException::class);
		$this->expectExceptionMessage('Tender type code is required');
		$this->service()->getTenderTypeByCode('');
	}//end testGetTenderTypeByCodeRejectsEmptyCode()

	public function testCreateTenderTypeRequiresCode(): void {
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Code is required');
		$this->service()->createTenderType(['name' => 'Cash', 'glAccount' => '1100']);
	}//end testCreateTenderTypeRequiresCode()

	public function testCreateTenderTypeWrapsSaveFailure(): void {
		$this->objects->saveThrows = true;

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Failed to save tender type');
		$this->service()->createTenderType(['name' => 'Cash', 'code' => 'CASH', 'glAccount' => '1100']);
	}//end testCreateTenderTypeWrapsSaveFailure()

	public function testUpdateTenderTypeKeepsRawCodeWhenStoredCodeIsBlank(): void {
		$this->objects->byId['posTenderType']['t1'] = ['name' => 'Old', 'code' => '  ', 'glAccount' => '1100'];

		$saved = $this->service()->updateTenderType('t1', ['name' => 'New', 'code' => 'HACK']);

		$this->assertSame('  ', $saved['code']);
		$this->assertSame('New', $saved['name']);
	}//end testUpdateTenderTypeKeepsRawCodeWhenStoredCodeIsBlank()

	public function testDeleteTenderTypeWrapsDeleteFailure(): void {
		$this->objects->byId['posTenderType']['t1'] = ['code' => 'CASH'];
		$this->objects->deleteThrows = true;

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Failed to delete tender type');
		$this->service()->deleteTenderType('t1');
	}//end testDeleteTenderTypeWrapsDeleteFailure()

	public function testDeleteTenderTypeProceedsWhenCountingFails(): void {
		$this->objects->byId['posTenderType']['t1'] = ['code' => 'CASH'];
		$this->objects->findAllThrows = ['posTender'];
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq POS tender: failed to count tenders for type');

		$this->service()->deleteTenderType('t1');
	}//end testDeleteTenderTypeProceedsWhenCountingFails()

	public function testDeleteTenderTypeIgnoresTendersOfOtherTypes(): void {
		$this->objects->byId['posTenderType']['t1'] = ['code' => 'CASH'];
		$this->objects->findAllResult['posTender'] = [['id' => 'a', 'tenderType' => 'other']];

		$this->service()->deleteTenderType('t1');

		$this->assertSame(['t1'], $this->objects->deleted);
	}//end testDeleteTenderTypeIgnoresTendersOfOtherTypes()

	public function testGetTendersForTransactionReturnsEmptyWhenFindAllThrows(): void {
		$this->objects->findAllThrows = ['posTender'];

		$this->assertSame([], $this->service()->getTendersForTransaction('txn'));
	}//end testGetTendersForTransactionReturnsEmptyWhenFindAllThrows()

	public function testGetTendersForTransactionDropsRowsOfOtherTransactions(): void {
		$this->objects->findAllResult['posTender'] = [
			['id' => 'a', 'transaction' => 'txn', 'sortOrder' => 2],
			['id' => 'b', 'transaction' => 'other', 'sortOrder' => 1],
			['id' => 'c', 'transaction' => 'txn', 'sortOrder' => 1],
		];

		$this->assertSame(['c', 'a'], array_column($this->service()->getTendersForTransaction('txn'), 'id'));
	}//end testGetTendersForTransactionDropsRowsOfOtherTransactions()

	public function testRemoveTenderRejectsEmptyTenderId(): void {
		$this->objects->byId['posTransaction']['txn'] = ['status' => 'open'];

		$this->expectException(OCSNotFoundException::class);
		$this->service()->removeTender('txn', '');
	}//end testRemoveTenderRejectsEmptyTenderId()

	public function testRemoveTenderTreatsFindErrorAsNotFound(): void {
		$this->objects->byId['posTransaction']['txn'] = ['status' => 'open'];
		$this->objects->findThrows = ['posTender'];

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Tender not found');
		$this->service()->removeTender('txn', 'x');
	}//end testRemoveTenderTreatsFindErrorAsNotFound()

	public function testRemoveTenderRejectsUnknownTender(): void {
		$this->objects->byId['posTransaction']['txn'] = ['status' => 'open'];

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Tender not found');
		$this->service()->removeTender('txn', 'missing');
	}//end testRemoveTenderRejectsUnknownTender()

	public function testRemoveTenderWrapsDeleteFailure(): void {
		$this->objects->byId['posTransaction']['txn'] = ['status' => 'open'];
		$this->objects->byId['posTender']['x'] = ['transaction' => 'txn'];
		$this->objects->deleteThrows = true;

		$this->expectException(InvalidTenderException::class);
		$this->expectExceptionMessage('Failed to remove tender');
		$this->service()->removeTender('txn', 'x');
	}//end testRemoveTenderWrapsDeleteFailure()

	public function testAddTenderWrapsSaveFailure(): void {
		$this->objects->byId['posTransaction']['txn'] = ['status' => 'open', 'total' => 10];
		$this->objects->byId['posTenderType']['t1'] = ['code' => 'CARD', 'glAccount' => '1200'];
		$this->objects->saveThrows = true;

		try {
			$this->service()->addTender('txn', ['tenderType' => 't1', 'amount' => 10, 'sortOrder' => 1]);
			$this->fail('expected InvalidTenderException');
		} catch (InvalidTenderException $e) {
			$this->assertSame('Failed to save tender', $e->getMessage());
			$this->assertSame(400, $e->getStatusCode());
		}
	}//end testAddTenderWrapsSaveFailure()

	public function testValidateTenderSumNotFoundWhenTransactionLookupThrows(): void {
		$this->objects->findThrows = ['posTransaction'];

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Transaction not found');
		$this->service()->validateTenderSum('txn');
	}//end testValidateTenderSumNotFoundWhenTransactionLookupThrows()

	public function testEmitTendersPostedReturnsEmptyForEmptyTransactionId(): void {
		$this->assertSame([], $this->service()->emitTendersPosted(''));
	}//end testEmitTendersPostedReturnsEmptyForEmptyTransactionId()

	public function testEmitTendersPostedReturnsEmptyForUnknownTransaction(): void {
		$this->assertSame([], $this->service()->emitTendersPosted('nope'));
	}//end testEmitTendersPostedReturnsEmptyForUnknownTransaction()

	public function testEmitTendersPostedSkipsIdlessTendersAndSurvivesEveryFailure(): void {
		$this->objects->byId['posTransaction']['txn'] = ['reference' => 'R1'];
		$this->objects->findAllResult['posTender'] = [
			['transaction' => 'txn', 'amount' => 5],
			['@self' => ['id' => 'self-id'], 'transaction' => 'txn', 'amount' => 5, 'glAccount' => '1100'],
		];
		$this->objects->saveThrows = true;
		$this->dispatcher->expects($this->once())->method('dispatchTyped')
			->willThrowException(new RuntimeException('listener blew up'));
		$this->webhook = new class {
			public function dispatchEvent(object $_event, string $eventName, array $payload): void {
				throw new RuntimeException('webhook offline');
			}
		};
		$this->logger->expects($this->exactly(2))->method('info');
		$warnings = [];
		$this->logger->expects($this->exactly(2))->method('warning')
			->willReturnCallback(function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			});

		$emitted = $this->service()->emitTendersPosted('txn');

		$this->assertCount(1, $emitted);
		$this->assertNotSame('', $emitted[0]);
		$this->assertSame(
			['Pipelinq POS tender: failed to save tender', 'Pipelinq POS tender: failed to persist event-id on tender'],
			$warnings
		);
	}//end testEmitTendersPostedSkipsIdlessTendersAndSurvivesEveryFailure()

	public function testEmitSingleTenderPostedSkipsWebhookWhenServiceUnavailable(): void {
		$this->logger->expects($this->once())->method('debug')
			->with('Pipelinq POS tender: WebhookService unavailable; skipping external dispatch');

		$eventId = $this->service()->emitSingleTenderPosted('txn', 'R1', ['uuid' => 'u1', 'tenderType' => 'missing']);

		$this->assertNotSame('', $eventId);
		$this->assertSame($eventId, $this->objects->saved[0]['cloudEventId']);
		$this->assertSame(1, $this->objects->saved[0]['glPostAttempts']);
	}//end testEmitSingleTenderPostedSkipsWebhookWhenServiceUnavailable()

	public function testEmitSingleTenderPostedReturnsEmptyWithoutId(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->assertSame('', $this->service()->emitSingleTenderPosted('txn', 'R1', ['amount' => 1]));
	}//end testEmitSingleTenderPostedReturnsEmptyWithoutId()

	public function testListUnpostedTendersReturnsEmptyWhenFindAllThrows(): void {
		$this->objects->findAllThrows = ['posTender'];
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq POS tender: failed to list unposted tenders');

		$this->assertSame([], $this->service()->listUnpostedTenders());
	}//end testListUnpostedTendersReturnsEmptyWhenFindAllThrows()

	public function testMissingSchemaConfigIsNotFound(): void {
		$this->config['posTenderType_schema'] = '';

		$this->expectException(OCSNotFoundException::class);
		$this->service()->listTenderTypes();
	}//end testMissingSchemaConfigIsNotFound()

	public function testUnavailableObjectServiceReadsAsNotFound(): void {
		$this->containerThrows = true;

		$this->expectException(TenderTypeNotFoundException::class);
		$this->service()->getTenderTypeById('t1');
	}//end testUnavailableObjectServiceReadsAsNotFound()
}//end class
