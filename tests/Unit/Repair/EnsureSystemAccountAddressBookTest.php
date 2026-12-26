<?php

/**
 * Tests for the EnsureSystemAccountAddressBook repair step.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\EnsureSystemAccountAddressBook;
use OCA\Pipelinq\Service\SystemAccountAddressBook;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The step ensures the system account's address book once and reports what happened.
 *
 * @covers \OCA\Pipelinq\Repair\EnsureSystemAccountAddressBook
 */
class EnsureSystemAccountAddressBookTest extends TestCase {

	/**
	 * The name says what the step does.
	 *
	 * @return void
	 */
	public function testTheNameSaysWhatTheStepDoes(): void {
		$step = new EnsureSystemAccountAddressBook(book: $this->createMock(SystemAccountAddressBook::class));

		$this->assertSame('Give the Pipelinq system account an address book for the contacts of website forms', $step->getName());
	}//end testTheNameSaysWhatTheStepDoes()

	/**
	 * Run reports the result of ensure as one sentence.
	 *
	 * @return void
	 */
	public function testRunReportsTheResultOfEnsure(): void {
		$book = $this->createMock(SystemAccountAddressBook::class);
		$book->expects($this->once())->method('ensure')->willReturn('created the address book');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('EnsureSystemAccountAddressBook: created the address book.');

		(new EnsureSystemAccountAddressBook(book: $book))->run($output);
	}//end testRunReportsTheResultOfEnsure()
}//end class
