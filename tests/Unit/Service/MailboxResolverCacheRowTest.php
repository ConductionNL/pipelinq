<?php

/**
 * Unit tests for the cache row MailboxResolver stores and the filter it reads it with.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/berichtenbox/spec.md#requirement-bsn-mailbox-resolution-with-ttl-cache-req-mailbox-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\EncryptionService;
use OCA\Pipelinq\Service\LogiusConnector;
use OCA\Pipelinq\Service\MailboxResolver;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A mailbox answer is cached for 24 hours by BSN hash, and the BSN never appears in plaintext.
 */
#[CoversClass(MailboxResolver::class)]
#[UsesClass(\OCA\Pipelinq\Service\EncryptionService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class MailboxResolverCacheRowTest extends TestCase {
	private const BSN = '123456789';

	/**
	 * The filters the cache was searched with.
	 *
	 * @var array<string, mixed>
	 */
	private array $searchedFilters = [];

	/**
	 * The row the resolver saved.
	 *
	 * @var array<string, mixed>
	 */
	private array $savedRow = [];

	/**
	 * Resolve BSN 123456789 on an empty cache, with Logius answering that a mailbox exists.
	 *
	 * @return array<string, mixed> The resolution.
	 */
	private function resolveOnEmptyCache(): array {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			function (mixed ...$args): array {
				$config = ($args['config'] ?? $args[0]);
				$this->searchedFilters = $config['filters'];
				return [];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (mixed ...$args): array {
				$this->savedRow = ($args['object'] ?? $args[0]);
				return $this->savedRow;
			}
		);

		$connector = $this->createMock(LogiusConnector::class);
		$connector->method('checkMailboxExists')->willReturn(true);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('unit-secret-for-mailbox-cache-row-tests');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg-1',
				'mailboxResolution_schema' => 'sch-mr',
				default => $default,
			}
		);

		$resolver = new MailboxResolver(
			$appConfig,
			new EncryptionService($config, $this->createMock(LoggerInterface::class)),
			$connector,
			$this->createMock(LoggerInterface::class),
			objectService: $objectService,
		);

		return $resolver->resolve(self::BSN, 'tenant-a');
	}//end resolveOnEmptyCache()

	/**
	 * The stored answer expires 24 hours after it was resolved.
	 *
	 * @return void
	 */
	public function testTheStoredAnswerExpiresAfterTwentyFourHours(): void {
		$this->resolveOnEmptyCache();

		$resolvedAt = new DateTimeImmutable($this->savedRow['resolvedAt']);
		$expiresAt = new DateTimeImmutable($this->savedRow['expiresAt']);

		$this->assertSame(expected: 86400, actual: ($expiresAt->getTimestamp() - $resolvedAt->getTimestamp()));
		$this->assertTrue(condition: $this->savedRow['mailboxAvailable']);
	}//end testTheStoredAnswerExpiresAfterTwentyFourHours()

	/**
	 * The cache is searched by the keyed hash, never by the plaintext BSN.
	 *
	 * @return void
	 */
	public function testTheCacheIsSearchedByHashNotByPlaintextBsn(): void {
		$result = $this->resolveOnEmptyCache();

		$this->assertSame(expected: $result['bsnHash'], actual: $this->searchedFilters['bsnHash']);
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{64}$/', string: $result['bsnHash']);
		$this->assertNotSame(expected: hash('sha256', self::BSN), actual: $result['bsnHash'], message: 'the hash is keyed (HMAC), not a plain SHA-256 of the BSN');
		$this->assertStringNotContainsString(needle: self::BSN, haystack: json_encode($this->searchedFilters));
	}//end testTheCacheIsSearchedByHashNotByPlaintextBsn()

	/**
	 * The stored row holds the BSN encrypted, and its hash is the one the cache is searched by.
	 *
	 * @return void
	 */
	public function testTheStoredRowKeepsTheBsnEncrypted(): void {
		$result = $this->resolveOnEmptyCache();

		$this->assertNotSame(expected: self::BSN, actual: $this->savedRow['bsn']);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: json_encode($this->savedRow));
		$this->assertSame(expected: $result['bsnHash'], actual: $this->savedRow['bsnHash']);
	}//end testTheStoredRowKeepsTheBsnEncrypted()
}//end class
