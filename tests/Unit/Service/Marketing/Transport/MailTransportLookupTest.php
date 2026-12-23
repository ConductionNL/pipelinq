<?php

/**
 * MailTransportLookup: reading a named or the default mail transport.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\Marketing\Transport\MailTransportLookup;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A named transport by id, the default transport, and both when OpenRegister
 * is missing or its read fails.
 *
 * @covers \OCA\Pipelinq\Service\Marketing\Transport\MailTransportLookup
 */
class MailTransportLookupTest extends TestCase {

	/**
	 * A recording stand-in for OpenRegister's ObjectService, or null for none.
	 *
	 * @var object|null
	 */
	private ?object $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->objects = new class {
			/** @var mixed What find() hands back, or a Throwable to throw. */
			public mixed $found = null;

			/** @var mixed What findAll() hands back, or a Throwable to throw. */
			public mixed $rows = [];

			/** @var array<int, array<int, mixed>> The calls seen. */
			public array $calls = [];

			public function find(string $id, ?ObjectFindOptions $options = null): mixed {
				$this->calls[] = ['find', $id, $options?->register, $options?->schema];
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}//end find()

			public function findAll(array $config = []): mixed {
				$this->calls[] = ['findAll', $config];
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}

				return $this->rows;
			}//end findAll()
		};
	}//end setUp()

	/**
	 * The lookup under test, reading the given app config.
	 *
	 * @param array<string, string> $config App-config values by key.
	 *
	 * @return MailTransportLookup
	 */
	private function lookup(array $config = []): MailTransportLookup {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($this->objects === null) {
					throw new RuntimeException('not registered: ' . $id);
				}

				return $this->objects;
			}
		);

		return new MailTransportLookup(container: $container, appConfig: $appConfig, logger: $this->logger);
	}//end lookup()

	/**
	 * A named transport is read from the configured register and schema.
	 *
	 * @return void
	 */
	public function testLoadOneReadsTheNamedTransport(): void {
		$this->objects->found = ['uuid' => 't-1', 'kind' => 'instance'];

		$lookup = $this->lookup(config: ['register' => 'crm', 'mailTransport_schema' => 'transports']);

		$this->assertSame(['uuid' => 't-1', 'kind' => 'instance'], $lookup->loadOne(id: 't-1'));
		$this->assertSame([['find', 't-1', 'crm', 'transports']], $this->objects->calls);
	}//end testLoadOneReadsTheNamedTransport()

	/**
	 * An empty id reads nothing; an unknown or failing id is null and logged.
	 *
	 * @return void
	 */
	public function testLoadOneIsNullForAnEmptyUnknownOrFailingId(): void {
		$lookup = $this->lookup();

		$this->assertNull($lookup->loadOne(id: ''));
		$this->assertSame([], $this->objects->calls);

		$this->objects->found = null;
		$this->assertNull($lookup->loadOne(id: 't-1'));

		$this->objects->found = new RuntimeException('gone');
		$this->logger->expects($this->once())->method('info')->with(
			'MailTransportService.loadOne: not found',
			['id' => 't-2', 'exception' => 'gone']
		);
		$this->assertNull($lookup->loadOne(id: 't-2'));
	}//end testLoadOneIsNullForAnEmptyUnknownOrFailingId()

	/**
	 * The default transport is the first row flagged default in the default register and schema.
	 *
	 * @return void
	 */
	public function testLoadDefaultReadsTheFirstDefaultRow(): void {
		$this->objects->rows = [['uuid' => 'default-t'], ['uuid' => 'second']];

		$this->assertSame(['uuid' => 'default-t'], $this->lookup()->loadDefault());
		$this->assertSame(
			[['findAll', ['filters' => ['register' => 'pipelinq', 'schema' => 'mailTransport', 'default' => true], 'limit' => 1]]],
			$this->objects->calls
		);
	}//end testLoadDefaultReadsTheFirstDefaultRow()

	/**
	 * No default row, or a failing query, is null; the failure is logged.
	 *
	 * @return void
	 */
	public function testLoadDefaultIsNullWithoutARowOrOnFailure(): void {
		$lookup = $this->lookup();

		$this->objects->rows = [];
		$this->assertNull($lookup->loadDefault());

		$this->objects->rows = new RuntimeException('db down');
		$this->logger->expects($this->once())->method('warning')->with(
			'MailTransportService.loadDefaultTransport: findAll failed',
			['exception' => 'db down']
		);
		$this->assertNull($lookup->loadDefault());
	}//end testLoadDefaultIsNullWithoutARowOrOnFailure()

	/**
	 * Without OpenRegister nothing is read and both lookups are null.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterBothLookupsAreNull(): void {
		$this->objects = null;
		$lookup = $this->lookup();

		$this->assertNull($lookup->loadOne(id: 't-1'));
		$this->assertNull($lookup->loadDefault());
	}//end testWithoutOpenRegisterBothLookupsAreNull()
}//end class
