<?php

/**
 * Whether a record's owner is one of the contacts or clients a portal user may see.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\ScopedOwner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scope check on a record owner.
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\ScopedOwner::class)]
class ScopedOwnerTest extends TestCase {

	/**
	 * An owner is in scope through its contact or through its client.
	 *
	 * @return void
	 */
	public function testAnOwnerIsInScopeThroughItsContactOrItsClient(): void {
		$byContact = new ScopedOwner(contactId: 'c-1', clientId: null);
		$byClient  = new ScopedOwner(contactId: null, clientId: 'k-1');

		$this->assertTrue(condition: $byContact->isIn(contactIds: ['c-1', 'c-2'], clientIds: []));
		$this->assertTrue(condition: $byClient->isIn(contactIds: [], clientIds: ['k-1']));
	}//end testAnOwnerIsInScopeThroughItsContactOrItsClient()

	/**
	 * An owner whose ids are not in the lists, or that has no ids, is out of scope.
	 *
	 * @return void
	 */
	public function testAnOwnerOutsideTheListsIsOutOfScope(): void {
		$this->assertFalse(condition: (new ScopedOwner(contactId: 'c-9', clientId: 'k-9'))->isIn(contactIds: ['c-1'], clientIds: ['k-1']));
		$this->assertFalse(condition: (new ScopedOwner(contactId: null, clientId: null))->isIn(contactIds: ['c-1'], clientIds: ['k-1']));
	}//end testAnOwnerOutsideTheListsIsOutOfScope()

	/**
	 * Ids compare by type as well as value, so a numeric look-alike does not match.
	 *
	 * @return void
	 */
	public function testIdsCompareStrictly(): void {
		$owner = new ScopedOwner(contactId: '1', clientId: null);

		$this->assertFalse(condition: $owner->isIn(contactIds: [1], clientIds: []));
	}//end testIdsCompareStrictly()
}//end class
