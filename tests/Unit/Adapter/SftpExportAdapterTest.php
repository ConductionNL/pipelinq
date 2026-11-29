<?php

/**
 * Unit tests for the SFTP export sink over Integriq's remote-file client.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Adapter;

use OCA\Pipelinq\Adapter\SftpExportAdapter;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An export file goes onto the server of the destination's source, through
 * Integriq's remote-file client, with the source read whole.
 *
 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
 */
class SftpExportAdapterTest extends TestCase {

	/**
	 * Integriq's client class under its current namespace.
	 *
	 * @var string
	 */
	private const CLIENT = 'OCA\\Integriq\\Service\\Adapter\\DataInfra\\RemoteFiles\\RemoteFileClient';

	/**
	 * The SFTP source the destination names.
	 *
	 * @var array<string, mixed>
	 */
	private const SOURCE = [
		'type' => 'sftp',
		'location' => 'sftp.archief.example.nl',
		'configuration' => ['rootPath' => '/export', 'username' => 'archief'],
	];

	/**
	 * What the client was asked to do.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $calls = [];

	/**
	 * The source reads asked of OpenRegister.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $reads = [];

	/**
	 * The file goes to the client with the whole source and the path, and the
	 * acknowledgement is that path.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	public function testTheFileIsDeliveredOntoTheSourcesServer(): void {
		$ack = $this->adapter()->upload([], ['connectorSourceId' => 'src-1'], 'pipelinq/ticket/2026-11-29.csv', "id,title\n1,Lekkage\n");

		$this->assertSame(expected: 'pipelinq/ticket/2026-11-29.csv', actual: $ack);
		$this->assertCount(expectedCount: 1, haystack: $this->calls);
		$this->assertSame(expected: 'deliver', actual: $this->calls[0]['op']);
		$this->assertSame(expected: self::SOURCE, actual: $this->calls[0]['source']);
		$this->assertSame(expected: 'pipelinq/ticket/2026-11-29.csv', actual: $this->calls[0]['path']);
		$this->assertSame(expected: "id,title\n1,Lekkage\n", actual: $this->calls[0]['bytes']);
		$read = ['id' => 'src-1', 'register' => 'integriq', 'schema' => 'source', 'render' => false, 'rbac' => false, 'multitenancy' => false];
		$this->assertSame(expected: [$read], actual: $this->reads);
	}//end testTheFileIsDeliveredOntoTheSourcesServer()

	/**
	 * A destination without a source, a missing Integriq and a server that
	 * refuses each fail the upload loudly, so the run is recorded as failed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	public function testAnUploadThatCannotHappenFails(): void {
		$cases = [
			'no source' => [$this->adapter(), []],
			'no integriq' => [$this->adapter(withClient: false), ['connectorSourceId' => 'src-1']],
			'server refuses' => [$this->adapter(serverRefuses: true), ['connectorSourceId' => 'src-1']],
		];
		foreach ($cases as $label => [$adapter, $destination]) {
			try {
				$adapter->upload([], $destination, 'a.csv', 'x');
				$this->fail(message: $label . ' did not fail');
			} catch (RuntimeException $e) {
				$this->assertNotSame(expected: '', actual: $e->getMessage(), message: $label);
			}
		}
	}//end testAnUploadThatCannotHappenFails()

	/**
	 * The connection test lists the root folder: true when it answers, false
	 * when the server refuses or Integriq is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	public function testTheConnectionTestListsTheRootFolder(): void {
		$this->assertTrue(condition: $this->adapter()->testConnection([], ['connectorSourceId' => 'src-1']));
		$this->assertSame(expected: 'listFiles', actual: $this->calls[0]['op']);
		$this->assertFalse(condition: $this->adapter(serverRefuses: true)->testConnection([], ['connectorSourceId' => 'src-1']));
		$this->assertFalse(condition: $this->adapter(withClient: false)->testConnection([], ['connectorSourceId' => 'src-1']));
	}//end testTheConnectionTestListsTheRootFolder()

	/**
	 * The adapter over a container holding the source register, OpenRegister's
	 * object service and (when asked) Integriq's client.
	 *
	 * @param bool $withClient    Whether Integriq's client is there.
	 * @param bool $serverRefuses Whether the server refuses every call.
	 *
	 * @return SftpExportAdapter
	 */
	private function adapter(bool $withClient = true, bool $serverRefuses = false): SftpExportAdapter {
		$this->calls = [];
		$this->reads = [];

		$register = $this->createMock(originalClassName: ConnectorSourceRegister::class);
		$register->method('slugOrNull')->willReturn('integriq');

		$test = $this;
		$objects = new class($test) {
			/**
			 * @param SftpExportAdapterTest $test The test.
			 */
			public function __construct(private SftpExportAdapterTest $test) {
			}

			/**
			 * @param string $id            The id.
			 * @param object $options       The find options.
			 * @param bool   $_rbac         Whether access rules apply.
			 * @param bool   $_multitenancy Whether the organisation filter applies.
			 *
			 * @return array<string, mixed> The source.
			 */
			public function find(string $id, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->test->reads[] = [
					'id' => $id,
					'register' => $options->register,
					'schema' => $options->schema,
					'render' => $options->render,
					'rbac' => $_rbac,
					'multitenancy' => $_multitenancy,
				];
				return SftpExportAdapterTest::sourceRow();
			}
		};

		$client = new class($test, $serverRefuses) {
			/**
			 * @param SftpExportAdapterTest $test    The test.
			 * @param bool                  $refuses Whether to refuse.
			 */
			public function __construct(private SftpExportAdapterTest $test, private bool $refuses) {
			}

			/**
			 * @param array<string, mixed> $source The source.
			 * @param string               $path   The path.
			 * @param resource             $stream The bytes.
			 *
			 * @return void
			 */
			public function deliver(array $source, string $path, $stream): void {
				if ($this->refuses === true) {
					throw new RuntimeException('Permission denied');
				}

				$this->test->calls[] = ['op' => 'deliver', 'source' => $source, 'path' => $path, 'bytes' => stream_get_contents($stream)];
			}

			/**
			 * @param array<string, mixed> $source The source.
			 * @param string               $path   The folder.
			 *
			 * @return array<int, mixed> The files.
			 */
			public function listFiles(array $source, string $path = ''): array {
				if ($this->refuses === true) {
					throw new RuntimeException('Connection refused');
				}

				$this->test->calls[] = ['op' => 'listFiles', 'source' => $source, 'path' => $path];
				return [];
			}
		};

		$services = [
			ConnectorSourceRegister::class => $register,
			'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
		];
		if ($withClient === true) {
			$services[self::CLIENT] = $client;
		}

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException('not registered: ' . $id);
				}

				return $services[$id];
			}
		);

		return new SftpExportAdapter(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end adapter()

	/**
	 * The source as OpenRegister answers it.
	 *
	 * @return array<string, mixed>
	 */
	public static function sourceRow(): array {
		return self::SOURCE;
	}//end sourceRow()
}//end class
