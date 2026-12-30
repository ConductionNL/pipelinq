<?php

/**
 * Coverage tests for MdmObjectRepository.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Mdm
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Mdm;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Mdm\MdmObjectRepository;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the MDM OpenRegister access facade.
 */
#[CoversClass(\OCA\Pipelinq\Service\Mdm\MdmObjectRepository::class)]
class MdmObjectRepositoryCoverageTest extends TestCase {

	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var ObjectServiceInterface&MockObject */
	private ObjectServiceInterface $objectService;

	/** @var array<string, string> */
	private array $config = [
		'register'            => 'reg-1',
		'masterEntity_schema' => 'schema-me',
		'sourceRecord_schema' => 'schema-sr',
		'party_schema'        => 'schema-party',
	];

	private MdmObjectRepository $repo;

	protected function setUp(): void {
		$this->appConfig     = $this->createMock(IAppConfig::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);

		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($app === 'pipelinq' ? ($this->config[$key] ?? $default) : $default)
		);

		$this->repo = new MdmObjectRepository($this->appConfig, $this->logger, $this->objectService);
	}

	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}

	public function testRegisterReturnsConfiguredId(): void {
		$this->assertSame('reg-1', $this->repo->register());
	}

	public function testRegisterThrowsWhenUnconfigured(): void {
		$this->config['register'] = '';
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Pipelinq register is not configured.');
		$this->repo->register();
	}

	public function testSchemaReturnsConfiguredId(): void {
		$this->assertSame('schema-party', $this->repo->schema('party'));
	}

	public function testSchemaThrowsWhenUnconfigured(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("MDM schema 'unknown' is not configured.");
		$this->repo->schema('unknown');
	}

	public function testFindPassesRegisterAndSchemaAndSerialisesEntity(): void {
		$this->objectService->expects($this->once())
			->method('find')
			->with(
				'id-1',
				$this->callback(
					static fn (ObjectFindOptions $o): bool => $o->register === 'reg-1' && $o->schema === 'schema-party'
				)
			)
			->willReturn($this->entity(['id' => 'id-1', 'name' => 'Acme']));

		$this->assertSame(['id' => 'id-1', 'name' => 'Acme'], $this->repo->find('party', 'id-1'));
	}

	public function testFindReturnsNullWhenAbsent(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->assertNull($this->repo->find('party', 'missing'));
	}

	public function testFindReturnsNullWhenServiceThrows(): void {
		$this->objectService->method('find')->willThrowException(new \RuntimeException('boom'));
		$this->assertNull($this->repo->find('party', 'id-1'));
	}

	public function testFindReturnsNullWhenSchemaUnconfigured(): void {
		$this->objectService->expects($this->never())->method('find');
		$this->assertNull($this->repo->find('unknown', 'id-1'));
	}

	public function testFindAllMergesFiltersAndNormalisesResults(): void {
		$this->objectService->expects($this->once())
			->method('findAll')
			->with(['filters' => ['register' => 'reg-1', 'schema' => 'schema-party', 'status' => 'active']])
			->willReturn([$this->entity(['id' => 'a']), ['id' => 'b']]);

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $this->repo->findAll('party', ['status' => 'active']));
	}

	public function testFindAllLogsAndReturnsEmptyOnFailure(): void {
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with('Pipelinq MDM: findAll failed', ['schema' => 'party', 'exception' => 'db down']);

		$this->assertSame([], $this->repo->findAll('party'));
	}

	public function testSaveStripsSelfAndPassesTargetAndUuid(): void {
		$this->objectService->expects($this->once())
			->method('saveObject')
			->with(
				['name' => 'Acme'],
				$this->callback(
					static fn (ObjectSaveOptions $o): bool => $o->uuid === 'u-1'
						&& $o->target->register === 'reg-1'
						&& $o->target->schema === 'schema-party'
				)
			)
			->willReturn($this->entity(['id' => 'u-1', 'name' => 'Acme']));

		$this->assertSame(
			['id' => 'u-1', 'name' => 'Acme'],
			$this->repo->save('party', ['name' => 'Acme', '@self' => ['id' => 'x']], 'u-1')
		);
	}

	public function testDeleteValidatesSchemaThenDeletesByUuid(): void {
		$this->objectService->expects($this->once())
			->method('deleteObject')
			->with($this->callback(static fn (ObjectDeletion $d): bool => $d->uuid === 'id-9'))
			->willReturn(true);

		$this->repo->delete('party', 'id-9');
	}

	public function testDeleteThrowsBeforeMutatingWhenSchemaUnconfigured(): void {
		$this->objectService->expects($this->never())->method('deleteObject');
		$this->expectException(RuntimeException::class);
		$this->repo->delete('unknown', 'id-9');
	}

	public function testFindMasterEntityUsesMasterEntitySchema(): void {
		$this->objectService->expects($this->once())
			->method('find')
			->with('m-1', $this->callback(static fn (ObjectFindOptions $o): bool => $o->schema === 'schema-me'))
			->willReturn($this->entity(['id' => 'm-1']));

		$this->assertSame(['id' => 'm-1'], $this->repo->findMasterEntity('m-1'));
	}

	public function testFindMasterEntitiesAddsOnlyNonEmptyFilters(): void {
		$calls = [];
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$calls): array {
				$calls[] = $config['filters'];
				return [];
			}
		);

		$this->repo->findMasterEntities('person', 'active');
		$this->repo->findMasterEntities('', null);
		$this->repo->findMasterEntities(null, '');

		$base = ['register' => 'reg-1', 'schema' => 'schema-me'];
		$this->assertSame(
			[
				$base + ['entityType' => 'person', 'status' => 'active'],
				$base,
				$base,
			],
			$calls
		);
	}

	public function testLinkedSourceRecordsFiltersOnCurrentMasterEntity(): void {
		$this->objectService->expects($this->once())
			->method('findAll')
			->with(['filters' => ['register' => 'reg-1', 'schema' => 'schema-sr', 'currentMasterEntity' => 'm-1']])
			->willReturn([['id' => 's-1']]);

		$this->assertSame([['id' => 's-1']], $this->repo->linkedSourceRecords('m-1'));
	}

	public function testUuidIsRfc4122Version4(): void {
		$uuid = $this->repo->uuid();
		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
			$uuid
		);
		$this->assertNotSame($uuid, $this->repo->uuid());
	}

	public function testNowIsUtcIso8601(): void {
		$now = $this->repo->now();
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $now);
		$this->assertLessThan(5, abs(strtotime($now) - time()));
	}

	public function testToArrayHandlesEveryShape(): void {
		$this->assertSame(['a' => 1], $this->repo->toArray(['a' => 1]));
		$this->assertSame(['b' => 2], $this->repo->toArray($this->entity(['b' => 2])));

		$scalarSerialiser = new class implements \JsonSerializable {
			public string $c = 'x';

			public function jsonSerialize(): mixed {
				return 'not-an-array';
			}
		};
		$this->assertSame(['c' => 'x'], $this->repo->toArray($scalarSerialiser));

		$plain       = new \stdClass();
		$plain->d    = 4;
		$this->assertSame(['d' => 4], $this->repo->toArray($plain));

		$this->assertSame([], $this->repo->toArray('string'));
		$this->assertSame([], $this->repo->toArray(null));
	}
}
