<?php

/**
 * Coverage tests for KassakoppelingAuditService — failure paths of the
 * listing, lookup and export stamp, and the input and date guards.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\BelastingdienstExportService;
use OCA\Pipelinq\Service\KassakoppelingAuditService;
use OCA\Pipelinq\Service\KassakoppelingSignatureService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Coverage tests for KassakoppelingAuditService.
 */
#[CoversClass(\OCA\Pipelinq\Service\KassakoppelingAuditService::class)]
#[UsesClass(\OCA\Pipelinq\Service\KassakoppelingSignatureService::class)]
#[UsesClass(\OCA\Pipelinq\Service\BelastingdienstExportService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\KassakoppelingAuditFilter::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class KassakoppelingAuditServiceCoverageTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the service.
	 *
	 * @param string $schema The configured schema ('' for unconfigured).
	 *
	 * @return KassakoppelingAuditService
	 */
	private function service(string $schema = 'kassakoppelingAuditLog'): KassakoppelingAuditService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($schema): string {
				return ([
					'register' => 'pipelinq',
					'kassakoppelingAuditLog_schema' => $schema,
					'kassakoppeling.secret' => 'unit-test-secret',
				][$key] ?? $default);
			}
		);
		$signature = new KassakoppelingSignatureService(appConfig: $appConfig, config: $this->createMock(IConfig::class));
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new KassakoppelingAuditService(
			appConfig: $appConfig,
			signature: $signature,
			exporter: new BelastingdienstExportService(signature: $signature),
			logger: $this->logger,
			objectService: $this->objects,
		);
	}//end service()

	/**
	 * Wrap a row as an entity.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntityInterface
	 */
	private static function entity(array $row): ObjectEntityInterface {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['id'] ?? 'x'));
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * A failing listing is logged and reads as empty.
	 *
	 * @return void
	 */
	public function testListEntriesSwallowsFailure(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: kassakoppeling audit listing failed; returning empty', ['exception' => 'down']);

		$this->assertSame([], $service->listEntries());
	}//end testListEntriesSwallowsFailure()

	/**
	 * The verified flag maps to true/false/pending; entries without a
	 * timestamp pass any window, earlier ones fall out of it.
	 *
	 * @return void
	 */
	public function testListEntriesVerificationAndWindow(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'a', 'verified' => true, 'timestamp' => '2026-05-02T00:00:00+00:00'],
				['id' => 'b', 'verified' => false, 'timestamp' => ''],
				['id' => 'c', 'timestamp' => '2026-04-30T00:00:00+00:00'],
			]
		);

		$rows = $service->listEntries(['from' => '2026-05-01T00:00:00+00:00']);

		$this->assertSame(['b', 'a'], array_column($rows, 'id'));
		$this->assertSame(['false', 'true'], array_column($rows, 'verification'));

		$all = $service->listEntries();
		$this->assertSame('pending', $all[array_search('c', array_column($all, 'id'), true)]['verification']);
	}//end testListEntriesVerificationAndWindow()

	/**
	 * A lookup that throws reads as not found.
	 *
	 * @return void
	 */
	public function testGetEntryLookupFailureIsNotFound(): void {
		$service = $this->service();
		$this->objects->method('find')->willThrowException(new RuntimeException('down'));

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Audit entry niet gevonden.');
		$service->getEntry('x');
	}//end testGetEntryLookupFailureIsNotFound()

	/**
	 * An unconfigured schema is refused as not found.
	 *
	 * @return void
	 */
	public function testUnconfiguredIsRefused(): void {
		$service = $this->service('');
		$this->objects->expects($this->never())->method('find');

		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('Kassakoppeling register of schema is niet geconfigureerd.');
		$service->getEntry('x');
	}//end testUnconfiguredIsRefused()

	/**
	 * No register number has no last entry.
	 *
	 * @return void
	 */
	public function testGetLastEntryWithoutRegister(): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('findAll');

		$this->assertNull($service->getLastEntry(''));
	}//end testGetLastEntryWithoutRegister()

	/**
	 * A last entry without a current hash chains from genesis; a missing
	 * timestamp is stamped now.
	 *
	 * @return void
	 */
	public function testCreateEntryChainsFromGenesisWhenLastHashEmptyAndStampsTime(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willReturn([['id' => 'old', 'registerNumber' => 'R1', 'currentHash' => '']]);
		$saved = null;
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntityInterface {
				$saved = $object;
				return self::entity(array_merge($object, ['id' => 'new']));
			}
		);

		$before = gmdate('Y-m-d');
		$entry = $service->createEntry(['operatorId' => 'op', 'registerNumber' => 'R1', 'action' => 'sale', 'amount' => '150']);

		$this->assertSame(KassakoppelingSignatureService::GENESIS_HASH, $saved['previousHash']);
		$this->assertSame(150, $saved['amount']);
		$this->assertStringStartsWith($before, (string)$saved['timestamp']);
		$this->assertSame('new', $entry['id']);
	}//end testCreateEntryChainsFromGenesisWhenLastHashEmptyAndStampsTime()

	/**
	 * An entry without an amount is refused.
	 *
	 * @return void
	 */
	public function testCreateEntryRequiresAmount(): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Veld "amount" is verplicht (cents).');
		$service->createEntry(['operatorId' => 'op', 'registerNumber' => 'R1', 'action' => 'sale']);
	}//end testCreateEntryRequiresAmount()

	/**
	 * Data provider: date ranges that are not a range.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function badRangeProvider(): array {
		return [
			'empty from' => ['', '2026-05-20'],
			'unparseable to' => ['2026-05-20', 'not a date'],
		];
	}//end badRangeProvider()

	/**
	 * An empty or unparseable bound is a bad request.
	 *
	 * @param string $from The from date.
	 * @param string $to The to date.
	 *
	 * @return void
	 */
	#[DataProvider('badRangeProvider')]
	public function testExportRejectsBadRange(string $from, string $to): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(OCSBadRequestException::class);
		$service->exportForBelastingdienst($from, $to);
	}//end testExportRejectsBadRange()

	/**
	 * The export stamps only unexported entries with an id, keeps a full
	 * timestamp bound as given, and serves the export when a stamp save fails.
	 *
	 * @return void
	 */
	public function testExportStampsOnlyNewEntriesAndSurvivesSaveFailure(): void {
		$service = $this->service();
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'done', 'timestamp' => '2026-05-20T10:00:00+00:00', 'exportedAt' => '2026-05-21T00:00:00+00:00'],
				['timestamp' => '2026-05-20T11:00:00+00:00'],
				['id' => 'fail', 'timestamp' => '2026-05-20T12:00:00+00:00'],
				['id' => 'late', 'timestamp' => '2026-05-20T13:00:00+00:00'],
			]
		);
		$this->objects->expects($this->once())->method('saveObject')
			->with($this->callback(static fn (array $o): bool => $o['id'] === 'fail' && is_string($o['exportedAt'])))
			->willThrowException(new RuntimeException('save down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Pipelinq: kassakoppeling exportedAt stamp failed (export still served)',
			['id' => 'fail', 'exception' => 'save down']
		);

		$export = $service->exportForBelastingdienst('2026-05-20', '2026-05-20T12:30:00+00:00', 'JSON');

		$this->assertSame(3, $export['entryCount']);
		$this->assertSame('application/json', $export['contentType']);
		$this->assertSame('kassakoppeling-export-2026-05-20-to-2026-05-20.json', $export['filename']);
	}//end testExportStampsOnlyNewEntriesAndSurvivesSaveFailure()
}//end class
