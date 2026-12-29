<?php

/**
 * Unit tests for DemoSeedContext.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Demo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Demo\DemoSeedContext;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The demo seed context resolves the register, the schemas, the seed definitions and the object service, or nothing.
 */
class DemoSeedContextTest extends TestCase {

	/**
	 * Build the context over a config holding the given values.
	 *
	 * @param array<string, string> $config        The app config by key; its `register` is what the register resolver finds.
	 * @param ContainerInterface    $container     The container.
	 * @param string                $ticketSchema  What TicketService answers as the ticket schema.
	 * @param LoggerInterface|null  $logger        The logger.
	 *
	 * @return DemoSeedContext
	 */
	private function context(array $config, ContainerInterface $container, string $ticketSchema = '', ?LoggerInterface $logger = null): DemoSeedContext {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$tickets = $this->createStub(TicketService::class);
		$tickets->method('getSchemaId')->willReturn($ticketSchema);

		$resolver = $this->createStub(RegisterResolverServiceInterface::class);
		$resolver->method('resolve')->willReturn($config['register'] ?? '');

		return new DemoSeedContext($appConfig, $container, $tickets, $logger ?? $this->createStub(LoggerInterface::class), $resolver);
	}

	/**
	 * A container that answers the given object service, or throws.
	 *
	 * @param object|null $service The object service, or null to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(?object $service): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service): object {
				if ($service === null || $id !== 'OCA\OpenRegister\Service\ObjectService') {
					throw new RuntimeException('no service');
				}

				return $service;
			}
		);

		return $container;
	}

	/**
	 * With everything configured it answers the object service, the register, the schema ids by key and the seed definitions.
	 *
	 * @return void
	 */
	public function testItResolvesTheStoreAndTheDefinitions(): void {
		$service = new \stdClass();
		$context = $this->context(
			['register' => 'reg-1', 'client_schema' => 'sch-client', 'ticket_schema' => 'ignored'],
			$this->container($service),
			'sch-ticket'
		);

		$result = $context->resolve(['client_schema', DemoSeedContext::TICKET_SCHEMA_KEY]);

		$this->assertNotNull($result);
		$this->assertSame($service, $result[0]);
		$this->assertSame('reg-1', $result[1]);
		$this->assertSame(['client_schema' => 'sch-client', 'ticket_schema' => 'sch-ticket'], $result[2]);
		$expected = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/demo_seed_data.json'), true);
		$this->assertSame($expected, $result[3]);
	}

	/**
	 * Without a register nothing is resolved and the container is not asked.
	 *
	 * @return void
	 */
	public function testWithoutARegisterThereIsNoContext(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull($this->context(['client_schema' => 'sch-client'], $container)->resolve(['client_schema']));
	}

	/**
	 * A schema key without an id, including a ticket schema TicketService cannot name, leaves no context.
	 *
	 * @return void
	 */
	public function testAMissingSchemaIdLeavesNoContext(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull($this->context(['register' => 'reg-1'], $container)->resolve(['client_schema']));
		$this->assertNull(
			$this->context(['register' => 'reg-1', 'ticket_schema' => 'sch-config'], $container, '')
				->resolve([DemoSeedContext::TICKET_SCHEMA_KEY])
		);
	}

	/**
	 * Without OpenRegister's object service the failure is logged and there is no context.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectServiceTheFailureIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq demo seed: OpenRegister ObjectService unavailable', ['exception' => 'no service']);

		$context = $this->context(['register' => 'reg-1', 'client_schema' => 'sch-client'], $this->container(null), '', $logger);

		$this->assertNull($context->resolve(['client_schema']));
	}
}
