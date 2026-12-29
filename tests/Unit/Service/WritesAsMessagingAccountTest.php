<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\MessagingServiceAccount;
use OCA\Pipelinq\Service\ServiceAccountUnavailableException;
use OCA\Pipelinq\Service\WritesAsMessagingAccount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The messaging-account runner and the contact lookup by phone number.
 */
#[CoversClass(\OCA\Pipelinq\Service\WritesAsMessagingAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\PhoneNeedles::class)]
class WritesAsMessagingAccountTest extends TestCase {
	private function host(ContainerInterface $container, ?object $objectService = null, ?LoggerInterface $logger = null): object {
		return new class($container, $objectService, $logger) {
			use WritesAsMessagingAccount;

			private const LOOKUP_SCOPE = ['_rbac' => false, '_multitenancy' => false];

			private const DEFAULT_CONTACT_SCHEMA_SLUG = 'contact';

			public function __construct(
				private ContainerInterface $container,
				private ?object $objectService,
				private ?LoggerInterface $logger,
			) {
			}

			public function run(callable $writes): array {
				return $this->asMessagingAccount(writes: $writes);
			}

			public function find(string $phone): string {
				return $this->findContactByPhone(phone: $phone);
			}

			private function getObjectService(): ?object {
				return $this->objectService;
			}

			private function getRegisterSlug(): string {
				return 'pipelinq';
			}

			private function resolveSchemaSlug(string $key, string $default): string {
				return $default;
			}

			private function extractId(array $payload): string {
				return (string)($payload['id'] ?? '');
			}

			private function toArray(mixed $value): array {
				return (array)$value;
			}
		};
	}

	private function objectServiceReturning(array $byCall): object {
		return new class($byCall) {
			public array $configs = [];

			public function __construct(private array $byCall) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->configs[] = $config;
				return array_shift($this->byCall) ?? [];
			}
		};
	}

	public function testTheWritesRunAsTheMessagingAccount(): void {
		$account = $this->createMock(originalClassName: MessagingServiceAccount::class);
		$account->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(MessagingServiceAccount::class)->willReturn($account);

		$result = $this->host(container: $container)->run(writes: static fn (): array => ['status' => 'ok']);

		$this->assertSame(['status' => 'ok'], $result);
	}

	public function testNoAccountMeansServiceUnavailableAndAnErrorInTheLog(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('nope'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$result = $this->host(container: $container, logger: $logger)->run(writes: static fn (): array => ['status' => 'ok']);

		$this->assertSame(['status' => 'serviceUnavailable'], $result);
	}

	public function testAnUnavailableAccountMeansServiceUnavailable(): void {
		$account = $this->createMock(originalClassName: MessagingServiceAccount::class);
		$account->method('runAs')->willThrowException(new ServiceAccountUnavailableException('down'));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($account);

		$result = $this->host(container: $container)->run(writes: static fn (): array => ['status' => 'ok']);

		$this->assertSame(['status' => 'serviceUnavailable'], $result);
	}

	public function testWithoutAnObjectServiceNoContactIsFound(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		$this->assertSame('', $this->host(container: $container)->find(phone: '+31786123341'));
	}

	public function testAnExactPhoneMatchWinsWithoutTheTailScan(): void {
		$objectService = $this->objectServiceReturning(byCall: [[['id' => 'c-1']]]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		$id = $this->host(container: $container, objectService: $objectService)->find(phone: '+31786123341');

		$this->assertSame('c-1', $id);
		$this->assertCount(1, $objectService->configs);
		$this->assertSame('+31786123341', $objectService->configs[0]['filters']['phone']);
		$this->assertSame('pipelinq', $objectService->configs[0]['filters']['register']);
		$this->assertSame('contact', $objectService->configs[0]['filters']['schema']);
	}

	public function testANumberTypedWithSpacesIsFoundByItsLastNineDigits(): void {
		$objectService = $this->objectServiceReturning(byCall: [
			[],
			[['id' => 'c-9', 'phone' => '020 111 22 33'], ['id' => 'c-2', 'phone' => '078 612 33 41']],
		]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		$id = $this->host(container: $container, objectService: $objectService)->find(phone: '+31786123341');

		$this->assertSame('c-2', $id);
		$this->assertCount(2, $objectService->configs);
		$this->assertArrayNotHasKey('phone', $objectService->configs[1]['filters']);
		$this->assertSame(500, $objectService->configs[1]['limit']);
	}

	public function testNoContactMatchesAnUnknownNumber(): void {
		$objectService = $this->objectServiceReturning(byCall: [[], [['id' => 'c-9', 'phone' => '020 111 22 33']]]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		$this->assertSame('', $this->host(container: $container, objectService: $objectService)->find(phone: '+31786123341'));
	}

	public function testANumberTooShortForATailFindsNothingAfterTheExactLookup(): void {
		$objectService = $this->objectServiceReturning(byCall: [[]]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);

		$this->assertSame('', $this->host(container: $container, objectService: $objectService)->find(phone: '12345'));
		$this->assertCount(1, $objectService->configs);
	}
}
