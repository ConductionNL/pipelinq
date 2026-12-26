<?php

/**
 * Unit tests for MailboxResolver — TTL cache hit/miss, Logius fallback,
 * opted-out marking.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-MAILBOX-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\EncryptionService;
use OCA\Pipelinq\Service\LogiusConnector;
use OCA\Pipelinq\Service\MailboxResolver;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;

/**
 * Tests for MailboxResolver.
 */
class MailboxResolverTest extends TestCase {
	/**
	 * Make an EncryptionService with a deterministic system secret.
	 *
	 * @return EncryptionService
	 */
	private function makeEncryption(): EncryptionService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('unit-secret-for-mailbox-resolver-tests');
		return new EncryptionService($config,
			$this->createMock(LoggerInterface::class)
		);
	}//end makeEncryption()

	/**
	 * Build a resolver wired to mocks and capture saved rows in $savedRows.
	 *
	 * @param ObjectServiceInterface $objectService Object service mock.
	 * @param LogiusConnector $connector Connector mock.
	 *
	 * @return MailboxResolver
	 */
	private function buildResolver(ObjectServiceInterface $objectService, LogiusConnector $connector): MailboxResolver {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'reg-1',
					'mailboxResolution_schema' => 'sch-mr',
					default => $default,
				};
			}
		);

		return new MailboxResolver($appConfig,
			$this->makeEncryption(),
			$connector,
			$this->createMock(LoggerInterface::class),
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end buildResolver()

	/**
	 * Cache miss → Logius call → cache write.
	 *
	 * @return void
	 */
	public function testCacheMissCallsLogius(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([]);
		// saveObject must be called once with mailboxAvailable=true.
		$captured = null;
		$objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (...$args) use (&$captured) {
				$args = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
				$named = func_get_args();
				$captured = $named[0]; // First positional arg is the object array.
				return $named[0];
			});

		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->once())
			->method('checkMailboxExists')
			->with('123456789')
			->willReturn(true);

		$resolver = $this->buildResolver($objectService, $connector);
		$result = $resolver->resolve('123456789', 'tenant-a');

		$this->assertTrue($result['mailboxAvailable']);
		$this->assertSame('logius', $result['source']);
		$this->assertNotNull($captured);
	}//end testCacheMissCallsLogius()

	/**
	 * Cache hit short-circuits Logius.
	 *
	 * Because buildResolver() builds a fresh EncryptionService internally
	 * we cannot reuse a local one to pre-compute the hash; instead we
	 * return a row keyed by *any* bsnHash and rely on the resolver
	 * accepting it because the mock returns it unconditionally.
	 *
	 * @return void
	 */
	public function testCacheHitSkipsLogius(): void {
		$future = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+1 hour');

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([[
			'bsnHash' => str_repeat('a', 64),
			'mailboxAvailable' => true,
			'expiresAt' => $future->format(DATE_ATOM),
			'resolvedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		]]);
		$objectService->expects($this->never())->method('saveObject');

		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->never())->method('checkMailboxExists');

		$resolver = $this->buildResolver($objectService, $connector);
		$result = $resolver->resolve('123456789', 'tenant-a');
		$this->assertTrue($result['mailboxAvailable']);
		$this->assertSame('cache', $result['source']);
	}//end testCacheHitSkipsLogius()

	/**
	 * Expired cache row → forces Logius call.
	 *
	 * @return void
	 */
	public function testExpiredCacheFallsThrough(): void {
		$past = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 hour');

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([[
			'bsnHash' => 'expired-hash',
			'mailboxAvailable' => true,
			'expiresAt' => $past->format(DATE_ATOM),
		]]);
		$objectService->expects($this->once())->method('saveObject');

		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->once())
			->method('checkMailboxExists')
			->willReturn(false);

		$resolver = $this->buildResolver($objectService, $connector);
		$result = $resolver->resolve('123456789', 'tenant-a');
		$this->assertFalse($result['mailboxAvailable']);
		$this->assertSame('logius', $result['source']);
	}//end testExpiredCacheFallsThrough()

	// testMarkOptedOut was removed with MailboxResolver::markOptedOut(). The
	// opt-out record is written by OptOutService (recordLocalOptOut /
	// recordFromBrpResponse), which is the live, routed path; the resolver
	// never had a caller for its own copy.
	/**
	 * A failing Logius check is logged and treated as no mailbox, and the
	 * answer is still cached.
	 *
	 * @return void
	 */
	public function testLogiusFailureIsTreatedAsUnavailable(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([]);
		$objectService->expects($this->once())->method('saveObject');
		$connector = $this->createMock(LogiusConnector::class);
		$connector->method('checkMailboxExists')->willThrowException(new \RuntimeException('logius down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Berichtenbox mailbox check failed; treating as unavailable.',
			['exception' => 'logius down']
		);

		$result = $this->resolverWith(objectService: $objectService, connector: $connector, logger: $logger)
			->resolve('123456789', 'tenant-a');

		$this->assertFalse($result['mailboxAvailable']);
		$this->assertSame('logius', $result['source']);
	}//end testLogiusFailureIsTreatedAsUnavailable()

	/**
	 * A failing cache lookup is logged and falls through to Logius.
	 *
	 * @return void
	 */
	public function testCacheLookupFailureFallsThroughToLogius(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException('db gone'));
		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->once())->method('checkMailboxExists')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('MailboxResolver cache lookup failed.', ['exception' => 'db gone']);

		$result = $this->resolverWith(objectService: $objectService, connector: $connector, logger: $logger)
			->resolve('123456789', 'tenant-a');

		$this->assertTrue($result['mailboxAvailable']);
		$this->assertSame('logius', $result['source']);
	}//end testCacheLookupFailureFallsThroughToLogius()

	/**
	 * Cache rows that are not payloads, or carry no or an unreadable expiry,
	 * are no hit.
	 *
	 * @return void
	 */
	public function testUnusableCacheRowsAreNoHit(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([
			42,
			['mailboxAvailable' => true, 'expiresAt' => 1893456000],
			['mailboxAvailable' => true, 'expiresAt' => 'not a date'],
		]);
		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->once())->method('checkMailboxExists')->willReturn(false);

		$result = $this->resolverWith(objectService: $objectService, connector: $connector)->resolve('123456789', 'tenant-a');

		$this->assertFalse($result['mailboxAvailable']);
		$this->assertSame('logius', $result['source']);
	}//end testUnusableCacheRowsAreNoHit()

	/**
	 * Without a configured register and schema the resolver refuses.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaThrows(): void {
		$connector = $this->createMock(LogiusConnector::class);
		$connector->expects($this->never())->method('checkMailboxExists');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('MailboxResolution register or schema not configured.');

		$this->resolverWith(
			objectService: $this->createMock(ObjectServiceInterface::class),
			connector: $connector,
			schema: '',
		)->resolve('123456789', 'tenant-a');
	}//end testUnconfiguredSchemaThrows()

	/**
	 * Build a resolver with a given logger and schema setting.
	 *
	 * @param ObjectServiceInterface $objectService Object service mock.
	 * @param LogiusConnector $connector Connector mock.
	 * @param LoggerInterface|null $logger Logger, or a silent mock.
	 * @param string $schema The configured mailboxResolution schema.
	 *
	 * @return MailboxResolver
	 */
	private function resolverWith(
		ObjectServiceInterface $objectService,
		LogiusConnector $connector,
		?LoggerInterface $logger = null,
		string $schema = 'sch-mr',
	): MailboxResolver {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg-1',
				'mailboxResolution_schema' => $schema,
				default => $default,
			}
		);

		return new MailboxResolver(
			$appConfig,
			$this->makeEncryption(),
			$connector,
			($logger ?? $this->createMock(LoggerInterface::class)),
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end resolverWith()
}//end class
