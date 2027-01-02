<?php

/**
 * Unit tests for RemoteFileDelivery.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Adapter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Adapter;

use OCA\Pipelinq\Adapter\RemoteFileDelivery;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for RemoteFileDelivery's source resolution.
 */
#[CoversClass(\OCA\Pipelinq\Adapter\RemoteFileDelivery::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppServices::class)]
class RemoteFileDeliveryTest extends TestCase {
	/**
	 * What the remote-file client was asked to deliver, as [source, path, contents].
	 *
	 * @var list<array{0: array, 1: string, 2: string}>
	 */
	private array $delivered = [];

	/**
	 * A delivery over a container that serves the given register slug and source.
	 *
	 * @param string|null $registerSlug The connector source register slug, or null when absent.
	 * @param mixed       $source       What the object service's find() returns.
	 *
	 * @return RemoteFileDelivery
	 */
	private function delivery(?string $registerSlug, mixed $source): RemoteFileDelivery {
		$register = $this->createMock(ConnectorSourceRegister::class);
		$register->method('slugOrNull')->willReturn($registerSlug);

		$objects = new class ($source) {
			/**
			 * The ids looked up.
			 *
			 * @var list<string>
			 */
			public array $ids = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $source What find() answers.
			 */
			public function __construct(private mixed $source) {
			}

			/**
			 * Record the lookup and answer the source.
			 *
			 * @param string $id            The source id.
			 * @param mixed  $options       The find options.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return mixed The source.
			 */
			public function find(string $id, mixed $options, bool $_rbac, bool $_multitenancy): mixed {
				$this->ids[] = $id;
				return $this->source;
			}
		};

		$test   = $this;
		$client = new class ($test) {
			/**
			 * Constructor.
			 *
			 * @param RemoteFileDeliveryTest $test The test recording deliveries.
			 */
			public function __construct(private RemoteFileDeliveryTest $test) {
			}

			/**
			 * Record the delivery with the buffered contents.
			 *
			 * @param array    $source     The source.
			 * @param string   $remotePath The remote path.
			 * @param resource $stream     The buffered file.
			 *
			 * @return void
			 */
			public function deliver(array $source, string $remotePath, $stream): void {
				$this->test->record(source: $source, remotePath: $remotePath, contents: stream_get_contents($stream));
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($register, $objects, $client): object {
				if ($id === ConnectorSourceRegister::class) {
					return $register;
				}

				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objects;
				}

				if (str_ends_with($id, RemoteFileDelivery::CLIENT) === true) {
					return $client;
				}

				throw new RuntimeException('not registered: '.$id);
			}
		);

		return new RemoteFileDelivery($container);
	}//end delivery()

	/**
	 * Record one delivery made by the fake client.
	 *
	 * @param array  $source     The source handed over.
	 * @param string $remotePath The remote path.
	 * @param string $contents   The buffered contents.
	 *
	 * @return void
	 */
	public function record(array $source, string $remotePath, string $contents): void {
		$this->delivered[] = [$source, $remotePath, $contents];
	}//end record()

	/**
	 * Without the connector source register nothing is read or delivered.
	 *
	 * @return void
	 */
	public function testMissingSourceRegisterRefuses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('source register is not on this instance');

		try {
			$this->delivery(registerSlug: null, source: ['id' => 's-1'])
				->deliver(['connectorSourceId' => 's-1'], '/out/a.csv', 'x');
		} finally {
			$this->assertSame([], $this->delivered);
		}
	}//end testMissingSourceRegisterRefuses()

	/**
	 * A source entity is serialised before it is handed to the client.
	 *
	 * @return void
	 */
	public function testSourceEntityIsSerialisedForTheClient(): void {
		$entity = new class {
			/**
			 * The source.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 's-1', 'location' => 'sftp://host'];
			}
		};

		$result = $this->delivery(registerSlug: 'integriq', source: $entity)
			->deliver(['connectorSourceId' => ' s-1 '], '/out/a.csv', 'a;b');

		$this->assertSame(['remotePath' => '/out/a.csv'], $result);
		$this->assertSame(
			[[['id' => 's-1', 'location' => 'sftp://host'], '/out/a.csv', 'a;b']],
			$this->delivered
		);
	}//end testSourceEntityIsSerialisedForTheClient()

	/**
	 * A source that cannot be read refuses, naming the source.
	 *
	 * @return void
	 */
	public function testUnreadableSourceRefuses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The source s-1 could not be read.');

		$this->delivery(registerSlug: 'integriq', source: null)
			->deliver(['connectorSourceId' => 's-1'], '/out/a.csv', 'x');
	}//end testUnreadableSourceRefuses()

	/**
	 * An unreadable source makes the destination unreachable rather than throwing.
	 *
	 * @return void
	 */
	public function testUnreadableSourceIsUnreachable(): void {
		$this->assertFalse(
			$this->delivery(registerSlug: 'integriq', source: 'garbage')->reachable(['connectorSourceId' => 's-1'])
		);
	}//end testUnreadableSourceIsUnreachable()
}//end class
