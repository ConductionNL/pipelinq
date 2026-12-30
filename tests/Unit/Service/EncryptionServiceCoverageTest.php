<?php

/**
 * Coverage tests for EncryptionService's vault provider and secret fallbacks.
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A failing vault falls back to derived keys; an empty secret falls back to the instance id.
 */
#[CoversClass(\OCA\Pipelinq\Service\EncryptionService::class)]
class EncryptionServiceCoverageTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over a system config.
	 *
	 * @param array<string, string> $system System values.
	 *
	 * @return EncryptionService
	 */
	private function service(array $system=['secret' => 'top-secret']): EncryptionService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default=''): mixed => ($system[$key] ?? $default)
		);

		return new EncryptionService(config: $config, logger: $this->logger);
	}//end service()

	/**
	 * A vault whose every lookup throws.
	 *
	 * @return object
	 */
	private static function failingVault(): object {
		return new class {
			/**
			 * @param string $tenantId Tenant.
			 *
			 * @return string
			 */
			public function getEncryptionKey(string $tenantId): string {
				throw new RuntimeException('vault down');
			}

			/**
			 * @param string $tenantId Tenant.
			 *
			 * @return array<int, string>
			 */
			public function getDecryptionKeys(string $tenantId): array {
				throw new RuntimeException('vault down');
			}

			/**
			 * @param string $tenantId Tenant.
			 *
			 * @return string
			 */
			public function getHmacKey(string $tenantId): string {
				throw new RuntimeException('vault down');
			}
		};
	}//end failingVault()

	/**
	 * With a failing vault every key falls back to the derived one, so results match a vault-less service.
	 *
	 * @return void
	 */
	public function testAFailingVaultFallsBackToDerivedKeys(): void {
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$plain   = $this->service();
		$vaulted = $this->service();
		$vaulted->setVaultProvider(self::failingVault());

		$cipher = $vaulted->encrypt(plaintext: 'BSN 123456782', tenantId: 't1');
		$this->assertSame('BSN 123456782', $plain->decrypt(ciphertext: $cipher, tenantId: 't1'));
		$this->assertSame('BSN 123456782', $vaulted->decrypt(ciphertext: $cipher, tenantId: 't1'));
		$this->assertSame($plain->hashBsn(plaintext: '123456782', tenantId: 't1'), $vaulted->hashBsn(plaintext: '123456782', tenantId: 't1'));

		$this->assertSame(
			[
				'Berichtenbox vault encryption-key lookup failed; falling back to derived key.',
				'Berichtenbox vault decryption-keys lookup failed; falling back to derived key.',
				'Berichtenbox vault HMAC-key lookup failed; falling back to derived key.',
			],
			$warnings
		);
	}//end testAFailingVaultFallsBackToDerivedKeys()

	/**
	 * Vault decryption keys are tried only when they are a list of full-length keys; a short key is never tried.
	 *
	 * @return void
	 */
	public function testOnlyFullLengthVaultDecryptionKeysAreTried(): void {
		$key    = str_pad('short', 32, "\0");
		$writer = $this->service();
		$writer->setVaultProvider(
			new class ($key) {
				/**
				 * @param string $key The key handed out.
				 */
				public function __construct(private string $key) {
				}

				/**
				 * The encryption key.
				 *
				 * @param string $tenantId The tenant.
				 *
				 * @return string The key.
				 */
				public function getEncryptionKey(string $tenantId): string {
					return $this->key;
				}
			}
		);
		$cipher = $writer->encrypt(plaintext: 'BSN 123456782', tenantId: 't1');

		$vault = new class {
			/**
			 * The keys handed out.
			 *
			 * @var mixed
			 */
			public mixed $keys = [];

			/**
			 * The decryption keys.
			 *
			 * @param string $tenantId The tenant.
			 *
			 * @return mixed The keys.
			 */
			public function getDecryptionKeys(string $tenantId): mixed {
				return $this->keys;
			}
		};
		$reader = $this->service();
		$reader->setVaultProvider($vault);

		$vault->keys = ['too-short', $key];
		$this->assertSame('BSN 123456782', $reader->decrypt(ciphertext: $cipher, tenantId: 't1'));

		// openssl pads a short key with NUL bytes, so trying `short` would decrypt.
		$vault->keys = ['short'];
		$this->expectException(RuntimeException::class);
		$reader->decrypt(ciphertext: $cipher, tenantId: 't1');
	}//end testOnlyFullLengthVaultDecryptionKeysAreTried()

	/**
	 * A vault HMAC key is used as is; an empty one falls back to the derived key.
	 *
	 * @return void
	 */
	public function testTheVaultHmacKeyIsUsedWhenGiven(): void {
		$vault = new class {
			/**
			 * The key handed out.
			 *
			 * @var string
			 */
			public string $key = 'vault-hmac';

			/**
			 * @param string $tenantId Tenant.
			 *
			 * @return string
			 */
			public function getHmacKey(string $tenantId): string {
				return $this->key;
			}
		};
		$service = $this->service();
		$derived = $service->hashBsn(plaintext: '123456782', tenantId: 't1');
		$service->setVaultProvider($vault);

		$this->assertSame(hash_hmac('sha256', '123456782', 'vault-hmac'), $service->hashBsn(plaintext: '123456782', tenantId: 't1'));
		$this->assertTrue($service->bsnEquals(candidate: '123456782', hash: hash_hmac('sha256', '123456782', 'vault-hmac'), tenantId: 't1'));

		$vault->key = '';
		$this->assertSame($derived, $service->hashBsn(plaintext: '123456782', tenantId: 't1'));
	}//end testTheVaultHmacKeyIsUsedWhenGiven()

	/**
	 * Without a system secret the key derives from the instance id: deterministic per install.
	 *
	 * @return void
	 */
	public function testAnEmptySecretDerivesFromTheInstanceId(): void {
		$a = $this->service(system: ['secret' => '', 'instanceid' => 'oc123']);
		$b = $this->service(system: ['instanceid' => 'oc123']);
		$c = $this->service(system: ['instanceid' => 'oc999']);

		$hash = $a->hashBsn(plaintext: '123456782', tenantId: 't1');
		$this->assertSame($hash, $b->hashBsn(plaintext: '123456782', tenantId: 't1'));
		$this->assertNotSame($hash, $c->hashBsn(plaintext: '123456782', tenantId: 't1'));
		$this->assertSame('x', $b->decrypt(ciphertext: $a->encrypt(plaintext: 'x', tenantId: 't1'), tenantId: 't1'));
	}//end testAnEmptySecretDerivesFromTheInstanceId()
}//end class
