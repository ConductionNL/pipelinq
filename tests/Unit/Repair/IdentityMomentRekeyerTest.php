<?php

/**
 * Unit tests for IdentityMomentRekeyer.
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

use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Repair\IdentityCollection;
use OCA\Pipelinq\Repair\IdentityMomentRekeyer;
use OCA\Pipelinq\Repair\IdentityObjectStore;
use OCA\Pipelinq\Repair\IdentityTally;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * IdentityMomentRekeyer sets contactsUid on the moments of linked clients only.
 */
final class IdentityMomentRekeyerTest extends TestCase {
	public function testOnlyMomentsOfLinkedClientsWithoutAUidAreRekeyed(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['ticket'] = [
			['id' => 'm1', 'client' => 'c1', 'ticketType' => 'contactmoment', '@self' => ['id' => 'm1']],
			['id' => 'm2', 'client' => 'c1', 'contactsUid' => 'u-old'],
			['id' => 'm3', 'client' => 'other'],
			['id' => 'm4'],
		];
		$tally = new IdentityTally();
		$tally->mapClientRefs(refs: ['c1'], contactsUid: 'u-1');

		$count = $this->rekeyer()->rekey(moments: new IdentityCollection(objectService: $service, register: 'r', schema: 'ticket'), tally: $tally);

		self::assertSame(1, $count);
		self::assertSame([['r', 'ticket', 'm1', ['id' => 'm1', 'client' => 'c1', 'ticketType' => 'contactmoment', 'contactsUid' => 'u-1']]], $service->saved);
		self::assertSame(['filters' => ['ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT]], $service->reads[0][2]);
	}//end testOnlyMomentsOfLinkedClientsWithoutAUidAreRekeyed()

	public function testNoLinkedClientOrNoSchemaReadsNothing(): void {
		$service = new FakeIdentityObjectService();
		$linked = new IdentityTally();
		$linked->mapClientRefs(refs: ['c1'], contactsUid: 'u-1');

		self::assertSame(0, $this->rekeyer()->rekey(moments: new IdentityCollection(objectService: $service, register: 'r', schema: 'ticket'), tally: new IdentityTally()));
		self::assertSame(0, $this->rekeyer()->rekey(moments: new IdentityCollection(objectService: $service, register: 'r', schema: ''), tally: $linked));
		self::assertSame([], $service->reads);
	}//end testNoLinkedClientOrNoSchemaReadsNothing()

	public function testAFailedSaveCountsAsNotRekeyed(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['ticket'] = [['id' => 'm1', 'client' => 'c1']];
		$service->failSaves = ['ticket'];
		$tally = new IdentityTally();
		$tally->mapClientRefs(refs: ['c1'], contactsUid: 'u-1');

		self::assertSame(0, $this->rekeyer()->rekey(moments: new IdentityCollection(objectService: $service, register: 'r', schema: 'ticket'), tally: $tally));
	}//end testAFailedSaveCountsAsNotRekeyed()

	/**
	 * A rekeyer with a silent logger.
	 *
	 * @return IdentityMomentRekeyer
	 */
	private function rekeyer(): IdentityMomentRekeyer {
		$logger = $this->createMock(LoggerInterface::class);
		return new IdentityMomentRekeyer(store: new IdentityObjectStore(logger: $logger), logger: $logger);
	}//end rekeyer()
}//end class
