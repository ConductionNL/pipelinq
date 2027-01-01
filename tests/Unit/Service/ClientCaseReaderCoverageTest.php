<?php

/**
 * ClientCaseReader: the failure answers and the real dossiq leaf lookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ClientCaseReader;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\ClientCaseReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\SerialisedCast::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ClientCaseReaderCoverageTest extends TestCase {

	/**
	 * A config holding the given register and client schema.
	 *
	 * @param string $register The register.
	 * @param string $schema   The client schema.
	 *
	 * @return IAppConfig
	 */
	private function config(string $register = '5', string $schema = '12'): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => ['register' => $register, 'client_schema' => $schema][$key] ?? ''
		);
		return $config;
	}//end config()

	/**
	 * An object service whose find answers or throws the given value.
	 *
	 * @param mixed $found The client, null, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function objects(mixed $found): object {
		return new class ($found) {
			/**
			 * @param mixed $found What find answers.
			 */
			public function __construct(private mixed $found) {
			}

			/**
			 * @param mixed ...$args Ignored.
			 *
			 * @return mixed
			 */
			public function find(mixed ...$args): mixed {
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}
				return $this->found;
			}
		};
	}//end objects()

	/**
	 * A reader with a fixed leaf.
	 *
	 * @param IAppConfig         $config    The config.
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 * @param object|null        $leaf      The leaf.
	 *
	 * @return ClientCaseReader
	 */
	private function readerWithLeaf(IAppConfig $config, ContainerInterface $container, LoggerInterface $logger, ?object $leaf): ClientCaseReader {
		return new class ($config, $container, $logger, $leaf) extends ClientCaseReader {
			/**
			 * @param IAppConfig         $config    The config.
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface    $logger    The logger.
			 * @param object|null        $fakeLeaf  The leaf.
			 */
			public function __construct(IAppConfig $config, ContainerInterface $container, LoggerInterface $logger, private ?object $fakeLeaf) {
				parent::__construct($config, $container, $logger, new RegisterResolverService($config));
			}

			/**
			 * @return object|null
			 */
			protected function leaf(): ?object {
				return $this->fakeLeaf;
			}
		};
	}//end readerWithLeaf()

	/**
	 * A container answering the object service.
	 *
	 * @param mixed $found What find answers.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $found): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects($found));
		return $container;
	}//end container()

	/**
	 * Without a client id, register or schema the answer is 400.
	 *
	 * @return void
	 */
	public function testMissingClientOrConfigIs400(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);

		$expected = ['status' => 400, 'message' => 'Missing client'];
		$this->assertSame($expected, $this->readerWithLeaf($this->config(), $container, $logger, null)->casesOf('', 'all', 10));
		$this->assertSame($expected, $this->readerWithLeaf($this->config(register: ''), $container, $logger, null)->casesOf('c1', 'all', 10));
		$this->assertSame($expected, $this->readerWithLeaf($this->config(schema: ''), $container, $logger, null)->casesOf('c1', 'all', 10));
	}//end testMissingClientOrConfigIs400()

	/**
	 * A find that answers null is a 404.
	 *
	 * @return void
	 */
	public function testNullClientIs404(): void {
		$reader = $this->readerWithLeaf($this->config(), $this->container(null), $this->createMock(LoggerInterface::class), null);
		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $reader->casesOf('c1', 'all', 10));
	}//end testNullClientIs404()

	/**
	 * A DoesNotExistException (matched by name) is a 404, without a warning.
	 *
	 * @return void
	 */
	public function testDoesNotExistIs404(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$reader = $this->readerWithLeaf($this->config(), $this->container(new \OCP\AppFramework\Db\DoesNotExistException('gone')), $logger, null);
		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $reader->casesOf('c1', 'all', 10));
	}//end testDoesNotExistIs404()

	/**
	 * Any other failure is a logged 500.
	 *
	 * @return void
	 */
	public function testOtherFailureIsLogged500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ClientCaseReader: reading the client failed',
			['clientId' => 'c1', 'exception' => 'boom']
		);
		$reader = $this->readerWithLeaf($this->config(), $this->container(new RuntimeException('boom')), $logger, null);
		$this->assertSame(['status' => 500, 'message' => 'Operation failed'], $reader->casesOf('c1', 'all', 10));
	}//end testOtherFailureIsLogged500()

	/**
	 * A leaf that fails passes its status and error on; a missing status is 500.
	 *
	 * @return void
	 */
	public function testLeafFailureIsPassedOn(): void {
		$leaf = new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $answer = [];

			/**
			 * @param string $ref    The master entity.
			 * @param string $status The filter.
			 *
			 * @return array<string, mixed>
			 */
			public function byMasterEntity(string $ref, string $status): array {
				return $this->answer;
			}
		};
		$reader = $this->readerWithLeaf($this->config(), $this->container(['masterEntityRef' => ' m1 ']), $this->createMock(LoggerInterface::class), $leaf);

		$leaf->answer = ['status' => 403, 'error' => 'Nope'];
		$this->assertSame(['status' => 403, 'message' => 'Nope'], $reader->casesOf('c1', 'all', 10));

		$leaf->answer = [];
		$this->assertSame(['status' => 500, 'message' => 'Operation failed'], $reader->casesOf('c1', 'all', 10));
	}//end testLeafFailureIsPassedOn()

	/**
	 * The limit is clamped to at least one and at most MAX_LIMIT.
	 *
	 * @return void
	 */
	public function testLimitIsClamped(): void {
		$cases = array_map(static fn (int $i): array => ['id' => $i], range(1, 120));
		$leaf = new class ($cases) {
			/**
			 * @param array<int, array<string, int>> $cases The cases.
			 */
			public function __construct(private array $cases) {
			}

			/**
			 * @param string $ref    The master entity.
			 * @param string $status The filter.
			 *
			 * @return array<string, mixed>
			 */
			public function byMasterEntity(string $ref, string $status): array {
				return ['status' => 200, 'cases' => $this->cases];
			}
		};
		$reader = $this->readerWithLeaf($this->config(), $this->container(['masterEntityRef' => 'm1']), $this->createMock(LoggerInterface::class), $leaf);

		$low = $reader->casesOf('c1', 'all', 0);
		$this->assertCount(1, $low['results']);
		$this->assertSame(120, $low['total']);
		$this->assertCount(ClientCaseReader::MAX_LIMIT, $reader->casesOf('c1', 'all', 500)['results']);
	}//end testLimitIsClamped()

	/**
	 * The real leaf lookup: null without dossiq, the container's leaf with it,
	 * and null (logged) when the container cannot build it.
	 *
	 * @return void
	 */
	public function testRealLeafLookup(): void {
		$leafObject = new \stdClass();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static function (string $id) use ($leafObject): object {
			if ($id === ClientCaseReader::LEAF_CLASS) {
				return $leafObject;
			}
			throw new RuntimeException('unexpected '.$id);
		});
		$logger = $this->createMock(LoggerInterface::class);
		$reader = new class ($cfg250 = $this->config(), $container, $logger, new RegisterResolverService($cfg250)) extends ClientCaseReader {
			/**
			 * @return object|null
			 */
			public function exposedLeaf(): ?object {
				return $this->leaf();
			}
		};

		if (class_exists(ClientCaseReader::LEAF_CLASS) === false) {
			$this->assertNull($reader->exposedLeaf());
			class_alias(get_class(new class {
			}), ClientCaseReader::LEAF_CLASS);
		}

		$this->assertSame($leafObject, $reader->exposedLeaf());

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('no leaf'));
		$logger2 = $this->createMock(LoggerInterface::class);
		$logger2->expects($this->once())->method('warning')->with('ClientCaseReader: dossiq case leaf unavailable', ['exception' => 'no leaf']);
		$reader2 = new class ($cfg271 = $this->config(), $failing, $logger2, new RegisterResolverService($cfg271)) extends ClientCaseReader {
			/**
			 * @return object|null
			 */
			public function exposedLeaf(): ?object {
				return $this->leaf();
			}
		};
		$this->assertNull($reader2->exposedLeaf());
	}//end testRealLeafLookup()
}//end class
