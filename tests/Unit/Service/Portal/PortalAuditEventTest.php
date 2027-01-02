<?php

/**
 * PortalAuditEvent: the event a portal audit entry is written from.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalAuditEvent;
use PHPUnit\Framework\TestCase;

/**
 * The event keeps what it was given and has no details unless they are passed.
 */
class PortalAuditEventTest extends TestCase {
	/**
	 * An event without details has an empty details list, and the account may be unknown.
	 *
	 * @return void
	 */
	public function testDetailsDefaultToNoneAndTheAccountMayBeUnknown(): void {
		$event = new PortalAuditEvent(accountId: null, tenantId: 'acme', eventType: 'login-failure', outcome: 'denied');

		$this->assertNull(actual: $event->accountId);
		$this->assertSame(expected: 'acme', actual: $event->tenantId);
		$this->assertSame(expected: 'login-failure', actual: $event->eventType);
		$this->assertSame(expected: 'denied', actual: $event->outcome);
		$this->assertSame(expected: [], actual: $event->details);
	}//end testDetailsDefaultToNoneAndTheAccountMayBeUnknown()

	/**
	 * The given account and details are kept exactly.
	 *
	 * @return void
	 */
	public function testTheGivenAccountAndDetailsAreKept(): void {
		$event = new PortalAuditEvent(
			accountId: 'acc-1',
			tenantId: 'acme',
			eventType: 'document-download',
			outcome: 'success',
			details: ['targetObjectId' => 'inv-9']
		);

		$this->assertSame(expected: 'acc-1', actual: $event->accountId);
		$this->assertSame(expected: ['targetObjectId' => 'inv-9'], actual: $event->details);
	}//end testTheGivenAccountAndDetailsAreKept()
}//end class
