<?php

/**
 * Unit tests for how ContactVcardService reuses an existing contact when it provisions one.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
 * @spec openspec/specs/unify-client-contact/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ContactObjectReader;
use OCA\Pipelinq\Service\ContactVcardPropertyBuilder;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\ContactVcardWriterService;
use OCP\Contacts\IManager as IContactsManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins that a contact that already matches is reused and no second one is written.
 */
final class ContactVcardReuseTest extends TestCase {
	/**
	 * Build the service around a contacts manager that answers one canned search result.
	 *
	 * @param array<int, mixed>              $hits   What the contacts search returns.
	 * @param ContactVcardWriterService|null $writer The writer to watch, or a fresh mock.
	 *
	 * @return ContactVcardService
	 */
	private function service(array $hits, ContactVcardWriterService $writer): ContactVcardService {
		$contacts = $this->createMock(IContactsManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->method('search')->willReturn($hits);

		return new ContactVcardService(
			$contacts,
			$writer,
			$this->createMock(ContactVcardPropertyBuilder::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ContactObjectReader::class)
		);
	}//end service()

	/**
	 * A form whose email already matches an addressbook contact reuses its uid and writes nothing.
	 *
	 * @return void
	 */
	public function testAMatchingContactIsReusedAndNoDuplicateIsWritten(): void {
		$writer = $this->createMock(ContactVcardWriterService::class);
		$writer->expects($this->never())->method('writeVcard');

		$result = $this->service([['UID' => 'existing-uid']], $writer)->provisionContactFromForm(
			['name' => 'Jan', 'email' => 'jan@acme.nl', 'phone' => '0612345678'],
			'client'
		);

		$this->assertSame(
			['contactsUid' => 'existing-uid', 'name' => 'Jan', 'email' => 'jan@acme.nl', 'phone' => '0612345678'],
			$result
		);
	}//end testAMatchingContactIsReusedAndNoDuplicateIsWritten()

	/**
	 * With no match a new vCard is written once and its uid is the one returned.
	 *
	 * @return void
	 */
	public function testWithoutAMatchOneNewContactIsWritten(): void {
		$writer = $this->createMock(ContactVcardWriterService::class);
		$writer->expects($this->once())->method('writeVcard')->willReturn('new-uid');

		$result = $this->service([], $writer)->provisionContactFromForm(['name' => 'Jan', 'email' => 'jan@acme.nl'], 'client');

		$this->assertSame('new-uid', $result['contactsUid']);
	}//end testWithoutAMatchOneNewContactIsWritten()
}//end class
