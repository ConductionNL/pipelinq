<?php

/**
 * ClientIdentifierStore: a failing read and an unconfigured write.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ClientIdentifierStore;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The store against a mocked object service.
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientIdentifierStore::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ClientIdentifierStoreTest extends TestCase {

	/**
	 * The store over the given object service and configuration.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param array<string, string>  $config  The app config.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return ClientIdentifierStore
	 */
	private function store(ObjectServiceInterface $objects, array $config, ?LoggerInterface $logger = null): ClientIdentifierStore {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ClientIdentifierStore($objects, $appConfig, $l10n, $logger ?? $this->createMock(LoggerInterface::class), new RegisterResolverService($appConfig));
	}//end store()

	/**
	 * A read that fails for another reason than rights is logged and answered as not found.
	 *
	 * @return void
	 */
	public function testAFailingReadIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Pipelinq: client not read for an identifier check',
			['exception' => 'register down']
		);

		$result = $this->store(objects: $objects, config: ['register' => '7', 'client_schema' => '11'], logger: $logger)
			->read(clientId: 'c-1');

		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $result);
	}//end testAFailingReadIsNotFound()

	/**
	 * Without a client schema nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredWriteIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$result = $this->store(objects: $objects, config: ['register' => '7'])->write(clientId: 'c-1', data: ['name' => 'X']);

		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $result);
	}//end testAnUnconfiguredWriteIsNotFound()
}//end class
