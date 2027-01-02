<?php

/**
 * Unit tests for IdentitySourceRecordWriter.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\IdentityCollection;
use OCA\Pipelinq\Repair\IdentityKind;
use OCA\Pipelinq\Repair\IdentityLink;
use OCA\Pipelinq\Repair\IdentityObjectStore;
use OCA\Pipelinq\Repair\IdentityPass;
use OCA\Pipelinq\Repair\IdentitySourceRecordWriter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * IdentitySourceRecordWriter writes one provenance record into the sourceRecord schema, or none.
 */
final class IdentitySourceRecordWriterTest extends TestCase {
	public function testItWritesTheRecordIntoTheSourceRecordSchema(): void {
		$service = new FakeIdentityObjectService();
		$writer = $this->writer(schema: 'source-s', logger: $this->createMock(LoggerInterface::class));

		$writer->write(pass: $this->pass(service: $service), link: new IdentityLink(object: ['id' => 'c1', 'name' => 'Acme', '@self' => ['id' => 'c1']], contactsUid: 'u-1'));

		self::assertCount(1, $service->saved);
		[$register, $schema, $uuid, $record] = $service->saved[0];
		self::assertSame(['r', 'source-s', null], [$register, $schema, $uuid]);
		self::assertSame('pipelinq-identity-unify:c1', $record['sourceRecordId']);
		self::assertSame('account', $record['entityType']);
		self::assertSame('u-1', $record['currentMasterEntity']);
		self::assertSame(['id' => 'c1', 'name' => 'Acme'], $record['rawAttributes']);
		self::assertSame(['contactsUid' => 'u-1'], $record['mappedAttributes']);
		self::assertSame($record['firstSeen'], $record['lastSeen']);
	}//end testItWritesTheRecordIntoTheSourceRecordSchema()

	public function testWithoutASourceRecordSchemaNothingIsWritten(): void {
		$service = new FakeIdentityObjectService();
		$writer = $this->writer(schema: '', logger: $this->createMock(LoggerInterface::class));

		$writer->write(pass: $this->pass(service: $service), link: new IdentityLink(object: ['id' => 'c1'], contactsUid: 'u-1'));

		self::assertSame([], $service->saved);
	}//end testWithoutASourceRecordSchemaNothingIsWritten()

	public function testAFailedWriteIsLoggedNotThrown(): void {
		$service = new FakeIdentityObjectService();
		$service->failSaves = ['source-s'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Identity unify: sourceRecord provenance write failed');

		$this->writer(schema: 'source-s', logger: $logger)
			->write(pass: $this->pass(service: $service), link: new IdentityLink(object: ['uuid' => 'c9'], contactsUid: 'u-9'));

		self::assertSame([], $service->saved);
	}//end testAFailedWriteIsLoggedNotThrown()

	/**
	 * A writer whose sourceRecord schema is the one given.
	 *
	 * @param string          $schema The sourceRecord schema, or '' for none.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return IdentitySourceRecordWriter
	 */
	private function writer(string $schema, LoggerInterface $logger): IdentitySourceRecordWriter {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default='') => ($key === 'sourceRecord_schema') ? $schema : $default
		);

		return new IdentitySourceRecordWriter(appConfig: $appConfig, store: new IdentityObjectStore(logger: $logger), logger: $logger);
	}//end writer()

	/**
	 * A client pass over the fake service.
	 *
	 * @param FakeIdentityObjectService $service The fake service.
	 *
	 * @return IdentityPass
	 */
	private function pass(FakeIdentityObjectService $service): IdentityPass {
		return new IdentityPass(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 'client-s'), kind: IdentityKind::client());
	}//end pass()
}//end class
