<?php

/**
 * Behavioural tests for the ClientHistoryAccess trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\Pipelinq\Service\Support\ClientHistoryAccess;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The status a caller gets when asking for a client's history.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\ClientHistoryAccess::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
class ClientHistoryAccessTest extends TestCase {

	/**
	 * Build a host whose object service answers or throws what the test says.
	 *
	 * @param array<string, string> $config The app config values.
	 * @param mixed                 $found  The object found, or a Throwable to throw.
	 * @param LoggerInterface|null  $logger The logger.
	 *
	 * @return object The host.
	 */
	private function host(array $config, mixed $found, ?LoggerInterface $logger = null): object {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$objectService = new class($found) {
			public int $calls = 0;

			public function __construct(private mixed $found) {
			}

			public function find(string $id, object $options): mixed {
				$this->calls++;
				if ($this->found instanceof Throwable) {
					throw $this->found;
				}

				return $this->found;
			}
		};

		return new class($appConfig, $objectService, $logger ?? $this->createMock(LoggerInterface::class)) {
			use ClientHistoryAccess;

			private object $registerResolver;

			public function __construct(
				private object $appConfig,
				public object $objectService,
				private object $logger,
			) {
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $appConfig);
			}

			public function call(string $client): int {
				return $this->clientAccess(clientId: $client);
			}
		};
	}//end host()

	/**
	 * A missing register, schema or client id is a server error without reading anything.
	 *
	 * @return void
	 */
	public function testAnIncompleteSetupIsAServerError(): void {
		$full = ['register' => 'r', 'client_schema' => 's'];

		$host = $this->host(['client_schema' => 's'], []);
		$this->assertSame(500, $host->call('c1'));
		$this->assertSame(0, $host->objectService->calls);

		$this->assertSame(500, $this->host(['register' => 'r'], [])->call('c1'));
		$this->assertSame(500, $this->host($full, [])->call(''));
	}//end testAnIncompleteSetupIsAServerError()

	/**
	 * A client that exists answers 200; one that does not answers 404.
	 *
	 * @return void
	 */
	public function testAnExistingClientIsOkAndAMissingOneIsNotFound(): void {
		$config = ['register' => 'r', 'client_schema' => 's'];

		$this->assertSame(200, $this->host($config, ['id' => 'c1'])->call('c1'));
		$this->assertSame(404, $this->host($config, null)->call('c1'));
	}//end testAnExistingClientIsOkAndAMissingOneIsNotFound()

	/**
	 * A caller who may not read the client is forbidden.
	 *
	 * @return void
	 */
	public function testAnUnauthorisedReadIsForbidden(): void {
		$config = ['register' => 'r', 'client_schema' => 's'];

		$this->assertSame(403, $this->host($config, new NotAuthorizedException('no'))->call('c1'));
	}//end testAnUnauthorisedReadIsForbidden()

	/**
	 * An unexpected failure is logged and answered as a server error.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsLoggedAsAServerError(): void {
		$config = ['register' => 'r', 'client_schema' => 's'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertSame(500, $this->host($config, new RuntimeException('boom'), $logger)->call('c1'));
	}//end testAnUnexpectedFailureIsLoggedAsAServerError()

	/**
	 * A "does not exist" exception from any namespace is a plain not found.
	 *
	 * @return void
	 */
	public function testADoesNotExistExceptionIsNotFound(): void {
		$config = ['register' => 'r', 'client_schema' => 's'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$missing = new \OCP\AppFramework\Db\DoesNotExistException('gone');

		$this->assertSame(404, $this->host($config, $missing, $logger)->call('c1'));
	}//end testADoesNotExistExceptionIsNotFound()
}//end class
