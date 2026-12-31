<?php

/**
 * What a stored BSN looks like at rest and how a rotated key keeps it readable.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * The stored form of a BSN hides it, differs per message, and survives a key rotation.
 */
#[CoversClass(EncryptionService::class)]
class EncryptionServiceAtRestTest extends TestCase {

	/**
	 * The service over a fixed instance secret.
	 *
	 * @param LoggerInterface $logger The logger the service writes to.
	 *
	 * @return EncryptionService
	 */
	private function service(LoggerInterface $logger): EncryptionService {
		$config = $this->createStub(originalClassName: IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static function (string $key, mixed $default=null): string {
				if ($key === 'secret') {
					return 'at-rest-test-secret-1234567890';
				}

				return (string)($default ?? '');
			}
		);

		return new EncryptionService(config: $config, logger: $logger);
	}//end service()

	/**
	 * A vault that hands out one key to encrypt with and a list of keys to decrypt with.
	 *
	 * @param string        $encryptionKey  The key new values are encrypted with.
	 * @param array<string> $decryptionKeys The keys a stored value may be decrypted with.
	 *
	 * @return object
	 */
	private function vault(string $encryptionKey, array $decryptionKeys): object {
		return new class ($encryptionKey, $decryptionKeys) {
			/**
			 * @param string        $encryptionKey  The key new values are encrypted with.
			 * @param array<string> $decryptionKeys The keys a stored value may be decrypted with.
			 */
			public function __construct(private string $encryptionKey, private array $decryptionKeys) {
			}

			/**
			 * @param string $tenantId The tenant.
			 *
			 * @return string
			 */
			public function getEncryptionKey(string $tenantId): string {
				return $this->encryptionKey;
			}

			/**
			 * @param string $tenantId The tenant.
			 *
			 * @return array<string>
			 */
			public function getDecryptionKeys(string $tenantId): array {
				return $this->decryptionKeys;
			}
		};
	}//end vault()

	/**
	 * The stored BSN does not contain the number, and the same BSN encrypts to a different value each time.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md
	 *
	 * @return void
	 */
	public function testTheStoredBsnHidesTheNumberAndDiffersPerMessage(): void {
		$service = $this->service(logger: $this->createStub(originalClassName: LoggerInterface::class));

		$first  = $service->encrypt(plaintext: '111222333', tenantId: 'tenant-a');
		$second = $service->encrypt(plaintext: '111222333', tenantId: 'tenant-a');

		self::assertStringNotContainsString(needle: '111222333', haystack: $first);
		self::assertStringNotContainsString(needle: '111222333', haystack: (string)base64_decode($first, true));
		self::assertNotSame(expected: $first, actual: $second);
		self::assertSame(expected: '111222333', actual: $service->decrypt(ciphertext: $first, tenantId: 'tenant-a'));
		self::assertSame(expected: '111222333', actual: $service->decrypt(ciphertext: $second, tenantId: 'tenant-a'));
	}//end testTheStoredBsnHidesTheNumberAndDiffersPerMessage()

	/**
	 * A value sealed with the old vault key still opens after the vault hands out a new key.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md
	 *
	 * @return void
	 */
	public function testAValueSealedWithTheOldKeyOpensAfterARotation(): void {
		$oldKey = random_bytes(32);
		$newKey = random_bytes(32);

		$before = $this->service(logger: $this->createStub(originalClassName: LoggerInterface::class));
		$before->setVaultProvider($this->vault(encryptionKey: $oldKey, decryptionKeys: [$oldKey]));
		$sealedBefore = $before->encrypt(plaintext: '444555666', tenantId: 'tenant-a');

		$after = $this->service(logger: $this->createStub(originalClassName: LoggerInterface::class));
		$after->setVaultProvider($this->vault(encryptionKey: $newKey, decryptionKeys: [$newKey, $oldKey]));
		$sealedAfter = $after->encrypt(plaintext: '444555666', tenantId: 'tenant-a');

		self::assertSame(expected: '444555666', actual: $after->decrypt(ciphertext: $sealedBefore, tenantId: 'tenant-a'));
		self::assertSame(expected: '444555666', actual: $after->decrypt(ciphertext: $sealedAfter, tenantId: 'tenant-a'));

		$withoutOld = $this->service(logger: $this->createStub(originalClassName: LoggerInterface::class));
		$withoutOld->setVaultProvider($this->vault(encryptionKey: $newKey, decryptionKeys: [$newKey]));
		$this->expectException(exception: RuntimeException::class);
		$withoutOld->decrypt(ciphertext: $sealedBefore, tenantId: 'tenant-a');
	}//end testAValueSealedWithTheOldKeyOpensAfterARotation()

	/**
	 * A value that no key opens is logged once as an error and refused.
	 *
	 * @spec openspec/specs/berichtenbox/spec.md
	 *
	 * @return void
	 */
	public function testAValueNoKeyOpensIsLoggedAsAnErrorAndRefused(): void {
		$sealer = $this->service(logger: $this->createStub(originalClassName: LoggerInterface::class));
		$sealed = $sealer->encrypt(plaintext: '777888999', tenantId: 'tenant-a');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('error');
		$reader = $this->service(logger: $logger);

		$this->expectException(exception: RuntimeException::class);
		$reader->decrypt(ciphertext: $sealed, tenantId: 'tenant-b');
	}//end testAValueNoKeyOpensIsLoggedAsAnErrorAndRefused()
}//end class
