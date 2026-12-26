<?php

/**
 * Scenario tests for the kassakoppeling audit trail: what a created entry stores and the hash chain.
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
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-001
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\BelastingdienstExportService;
use OCA\Pipelinq\Service\KassakoppelingAuditService;
use OCA\Pipelinq\Service\KassakoppelingSignatureService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the real audit and signature services over an in-memory store.
 */
class KassakoppelingAuditScenarioTest extends TestCase {

	/**
	 * Saved entries: [schema, object].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * The signature service, keyed with a known secret.
	 *
	 * @return KassakoppelingSignatureService
	 */
	private function signature(): KassakoppelingSignatureService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ([
				'register' => 'pipelinq',
				'kassakoppelingAuditLog_schema' => 'kassakoppelingAuditLog',
				'kassakoppeling.secret' => 'scenario-secret',
			][$key] ?? $default)
		);
		return new KassakoppelingSignatureService(appConfig: $appConfig, config: $this->createMock(originalClassName: IConfig::class));
	}//end signature()

	/**
	 * The audit service over the in-memory store.
	 *
	 * @return KassakoppelingAuditService
	 */
	private function audit(): KassakoppelingAuditService {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			fn (array $config = []): array => array_column(
				array_filter($this->saved, static fn (array $save): bool => $save[0] === ($config['filters']['schema'] ?? '')),
				1
			)
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$object['id'] = 'aud-' . (count($this->saved) + 1);
				$this->saved[] = [(string)$options->target->schema, $object];
				$entity = new ObjectEntity();
				$entity->setUuid($object['id']);
				$entity->setObject($object);
				return $entity;
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ([
				'register' => 'pipelinq',
				'kassakoppelingAuditLog_schema' => 'kassakoppelingAuditLog',
			][$key] ?? $default)
		);

		$signature = $this->signature();
		return new KassakoppelingAuditService(
			appConfig: $appConfig,
			signature: $signature,
			exporter: new BelastingdienstExportService(signature: $signature),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end audit()

	/**
	 * A sale entry for REG-001.
	 *
	 * @param string $action    The action.
	 * @param string $timestamp The timestamp.
	 *
	 * @return array<string, mixed>
	 */
	private function sale(string $action = 'sale', string $timestamp = '2026-05-20T08:15:30Z'): array {
		return [
			'operatorId' => 'user_john',
			'registerNumber' => 'REG-001',
			'action' => $action,
			'amount' => 4950,
			'itemCount' => 3,
			'taxAmount' => 870,
			'timestamp' => $timestamp,
			'description' => 'Regular sale',
		];
	}//end sale()

	/**
	 * The first sale on a register is stored in the kassakoppelingAuditLog
	 * schema with previousHash '0', an HMAC-SHA256 signature over the
	 * canonical fields under the secret, and a SHA-256 currentHash over the
	 * fields and previousHash.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-001
	 */
	public function testASaleIsStoredSignedAndChainedFromGenesis(): void {
		$entry = $this->audit()->createEntry(data: $this->sale());

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		[$schema, $stored] = $this->saved[0];
		$this->assertSame(expected: 'kassakoppelingAuditLog', actual: $schema);
		$this->assertSame(expected: '0', actual: $stored['previousHash']);
		$this->assertSame(
			expected: hash_hmac('sha256', 'user_john|REG-001|sale|4950|870|2026-05-20T08:15:30Z|0', 'scenario-secret'),
			actual: $stored['signature']
		);
		$this->assertSame(
			expected: hash('sha256', 'user_john|REG-001|sale|4950|3|870|2026-05-20T08:15:30Z||Regular sale|0'),
			actual: $stored['currentHash']
		);
		$this->assertSame(
			expected: [$stored['signature'], $stored['currentHash'], '0'],
			actual: [$entry['signature'], $entry['currentHash'], $entry['previousHash']]
		);
	}//end testASaleIsStoredSignedAndChainedFromGenesis()

	/**
	 * A void after the sale takes the sale's currentHash as its previousHash
	 * and gets its own signature and a currentHash computed over it, while
	 * the stored sale is left as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-001
	 */
	public function testAVoidIsAppendedToTheChain(): void {
		$service = $this->audit();
		$sale = $service->createEntry(data: $this->sale());
		$void = $service->createEntry(data: $this->sale(action: 'void', timestamp: '2026-05-20T08:18:15Z'));

		$this->assertSame(expected: $sale['currentHash'], actual: $void['previousHash']);
		$this->assertSame(
			expected: $this->signature()->generateHash(entryData: $void, previousHash: $sale['currentHash']),
			actual: $void['currentHash']
		);
		$this->assertNotSame(expected: $sale['signature'], actual: $void['signature']);
		$this->assertSame(expected: $this->signature()->generateSignature(entryData: $void), actual: $void['signature']);

		// Appending wrote one new object; the sale as stored is exactly what was returned at creation.
		$this->assertCount(expectedCount: 2, haystack: $this->saved);
		unset($sale['@self']);
		$this->assertSame(expected: $sale, actual: $this->saved[0][1]);
	}//end testAVoidIsAppendedToTheChain()

	/**
	 * Three chained entries verify as one unbroken chain of three links.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#REQ-AUDIT-002
	 */
	public function testAChainOfThreeIsValidWithThreeUnbrokenLinks(): void {
		$service = $this->audit();
		$service->createEntry(data: $this->sale());
		$service->createEntry(data: $this->sale(action: 'void', timestamp: '2026-05-20T08:18:15Z'));
		$service->createEntry(data: $this->sale(action: 'refund', timestamp: '2026-05-20T08:20:00Z'));

		$result = $this->signature()->verifyHashChain(entries: array_column($this->saved, 1));

		$this->assertSame(expected: ['chainValid' => true, 'brokenAt' => null, 'unbrokenLinks' => 3], actual: $result);
	}//end testAChainOfThreeIsValidWithThreeUnbrokenLinks()
}//end class
