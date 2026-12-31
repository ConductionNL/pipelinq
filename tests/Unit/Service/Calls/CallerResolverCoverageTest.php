<?php

/**
 * CallerResolver: missing schemas, the ticket limit, object rows and failed reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\Pipelinq\Service\Calls\CallerResolver;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Service\Calls\CallerResolver::class)]
#[UsesClass(\OCA\Pipelinq\Service\PhoneNormaliser::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class CallerResolverCoverageTest extends TestCase {

	/**
	 * A resolver over this config and object service.
	 *
	 * @param array<string, string> $config  The app config.
	 * @param object                $objects The object service.
	 * @param LoggerInterface|null  $logger  The logger.
	 *
	 * @return CallerResolver
	 */
	private function resolver(array $config, object $objects, ?LoggerInterface $logger = null): CallerResolver {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new CallerResolver($appConfig, $container, new PhoneNormaliser($appConfig, new NullLogger()), ($logger ?? new NullLogger()));
	}//end resolver()

	/**
	 * An object service answering rows per schema.
	 *
	 * @param array<string, array<int, mixed>> $bySchema The rows per schema.
	 *
	 * @return object
	 */
	private function objects(array $bySchema): object {
		return new class ($bySchema) {
			/**
			 * @param array<string, array<int, mixed>> $bySchema The rows.
			 */
			public function __construct(private array $bySchema) {
			}

			/**
			 * @param array<string, mixed> $config The query.
			 * @param bool $_rbac Rights.
			 * @param bool $_multitenancy Tenancy.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->bySchema[$config['filters']['schema']] ?? [];
			}
		};
	}//end objects()

	/**
	 * Without a client schema only contacts are scanned; without a ticket schema
	 * a match has no open tickets. Object rows are read through jsonSerialize.
	 *
	 * @return void
	 */
	public function testContactOnlyWithoutTicketSchema(): void {
		$contact = new class implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'p1', 'name' => 'Piet', 'mobile' => '06 12345678'];
			}
		};
		$resolver = $this->resolver(
			['register' => 'reg', 'contact_schema' => 'contacts', 'default_country_code' => 'NL'],
			$this->objects(['contacts' => [$contact, 'not-a-row', ['id' => 'p2', 'phone' => '0201234567']]])
		);

		self::assertSame(
			[['type' => 'contact', 'id' => 'p1', 'name' => 'Piet', 'openTickets' => []]],
			$resolver->inPipelinq('+31612345678')
		);
	}//end testContactOnlyWithoutTicketSchema()

	/**
	 * At most ten open tickets are listed per match.
	 *
	 * @return void
	 */
	public function testOpenTicketsAreCappedAtTen(): void {
		$tickets = [];
		for ($i = 1; $i <= 12; $i++) {
			$tickets[] = ['id' => 't'.$i, 'client' => 'c1', 'title' => 'T'.$i, 'status' => 'new'];
		}
		$resolver = $this->resolver(
			['register' => 'reg', 'client_schema' => 'clients', 'ticket_schema' => 'tickets', 'default_country_code' => 'NL'],
			$this->objects(['clients' => [['id' => 'c1', 'phone' => '06 12345678']], 'tickets' => $tickets])
		);

		$open = $resolver->inPipelinq('+31612345678')[0]['openTickets'];
		self::assertCount(10, $open);
		self::assertSame('t10', $open[9]['id']);
	}//end testOpenTicketsAreCappedAtTen()

	/**
	 * A read that throws is logged and treated as no rows.
	 *
	 * @return void
	 */
	public function testFailedReadIsLoggedAndEmpty(): void {
		$objects = new class {
			/**
			 * @param mixed ...$args Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(mixed ...$args): array {
				throw new RuntimeException('db down');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('CallerResolver: a read failed', ['schema' => 'clients', 'exception' => 'db down']);

		$resolver = $this->resolver(['register' => 'reg', 'client_schema' => 'clients'], $objects, $logger);
		self::assertSame([], $resolver->inPipelinq('+31612345678'));
	}//end testFailedReadIsLoggedAndEmpty()
}//end class
