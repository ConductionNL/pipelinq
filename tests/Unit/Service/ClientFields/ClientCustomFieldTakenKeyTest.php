<?php

/**
 * Tests that a custom client field whose key the client schema already uses is refused.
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
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldService;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldStore;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A label whose key the client schema already carries is refused with its message.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
final class ClientCustomFieldTakenKeyTest extends TestCase {

	/**
	 * Adding "Email" is refused with 409 and the documented message, and
	 * neither the schema nor the stored field list changes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAnEmailFieldIsRefusedWithItsMessage(): void {
		$schema = new class {
			/**
			 * @var array<string, mixed>
			 */
			public array $properties = ['name' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email']];

			/**
			 * @return array<string, mixed>
			 */
			public function getProperties(): array {
				return $this->properties;
			}

			/**
			 * @param array<string, mixed> $properties The properties.
			 *
			 * @return void
			 */
			public function setProperties(array $properties): void {
				$this->properties = $properties;
			}
		};
		$before = $schema->properties;

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => '7',
				'client_schema' => '3',
				default => $default,
			}
		);
		$appConfig->expects($this->never())->method('setValueString');

		$rematerialiser = new class ($schema) {
			/**
			 * @param object $schema The schema.
			 */
			public function __construct(private object $schema) {
			}

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return object
			 */
			public function table(string $register, string $schema): object {
				return (object) ['schema' => $this->schema];
			}
		};
		$mapper = new class {
			/**
			 * How often the schema was saved.
			 *
			 * @var integer
			 */
			public int $updates = 0;

			/**
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				$this->updates++;
				return $schema;
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match (true) {
				str_ends_with($id, 'CalculationRematerialiser') => $rematerialiser,
				default => $mapper,
			}
		);

		$service = new ClientCustomFieldService(
			store: new ClientCustomFieldStore(appConfig: $appConfig),
			container: $container,
			jobList: $this->createMock(originalClassName: IJobList::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig)
		);

		try {
			$service->add(data: ['label' => 'Email', 'type' => 'text']);
			$this->fail(message: 'A key the client schema already uses must be refused.');
		} catch (ClientCustomFieldException $e) {
			$this->assertSame(expected: 409, actual: $e->httpStatus);
			$this->assertSame(expected: 'The client schema already has a field with this name.', actual: $e->getMessage());
		}

		$this->assertSame(expected: 0, actual: $mapper->updates);
		$this->assertSame(expected: $before, actual: $schema->properties);
	}//end testAnEmailFieldIsRefusedWithItsMessage()
}//end class
