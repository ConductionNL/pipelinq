<?php

/**
 * Tests for PortalSubjectLinkListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\PortalSubjectLinkListener;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A contact keeps the portal subject reference of the account portaliq links to it.
 *
 * @spec openspec/changes/contact-keeps-portal-subject/specs/portal-subject/spec.md#requirement-a-contact-linked-to-a-portal-account-keeps-its-portal-subject-reference
 */
class PortalSubjectLinkListenerTest extends TestCase {

	/**
	 * An event standing in for one of portaliq's, with the two getters the listener reads.
	 *
	 * @param string $class      The portaliq event class to impersonate.
	 * @param string $contactId  The contact id.
	 * @param string $subjectRef The subject reference.
	 *
	 * @return Event The event.
	 */
	private function event(string $class, string $contactId, string $subjectRef): Event {
		if (class_exists($class) === false) {
			$short = substr($class, (int) strrpos($class, '\\') + 1);
			$ns    = substr($class, 0, (int) strrpos($class, '\\'));
			eval('namespace '.$ns.'; class '.$short.' extends \OCP\EventDispatcher\Event { public function __construct(private string $c = "", private string $s = "") { parent::__construct(); } public function getContactId(): string { return $this->c; } public function getSubjectRef(): string { return $this->s; } }');
		}

		return new $class($contactId, $subjectRef);
	}//end event()

	/**
	 * Linking stores the subject on a contact nobody else holds it on.
	 *
	 * @return void
	 */
	public function testLinkWritesTheSubjectOnTheContact(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('findAll')->willReturn([]);
		$register->method('find')->willReturn(['name' => 'Fatima', 'email' => 'f@example.nl']);
		$register->expects($this->once())->method('save')
			->with('contact', ['name' => 'Fatima', 'email' => 'f@example.nl', 'portalSubject' => 'sub-1'], 'c-1');

		(new PortalSubjectLinkListener($register, $this->createMock(LoggerInterface::class)))
			->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, 'c-1', 'sub-1'));
	}//end testLinkWritesTheSubjectOnTheContact()

	/**
	 * Linking again to the contact that already holds the subject writes it, without a warning.
	 *
	 * @return void
	 */
	public function testLinkToTheHoldingContactStillWrites(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('findAll')->willReturn([['id' => 'c-1']]);
		$register->method('find')->willReturn(['name' => 'Fatima', 'portalSubject' => 'sub-1']);
		$register->expects($this->once())->method('save');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new PortalSubjectLinkListener($register, $logger))
			->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, 'c-1', 'sub-1'));
	}//end testLinkToTheHoldingContactStillWrites()

	/**
	 * A subject another contact holds is not written to a second contact.
	 *
	 * @return void
	 */
	public function testLinkRefusesASubjectAnotherContactHolds(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('findAll')->willReturn([['id' => 'c-9']]);
		$register->expects($this->never())->method('save');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new PortalSubjectLinkListener($register, $logger))
			->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, 'c-1', 'sub-1'));
	}//end testLinkRefusesASubjectAnotherContactHolds()

	/**
	 * Unlinking clears the subject while the contact still holds it.
	 *
	 * @return void
	 */
	public function testUnlinkClearsTheSubject(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('find')->willReturn(['name' => 'Fatima', 'portalSubject' => 'sub-1']);
		$register->expects($this->once())->method('save')
			->with('contact', ['name' => 'Fatima', 'portalSubject' => ''], 'c-1');

		(new PortalSubjectLinkListener($register, $this->createMock(LoggerInterface::class)))
			->handle($this->event(PortalSubjectLinkListener::UNLINKED_EVENT, 'c-1', 'sub-1'));
	}//end testUnlinkClearsTheSubject()

	/**
	 * An unlink for a subject the contact no longer holds changes nothing.
	 *
	 * @return void
	 */
	public function testStaleUnlinkChangesNothing(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('find')->willReturn(['portalSubject' => 'sub-2']);
		$register->expects($this->never())->method('save');

		(new PortalSubjectLinkListener($register, $this->createMock(LoggerInterface::class)))
			->handle($this->event(PortalSubjectLinkListener::UNLINKED_EVENT, 'c-1', 'sub-1'));
	}//end testStaleUnlinkChangesNothing()

	/**
	 * Another event, an empty id or a failing write is ignored, and a failure is logged.
	 *
	 * @return void
	 */
	public function testOtherEventsEmptyIdsAndFailuresAreHarmless(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('findAll')->willReturn([]);
		$register->method('find')->willReturn(['name' => 'Fatima']);
		$register->method('save')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$listener = new PortalSubjectLinkListener($register, $logger);

		$listener->handle(new Event());
		$listener->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, '', 'sub-1'));
		$listener->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, 'c-1', 'sub-1'));
	}//end testOtherEventsEmptyIdsAndFailuresAreHarmless()

	/**
	 * A link to a contact that no longer exists writes nothing.
	 *
	 * @return void
	 */
	public function testLinkToAMissingContactWritesNothing(): void {
		$register = $this->createMock(MainRegisterReader::class);
		$register->method('findAll')->willReturn([]);
		$register->method('find')->willReturn(null);
		$register->expects($this->never())->method('save');

		(new PortalSubjectLinkListener($register, $this->createMock(LoggerInterface::class)))
			->handle($this->event(PortalSubjectLinkListener::LINKED_EVENT, 'c-1', 'sub-1'));
	}//end testLinkToAMissingContactWritesNothing()
}//end class
