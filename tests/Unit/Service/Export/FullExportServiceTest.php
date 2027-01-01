<?php

/**
 * Unit tests for FullExportService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\Export\FullExportRows;
use OCA\Pipelinq\Service\Export\FullExportService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use ZipArchive;

/**
 * The archive every schema leaves in, and where it is stored.
 */
#[CoversClass(\OCA\Pipelinq\Service\Export\FullExportService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\ExportDataService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\AbstractExportService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\FullExportAttachedFiles::class)]
#[UsesClass(\OCA\Pipelinq\Service\Export\FullExportRows::class)]
class FullExportServiceTest extends TestCase {

	/**
	 * Archive paths to remove after each test.
	 *
	 * @var list<string>
	 */
	private array $paths = [];

	/**
	 * Remove the archives a test wrote.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	/**
	 * A register loader over a fixed definition.
	 *
	 * @param array<string, mixed> $schemas The schema definitions.
	 *
	 * @return ConfigFileLoaderService The loader.
	 */
	private function loader(array $schemas): ConfigFileLoaderService {
		$loader = $this->createMock(ConfigFileLoaderService::class);
		$loader->method('loadConfigurationFile')->willReturn(['components' => ['schemas' => $schemas]]);
		return $loader;
	}//end loader()

	/**
	 * The service.
	 *
	 * @param ConfigFileLoaderService $loader  The register loader.
	 * @param ObjectServiceInterface  $objects The object service.
	 * @param array<string, string>   $config  The app config values.
	 * @param IRootFolder|null        $root    Nextcloud Files.
	 *
	 * @return FullExportService The service.
	 */
	private function service(ConfigFileLoaderService $loader, ObjectServiceInterface $objects, array $config = [], ?IRootFolder $root = null): FullExportService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$formatter = new ExportDataService(
			container: $this->createMock(ContainerInterface::class),
			appConfig: $appConfig,
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		return new FullExportService(
			configFiles: $loader,
			formatter: $formatter,
			rows: new FullExportRows(objectService: $objects, appConfig: $appConfig, registerResolver: new RegisterResolverService(appConfig: $appConfig)),
			rootFolder: ($root ?? $this->createMock(IRootFolder::class)),
		);
	}//end service()

	/**
	 * A temporary archive path.
	 *
	 * @return string The path.
	 */
	private function archivePath(): string {
		$path          = (string) tempnam(sys_get_temp_dir(), 'pq-test-');
		$this->paths[] = $path;
		return $path;
	}//end archivePath()

	/**
	 * The exportable schemas are exactly the ones the register declares, fragments included (REQ-DPE-001).
	 *
	 * @return void
	 */
	public function testEveryDeclaredSchemaIsExportable(): void {
		$appPath  = dirname(__DIR__, 4);
		$expected = [];
		$files    = array_merge([$appPath . '/lib/Settings/pipelinq_register.json'], glob($appPath . '/lib/Settings/register.d/*.json'));
		foreach ($files as $file) {
			$data     = json_decode((string) file_get_contents($file), true);
			$expected = array_merge($expected, array_keys((array) ($data['components']['schemas'] ?? [])));
		}

		$expected = array_values(array_unique(array_map('strval', $expected)));
		sort($expected);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn($appPath);
		$slugs = $this->service(loader: new ConfigFileLoaderService($apps), objects: $this->createMock(ObjectServiceInterface::class))->schemaSlugs();

		$this->assertNotEmpty($slugs);
		$this->assertContains('lead', $slugs);
		$this->assertSame($expected, $slugs);
	}//end testEveryDeclaredSchemaIsExportable()

	/**
	 * Every schema is written as JSON Lines and CSV with its definition, all objects read past per-user rules.
	 *
	 * @return void
	 */
	public function testTheArchiveHoldsEverySchemaInBothFormatsWithAManifest(): void {
		$leads   = [];
		for ($i = 1; $i <= 501; $i++) {
			$leads[] = ['id' => 'lead-' . $i, 'title' => 'Lead ' . $i];
		}

		$objects = $this->createMock(ObjectServiceInterface::class);
		$calls   = [];
		$objects->method('findAll')->willReturnCallback(
			static function (array $config, bool $_rbac, bool $_multitenancy) use ($leads, &$calls): array {
				$calls[] = [$config['filters']['schema'], $config['offset'], $_rbac, $_multitenancy];
				if ($config['filters']['schema'] !== 'sch-lead') {
					return [['id' => 'client-1', 'name' => 'Acme', 'tags' => ['a']]];
				}

				return array_slice($leads, $config['offset'], $config['limit']);
			}
		);
		$service = $this->service(
			loader: $this->loader(['lead' => ['title' => 'Lead', 'required' => ['title'], 'properties' => ['title' => ['type' => 'string']]], 'client' => [], 'product' => []]),
			objects: $objects,
			config: ['register' => 'reg-1', 'lead_schema' => 'sch-lead', 'client_schema' => 'sch-client']
		);
		$path = $this->archivePath();

		$manifest = $service->writeArchive(path: $path, exportedAt: '2026-11-13T10:20:30+00:00');

		$this->assertSame(
			[['sch-client', 0, false, false], ['sch-lead', 0, false, false], ['sch-lead', 500, false, false]],
			$calls
		);
		$this->assertSame('pipelinq', $manifest['app']);
		$this->assertSame('2026-11-13T10:20:30+00:00', $manifest['exportedAt']);
		$this->assertSame(
			[['client', true, 1], ['lead', true, 501], ['product', false, 0]],
			array_map(static fn (array $e): array => [$e['schema'], $e['configured'], $e['objects']], $manifest['schemas'])
		);

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$names = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$names[] = (string) $zip->getNameIndex($i);
		}

		sort($names);
		$this->assertSame(
			[
				'data/client.csv', 'data/client.jsonl', 'data/lead.csv', 'data/lead.jsonl', 'data/product.csv', 'data/product.jsonl',
				'manifest.json', 'schemas/client.schema.json', 'schemas/lead.schema.json', 'schemas/product.schema.json',
			],
			$names
		);
		$this->assertSame('{"id":"client-1","name":"Acme","tags":["a"]}' . "\n", $zip->getFromName('data/client.jsonl'));
		$this->assertCount(502, explode("\r\n", rtrim((string) $zip->getFromName('data/lead.csv'))));
		$this->assertSame('', $zip->getFromName('data/product.jsonl'));
		$this->assertSame(
			[
				'$schema' => 'https://json-schema.org/draft/2020-12/schema',
				'$id' => 'lead',
				'title' => 'Lead',
				'type' => 'object',
				'required' => ['title'],
				'properties' => ['title' => ['type' => 'string']],
			],
			json_decode((string) $zip->getFromName('schemas/lead.schema.json'), true)
		);
		$this->assertSame($manifest, json_decode((string) $zip->getFromName('manifest.json'), true));
		$this->assertSame(['app', 'exportedAt', 'formats', 'attachedFilesIncluded', 'schemas'], array_keys($manifest));
		foreach ($manifest['schemas'] as $entry) {
			$this->assertSame(
				['data/' . $entry['schema'] . '.csv', 'data/' . $entry['schema'] . '.jsonl', 'schemas/' . $entry['schema'] . '.schema.json'],
				(static function (array $files): array {
					sort($files);
					return $files;
				})($entry['files']),
				'Each manifest entry names the files it wrote.'
			);
		}

		$zip->close();
	}//end testTheArchiveHoldsEverySchemaInBothFormatsWithAManifest()

	/**
	 * A failing read fails the export rather than shipping a schema cut short.
	 *
	 * @return void
	 */
	public function testAFailingReadFailsTheExport(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('database gone'));
		$service = $this->service(loader: $this->loader(['lead' => []]), objects: $objects, config: ['register' => 'reg-1', 'lead_schema' => 'sch-lead']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The objects of schema lead could not be read: database gone');

		$service->writeArchive(path: $this->archivePath(), exportedAt: 'now');
	}//end testAFailingReadFailsTheExport()

	/**
	 * The archive is stored in the administrator's Files, named by the export time.
	 *
	 * @return void
	 */
	public function testTheArchiveIsStoredInTheAdministratorsFiles(): void {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/admin/files/pipelinq-export.zip');
		$file->method('getId')->willReturn(42);
		$stored = '';
		$folder = $this->createMock(Folder::class);
		$folder->expects($this->once())->method('newFile')->willReturnCallback(
			static function (string $name, $content) use ($file, &$stored): File {
				$stored = $name . ':' . substr((string) $content, 0, 2);
				return $file;
			}
		);
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->with('admin')->willReturn($folder);
		$service = $this->service(loader: $this->loader([]), objects: $this->createMock(ObjectServiceInterface::class), root: $root);

		$result = $service->exportFor(userId: 'admin');

		$this->assertMatchesRegularExpression('/^pipelinq-export-\d{4}-\d{2}-\d{2}-\d{6}\.zip:PK$/', $stored);
		$this->assertMatchesRegularExpression('/^pipelinq-export-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $result['name']);
		$this->assertSame('/admin/files/pipelinq-export.zip', $result['path']);
		$this->assertSame(42, $result['fileId']);
		$this->assertSame([], $result['manifest']['schemas']);
	}//end testTheArchiveIsStoredInTheAdministratorsFiles()

	/**
	 * A register without a schema list has nothing to export.
	 *
	 * @return void
	 */
	public function testNoSchemaListIsNothingToExport(): void {
		$loader = $this->createMock(ConfigFileLoaderService::class);
		$loader->method('loadConfigurationFile')->willReturn(['components' => ['schemas' => 'broken']]);

		$this->assertSame([], $this->service(loader: $loader, objects: $this->createMock(ObjectServiceInterface::class))->schemaSlugs());
	}//end testNoSchemaListIsNothingToExport()

	/**
	 * A schema whose definition is not an object still produces a minimal JSON Schema.
	 *
	 * @return void
	 */
	public function testANonArraySchemaDefinitionIsExportedAsAMinimalSchema(): void {
		$service = $this->service(
			loader: $this->loader(['lead' => 'not-an-object']),
			objects: $this->createMock(ObjectServiceInterface::class)
		);
		$path = $this->archivePath();

		$service->writeArchive(path: $path, exportedAt: 'now');

		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$this->assertSame(
			[
				'$schema' => 'https://json-schema.org/draft/2020-12/schema',
				'$id' => 'lead',
				'title' => 'lead',
				'type' => 'object',
			],
			json_decode((string) $zip->getFromName('schemas/lead.schema.json'), true)
		);
		$zip->close();
	}//end testANonArraySchemaDefinitionIsExportedAsAMinimalSchema()

	/**
	 * An archive path whose directory does not exist fails the export when it is written.
	 *
	 * @return void
	 */
	public function testAnArchivePathInAMissingDirectoryFailsTheExport(): void {
		$service = $this->service(loader: $this->loader([]), objects: $this->createMock(ObjectServiceInterface::class));

		$path = sys_get_temp_dir() . '/no-such-dir-' . bin2hex(random_bytes(4)) . '/archive.zip';

		// ZipArchive::close() emits a PHP warning before it reports the failure; swallow it so the assertion is on the exception alone.
		set_error_handler(static fn (): bool => true);
		try {
			$this->expectException(RuntimeException::class);
			$this->expectExceptionMessage('The export archive could not be written.');
			$service->writeArchive(path: $path, exportedAt: 'now');
		} finally {
			restore_error_handler();
		}
	}//end testAnArchivePathInAMissingDirectoryFailsTheExport()

	/**
	 * An archive path that names a directory cannot be opened as a zip, so the export fails before anything is read.
	 *
	 * @return void
	 */
	public function testAnArchivePathThatIsADirectoryFailsTheExport(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$service = $this->service(loader: $this->loader([]), objects: $objects);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The export archive could not be created.');
		$service->writeArchive(path: sys_get_temp_dir(), exportedAt: 'now');
	}//end testAnArchivePathThatIsADirectoryFailsTheExport()
}//end class
