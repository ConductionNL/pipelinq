<?php

/**
 * Tail tests for CallerObjectReader.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\CallerObjectReader;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Missing configuration answers null, a refused read is logged, every object shape becomes an array.
 */
#[CoversClass(\OCA\Pipelinq\Service\CallerObjectReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class CallerObjectReaderTail2Test extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The reader over an app config and a container answering with $find.
	 *
	 * @param array<string, string> $config The app config values.
	 * @param callable|null         $find   The ObjectService's find.
	 *
	 * @return CallerObjectReader
	 */
	private function reader(array $config, ?callable $find=null): CallerObjectReader {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($config[$key] ?? $default)
		);
		$objects = new class ($find) {
			/**
			 * @param callable|null $find The find.
			 */
			public function __construct(private $find) {
			}

			/**
			 * @param string            $id      The id.
			 * @param ObjectFindOptions $options The options.
			 *
			 * @return mixed
			 */
			public function find(string $id, ObjectFindOptions $options): mixed {
				return ($this->find)($id, $options);
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new CallerObjectReader(container: $container, appConfig: $appConfig, logger: $this->logger, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end reader()

	/**
	 * Without a register, schema or id nothing is read.
	 *
	 * @return void
	 */
	public function testMissingInputsAnswerNull(): void {
		$never = function (): never {
			$this->fail('Nothing may be read.');
		};
		$this->assertNull($this->reader(['client_schema' => '3'], $never)->read(id: 'c1', schemaKey: 'client_schema'));
		$this->assertNull($this->reader(['register' => '7'], $never)->read(id: 'c1', schemaKey: 'client_schema'));
		$this->assertNull($this->reader(['register' => '7'], $never)->readFromSchema(id: '', schema: '3'));
	}//end testMissingInputsAnswerNull()

	/**
	 * A refused read is logged and answers null.
	 *
	 * @return void
	 */
	public function testRefusedReadIsLogged(): void {
		$reader = $this->reader(
			['register' => '7'],
			static function (): never {
				throw new RuntimeException('forbidden');
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'Pipelinq: a read-guard refused an object',
			['app' => 'pipelinq', 'id' => 'c1', 'exception' => 'forbidden']
		);

		$this->assertNull($reader->readFromSchema(id: 'c1', schema: '3'));
	}//end testRefusedReadIsLogged()

	/**
	 * A not-found object answers null; the register and schema are passed on.
	 *
	 * @return void
	 */
	public function testNotFoundAnswersNull(): void {
		$seen = null;
		$reader = $this->reader(
			['register' => '7', 'client_schema' => '3'],
			static function (string $id, ObjectFindOptions $options) use (&$seen): mixed {
				$seen = [$id, $options->register, $options->schema];
				return null;
			}
		);

		$this->assertNull($reader->read(id: 'c1', schemaKey: 'client_schema'));
		$this->assertSame(['c1', '7', '3'], $seen);
		$this->assertSame('7', $reader->register());
	}//end testNotFoundAnswersNull()

	/**
	 * Arrays, entities, serialisables and anything else become arrays.
	 *
	 * @return void
	 */
	public function testEveryShapeBecomesAnArray(): void {
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['from' => 'entity'];
			}
		};
		$serialisable = new class implements \JsonSerializable {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['from' => 'json'];
			}
		};
		$answers = ['a' => ['from' => 'array'], 'e' => $entity, 'j' => $serialisable, 'x' => 'plain string'];
		$reader = $this->reader(['register' => '7'], static fn (string $id): mixed => $answers[$id]);

		$this->assertSame(['from' => 'array'], $reader->readFromSchema(id: 'a', schema: '3'));
		$this->assertSame(['from' => 'entity'], $reader->readFromSchema(id: 'e', schema: '3'));
		$this->assertSame(['from' => 'json'], $reader->readFromSchema(id: 'j', schema: '3'));
		$this->assertSame([], $reader->readFromSchema(id: 'x', schema: '3'));
	}//end testEveryShapeBecomesAnArray()

	/**
	 * The schema id comes from the named app config key, and '' when the key is unset.
	 *
	 * @return void
	 */
	public function testSchemaNamesTheConfiguredId(): void {
		$reader = $this->reader(['campaignEvent_schema' => '21']);

		$this->assertSame('21', $reader->schema(schemaKey: 'campaignEvent_schema'));
		$this->assertSame('', $reader->schema(schemaKey: 'eventRegistration_schema'));
	}//end testSchemaNamesTheConfiguredId()
}//end class
