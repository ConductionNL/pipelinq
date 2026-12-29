<?php

/**
 * Unit tests for the BerichtenboxShred trait: a crypto shred overwrites the BSN of every row of a citizen.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the Berichtenbox service, the Berichtenbox spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\BerichtenboxShred;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The crypto shred of the Berichtenbox rows of one citizen.
 */
class BerichtenboxShredTest extends TestCase {

	/**
	 * An app config answering the given values by key.
	 *
	 * @param array<string, string> $values The values.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(array $values): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		return $config;
	}

	/**
	 * A host of the trait over the collaborators.
	 *
	 * @param IAppConfig             $config  The app config.
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return object The host with a public `shred` method.
	 */
	private function host(IAppConfig $config, ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($config, $objects, $logger) {
			use BerichtenboxShred;

			public function __construct(
				private IAppConfig $appConfig,
				private ObjectServiceInterface $objects,
				private LoggerInterface $logger,
			) {
			}

			private function getObjectService(): ObjectServiceInterface {
				return $this->objects;
			}

			private function registerResolver(): ConfigRegisterResolver {
				return new ConfigRegisterResolver(appConfig: $this->appConfig);
			}

			private function toArray(mixed $object): ?array {
				return is_array($object) ? $object : null;
			}

			public function shred(string $schemaKey, string $hash, string $blob): int {
				return $this->shredSchema($schemaKey, $hash, $blob);
			}
		};
	}

	/**
	 * Without a configured register or schema nothing is looked up or written.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaShredsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$objects->expects($this->never())->method('saveObject');

		$host = $this->host($this->config(['register' => 'r1']), $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(0, $host->shred('messageSchema', 'hash', 'blob'));
	}

	/**
	 * Every found row is saved with its BSN replaced by the blob, and the saved rows are counted.
	 *
	 * @return void
	 */
	public function testEveryRowGetsTheBlobInsteadOfTheBsn(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => 'r1', 'schema' => 's1', 'bsnHash' => 'hash-9']]
		)->willReturn([['uuid' => 'u1', 'bsn' => '111222333'], 'not-an-array', ['uuid' => 'u2', 'bsn' => '111222333']]);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved[] = [$object, $options->uuid, $options->target->register, $options->target->schema];

				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$host = $this->host($this->config(['register' => 'r1', 'messageSchema' => 's1']), $objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(2, $host->shred('messageSchema', 'hash-9', 'SHREDDED'));
		$this->assertSame([
			[['uuid' => 'u1', 'bsn' => 'SHREDDED'], 'u1', 'r1', 's1'],
			[['uuid' => 'u2', 'bsn' => 'SHREDDED'], 'u2', 'r1', 's1'],
		], $saved);
	}

	/**
	 * A failing lookup is logged and shreds nothing.
	 *
	 * @return void
	 */
	public function testFailedLookupIsLoggedAndShredsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'cryptoShred lookup failed.',
			['exception' => 'db down', 'schemaKey' => 'messageSchema']
		);

		$host = $this->host($this->config(['register' => 'r1', 'messageSchema' => 's1']), $objects, $logger);

		$this->assertSame(0, $host->shred('messageSchema', 'hash', 'blob'));
	}

	/**
	 * A row that fails to save is logged and not counted, the others still go through.
	 *
	 * @return void
	 */
	public function testFailedSaveIsLoggedAndNotCounted(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([['uuid' => 'u1'], ['uuid' => 'u2']]);
		$calls = 0;
		$objects->method('saveObject')->willReturnCallback(
			function () use (&$calls) {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('locked');
				}

				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'cryptoShred save failed.',
			['exception' => 'locked', 'schemaKey' => 'messageSchema']
		);

		$host = $this->host($this->config(['register' => 'r1', 'messageSchema' => 's1']), $objects, $logger);

		$this->assertSame(1, $host->shred('messageSchema', 'hash', 'blob'));
	}
}//end class
