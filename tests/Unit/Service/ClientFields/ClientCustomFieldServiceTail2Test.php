<?php

/**
 * Tail tests for ClientCustomFieldService: the OpenRegister failure paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A missing schema or ObjectService answers 503; duplicate rows count once; a failed clear is logged.
 *
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientFields\ClientCustomFieldService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ClientFields\ClientCustomFields::class)]
#[UsesClass(\OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException::class)]
#[UsesClass(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesClass(\OCA\Pipelinq\Service\ClientFields\ClientFieldValues::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class ClientCustomFieldServiceTail2Test extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service over a container that answers with the given callback.
	 *
	 * @param callable $get Resolves a service id.
	 *
	 * @return ClientCustomFieldService
	 */
	private function service(callable $get): ClientCustomFieldService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['register' => '7', 'client_schema' => '3'][$key] ?? $default)
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback($get);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ClientCustomFieldService(
			appConfig: $appConfig,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
			container: $container,
			jobList: $this->createMock(originalClassName: IJobList::class),
			logger: $this->logger
		);
	}//end service()

	/**
	 * When the rematerialiser throws, adding answers 503 and logs why.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaAnswers503(): void {
		$service = $this->service(
			static function (string $id): object {
				throw new RuntimeException('no such schema');
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'ClientCustomFieldService: client schema not found',
			['exception' => 'no such schema']
		);

		try {
			$service->add(data: ['label' => 'Contractnummer', 'type' => 'text']);
			$this->fail(message: 'An unresolvable schema must be refused.');
		} catch (ClientCustomFieldException $e) {
			$this->assertSame(expected: 503, actual: $e->httpStatus);
			$this->assertSame(expected: 'The client schema cannot be found in OpenRegister.', actual: $e->getMessage());
		}
	}//end testAnUnresolvableSchemaAnswers503()

	/**
	 * Without an ObjectService the purge answers 503.
	 *
	 * @return void
	 */
	public function testAMissingObjectServiceAnswers503(): void {
		$service = $this->service(
			static function (string $id): object {
				throw new RuntimeException('not installed');
			}
		);

		$this->expectException(exception: ClientCustomFieldException::class);
		$this->expectExceptionMessage(message: 'OpenRegister is not available.');
		$this->expectExceptionCode(code: 503);
		$service->purge(key: 'oudId');
	}//end testAMissingObjectServiceAnswers503()

	/**
	 * Repeated and id-less rows are skipped; a client whose save fails is logged and not counted.
	 *
	 * @return void
	 */
	public function testDuplicatesCountOnceAndAFailedClearIsNotCounted(): void {
		$objects = new class {
			/**
			 * @var array<int, string>
			 */
			public array $saved = [];

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config): array {
				return [
					['id' => 'c1', 'oudId' => 'L-1'],
					['@self' => ['id' => 'c2'], 'oudId' => 'L-2'],
					['id' => 'c1', 'oudId' => 'L-1'],
					['name' => 'no id', 'oudId' => 'L-9'],
				];
			}

			/**
			 * @param array<string, mixed> $object  The client.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options): array {
				$id = (string) ($object['id'] ?? $object['@self']['id']);
				if ($id === 'c2') {
					throw new RuntimeException('locked');
				}

				$this->saved[] = $id;
				return $object;
			}
		};
		$service = $this->service(static fn (string $id): object => $objects);
		$this->logger->expects($this->once())->method('warning')->with(
			'ClientCustomFieldService: a client kept a deleted field',
			['id' => 'c2', 'exception' => 'locked']
		);

		$this->assertSame(expected: 1, actual: $service->purge(key: 'oudId'));
		$this->assertSame(expected: ['c1'], actual: $objects->saved);
	}//end testDuplicatesCountOnceAndAFailedClearIsNotCounted()
}//end class
