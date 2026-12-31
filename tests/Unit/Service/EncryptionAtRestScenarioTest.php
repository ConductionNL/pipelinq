<?php

/**
 * What the stored form of a BSN looks like: encrypted, never readable, and found by a keyed hash.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-ENCRYPTION-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\EncryptionService;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The stored BSN is AES-256-GCM ciphertext and lookups use an HMAC-SHA256 hash.
 */
#[CoversClass(\OCA\Pipelinq\Service\EncryptionService::class)]
class EncryptionAtRestScenarioTest extends TestCase {

	private const BSN = '123456782';

	/**
	 * Build the service with a fixed system secret.
	 *
	 * @param LoggerInterface|null $logger The logger to hand the service.
	 * @param string               $secret The system secret the keys derive from.
	 *
	 * @return EncryptionService
	 */
	private function service(?LoggerInterface $logger=null, string $secret='unit-test-secret-1234567890abcdef'): EncryptionService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static function (string $key, mixed $default=null) use ($secret): string {
				return ($key === 'secret') ? $secret : (string) ($default ?? '');
			}
		);

		return new EncryptionService($config, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end service()

	/**
	 * The stored value is a 12-byte IV, the ciphertext and a 16-byte tag, and holds no plain BSN.
	 *
	 * @return void
	 */
	public function testTheStoredValueIsIvCiphertextAndTagWithoutThePlainBsn(): void {
		$stored = $this->service()->encrypt(self::BSN, 'tenant-a');
		$raw    = base64_decode($stored, true);

		$this->assertNotFalse(condition: $raw);
		$this->assertSame(expected: 12 + strlen(self::BSN) + 16, actual: strlen($raw));
		$this->assertStringNotContainsString(needle: self::BSN, haystack: $stored);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: $raw);
	}//end testTheStoredValueIsIvCiphertextAndTagWithoutThePlainBsn()

	/**
	 * Encrypting the same BSN twice gives different stored values, each of which reads back.
	 *
	 * @return void
	 */
	public function testEachEncryptionUsesAFreshIvAndStillReadsBack(): void {
		$service = $this->service();
		$first   = $service->encrypt(self::BSN, 'tenant-a');
		$second  = $service->encrypt(self::BSN, 'tenant-a');

		$this->assertNotSame(expected: $first, actual: $second);
		$this->assertSame(expected: self::BSN, actual: $service->decrypt($first, 'tenant-a'));
		$this->assertSame(expected: self::BSN, actual: $service->decrypt($second, 'tenant-a'));
	}//end testEachEncryptionUsesAFreshIvAndStillReadsBack()

	/**
	 * A changed byte in the stored value is refused, and the refusal log never names the BSN.
	 *
	 * @return void
	 */
	public function testATamperedValueIsRefusedAndTheLogNeverNamesTheBsn(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string|\Stringable $message, array $context=[]) use (&$logged): void {
				$logged[] = $message.json_encode($context);
			}
		);
		$service = $this->service(logger: $logger);

		$raw    = base64_decode($service->encrypt(self::BSN, 'tenant-a'), true);
		$raw[12] = chr(ord($raw[12]) ^ 1);

		try {
			$service->decrypt(base64_encode($raw), 'tenant-a');
			$this->fail('A tampered value must not decrypt.');
		} catch (RuntimeException $exception) {
			$this->assertStringNotContainsString(needle: self::BSN, haystack: $exception->getMessage());
		}

		$this->assertNotEmpty(actual: $logged);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: implode('', $logged));
	}//end testATamperedValueIsRefusedAndTheLogNeverNamesTheBsn()

	/**
	 * The lookup hash is a 64-character hex HMAC-SHA256 that does not contain the BSN.
	 *
	 * @return void
	 */
	public function testTheLookupHashIsAHexHmacThatDoesNotContainTheBsn(): void {
		$hash = $this->service()->hashBsn(self::BSN, 'tenant-a');

		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{64}$/', string: $hash);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: $hash);
		$this->assertSame(expected: $hash, actual: $this->service()->hashBsn(self::BSN, 'tenant-a'));
	}//end testTheLookupHashIsAHexHmacThatDoesNotContainTheBsn()

	/**
	 * The hash depends on the tenant key and the system secret, so it is no bare digest of the BSN.
	 *
	 * @return void
	 */
	public function testTheHashIsKeyedPerTenantAndPerSecret(): void {
		$hash = $this->service()->hashBsn(self::BSN, 'tenant-a');

		$this->assertNotSame(expected: hash('sha256', self::BSN), actual: $hash);
		$this->assertNotSame(expected: $hash, actual: $this->service()->hashBsn(self::BSN, 'tenant-b'));
		$this->assertNotSame(
			expected: $hash,
			actual: $this->service(secret: 'another-system-secret-1234567890')->hashBsn(self::BSN, 'tenant-a')
		);
	}//end testTheHashIsKeyedPerTenantAndPerSecret()
}//end class
