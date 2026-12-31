<?php

/**
 * Unit tests for the MailboxResolver cache contract: what is stored, what is
 * queried and how long a row lives.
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
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\EncryptionService;
use OCA\Pipelinq\Service\LogiusConnector;
use OCA\Pipelinq\Service\MailboxResolver;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the stored row and the cache query of MailboxResolver.
 */
class MailboxResolverCacheContractTest extends TestCase {
	private const BSN = '123456789';

	private const TENANT = 'tenant-a';

	/**
	 * Build the encryption service with a fixed secret.
	 *
	 * @return EncryptionService
	 */
	private function makeEncryption(): EncryptionService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('unit-secret-for-cache-contract-tests');

		return new EncryptionService($config, $this->createMock(LoggerInterface::class));
	}//end makeEncryption()

	/**
	 * Resolve once against an empty cache and return what was queried and stored.
	 *
	 * @return array{query: mixed, saved: mixed, result: array}
	 */
	private function resolveOnEmptyCache(): array {
		$query = null;
		$saved = null;

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			function (...$args) use (&$query): array {
				$query = $args;
				return [];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$args) use (&$saved): array {
				$saved = $args;
				return [];
			}
		);

		$connector = $this->createMock(LogiusConnector::class);
		$connector->method('checkMailboxExists')->willReturn(true);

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

		$resolver = new MailboxResolver(
			$appConfig,
			$this->makeEncryption(),
			$connector,
			$this->createMock(LoggerInterface::class),
			objectService: $objectService,
		);
		$result   = $resolver->resolve(self::BSN, self::TENANT);

		return ['query' => $query, 'saved' => $saved, 'result' => $result];
	}//end resolveOnEmptyCache()

	/**
	 * The cache is looked up by the keyed hash, never by the plaintext BSN.
	 *
	 * @return void
	 */
	public function testCacheLookupUsesTheKeyedHashOnly(): void {
		$run  = $this->resolveOnEmptyCache();
		$hash = $this->makeEncryption()->hashBsn(self::BSN, self::TENANT);

		$this->assertNotSame(self::BSN, $hash);
		$this->assertSame($hash, $run['result']['bsnHash']);
		$this->assertStringContainsString($hash, json_encode($run['query'], JSON_THROW_ON_ERROR));
		$this->assertStringNotContainsString(self::BSN, json_encode($run['query'], JSON_THROW_ON_ERROR));
	}//end testCacheLookupUsesTheKeyedHashOnly()

	/**
	 * The stored row keeps the BSN encrypted and the hash beside it.
	 *
	 * @return void
	 */
	public function testStoredRowHoldsTheEncryptedBsnAndItsHash(): void {
		$run = $this->resolveOnEmptyCache();
		$row = $run['saved'][0];

		$this->assertIsArray($row);
		$this->assertNotSame(self::BSN, $row['bsn']);
		$this->assertStringNotContainsString(self::BSN, json_encode($run['saved'][0], JSON_THROW_ON_ERROR));
		$this->assertSame(self::BSN, $this->makeEncryption()->decrypt($row['bsn'], self::TENANT));
		$this->assertSame($run['result']['bsnHash'], $row['bsnHash']);
		$this->assertTrue($row['mailboxAvailable']);
	}//end testStoredRowHoldsTheEncryptedBsnAndItsHash()

	/**
	 * The stored row expires 24 hours after it was resolved.
	 *
	 * @return void
	 */
	public function testStoredRowExpiresAfterTwentyFourHours(): void {
		$run      = $this->resolveOnEmptyCache();
		$row      = $run['saved'][0];
		$resolved = new DateTimeImmutable($row['resolvedAt']);
		$expires  = new DateTimeImmutable($row['expiresAt']);

		$this->assertSame(86400, MailboxResolver::DEFAULT_TTL_SECONDS);
		$this->assertSame(86400, $expires->getTimestamp() - $resolved->getTimestamp());
		$this->assertSame($row['expiresAt'], $run['result']['expiresAt']);
	}//end testStoredRowExpiresAfterTwentyFourHours()
}//end class
