<?php

/**
 * Behavioural tests for the EnsureSystemAccountAddressBook repair step.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The repair step that creates the system account's address book.
 */
#[CoversClass(\OCA\Pipelinq\Repair\EnsureSystemAccountAddressBook::class)]
class EnsureSystemAccountAddressBookTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testItHasAName(): void {
		$step = new EnsureSystemAccountAddressBook($this->createMock(SystemAccountAddressBook::class));

		$this->assertSame('Give the Pipelinq system account an address book for the contacts of website forms', $step->getName());
	}//end testItHasAName()

	/**
	 * Running the step ensures the address book once and reports its result.
	 *
	 * @return void
	 */
	public function testRunReportsTheResult(): void {
		$book = $this->createMock(SystemAccountAddressBook::class);
		$book->expects($this->once())->method('ensure')->willReturn('created');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('EnsureSystemAccountAddressBook: created.');

		(new EnsureSystemAccountAddressBook($book))->run($output);
	}//end testRunReportsTheResult()
}//end class
