<?php

/**
 * Unit tests for IdentityObjectStore.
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
use OCA\Pipelinq\Repair\IdentityObjectStore;
use OCA\Pipelinq\Repair\IdentityRecord;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * IdentityObjectStore reads a collection, narrows a ticket subtype, survives a failed read, and saves as system.
 */
final class IdentityObjectStoreTest extends TestCase {
	public function testItReadsTheCollectionAsArrays(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['client-s'] = [['id' => 'c1'], ['id' => 'c2']];
		$store = new IdentityObjectStore(logger: $this->createMock(LoggerInterface::class));

		$rows = $store->readAll(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 'client-s'));

		self::assertSame([['id' => 'c1'], ['id' => 'c2']], $rows);
		self::assertSame([['r', 'client-s', []]], $service->reads);
	}//end testItReadsTheCollectionAsArrays()

	public function testATicketSubtypeNarrowsTheRead(): void {
		$service = new FakeIdentityObjectService();
		$store = new IdentityObjectStore(logger: $this->createMock(LoggerInterface::class));

		$store->readAll(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 'ticket'), ticketType: 'contactmoment');

		self::assertSame(['filters' => ['ticketType' => 'contactmoment']], $service->reads[0][2]);
	}//end testATicketSubtypeNarrowsTheRead()

	public function testAFailedReadIsLoggedAndReadsAsNothing(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['client-s'] = 'boom';
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Identity unify: failed to read objects', ['schema' => 'client-s', 'exception' => 'boom']);
		$store = new IdentityObjectStore(logger: $logger);

		self::assertSame([], $store->readAll(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 'client-s')));
	}//end testAFailedReadIsLoggedAndReadsAsNothing()

	public function testItSavesAsTheSystemUserUnderTheUuid(): void {
		$service = new FakeIdentityObjectService();
		$store = new IdentityObjectStore(logger: $this->createMock(LoggerInterface::class));

		$store->save(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 's'), record: new IdentityRecord(object: ['id' => 'o1'], uuid: 'o1'));
		$store->save(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 's'), record: new IdentityRecord(object: ['new' => true]));

		self::assertSame([['r', 's', 'o1', ['id' => 'o1']], ['r', 's', null, ['new' => true]]], $service->saved);
		self::assertSame(2, $service->systemRuns);
	}//end testItSavesAsTheSystemUserUnderTheUuid()

	public function testItSavesAResolvedContactsUidWithoutTheSelfBlock(): void {
		$service = new FakeIdentityObjectService();
		$store = new IdentityObjectStore(logger: $this->createMock(LoggerInterface::class));

		$store->saveContactsUid(
			collection: new IdentityCollection(objectService: $service, register: 'r', schema: 's'),
			object: ['id' => 'o1', 'email' => 'a@example.nl', 'contactsUid' => 'u1', '@self' => ['id' => 'o1']]
		);

		self::assertSame([['r', 's', 'o1', ['id' => 'o1', 'email' => 'a@example.nl', 'contactsUid' => 'u1']]], $service->saved);
	}//end testItSavesAResolvedContactsUidWithoutTheSelfBlock()

	public function testAFailedContactsUidSaveIsLoggedNotThrown(): void {
		$service = new FakeIdentityObjectService();
		$service->failSaves = ['s'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Identity unify: failed to persist contactsUid on object',
			['objectId' => 'o1', 'exceptionClass' => \RuntimeException::class, 'exception' => 'save refused']
		);
		$store = new IdentityObjectStore(logger: $logger);

		$store->saveContactsUid(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 's'), object: ['id' => 'o1', 'contactsUid' => 'u1']);

		self::assertSame([], $service->saved);
	}//end testAFailedContactsUidSaveIsLoggedNotThrown()

	public function testSaveObjectSavesThePayloadUnderTheGivenUuid(): void {
		$service = new FakeIdentityObjectService();
		$store = new IdentityObjectStore(logger: $this->createMock(LoggerInterface::class));

		$store->saveObject(collection: new IdentityCollection(objectService: $service, register: 'r', schema: 's'), object: ['id' => 'u9', 'name' => 'Acme', '@self' => ['x' => 1]]);

		self::assertSame([['r', 's', 'u9', ['id' => 'u9', 'name' => 'Acme']]], $service->saved);
		self::assertSame(1, $service->systemRuns);
	}//end testSaveObjectSavesThePayloadUnderTheGivenUuid()
}//end class
