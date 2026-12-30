<?php

/**
 * What the admin settings show about the background service account, with its addressbook.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AccountAddressBook;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Service\BackgroundServiceAccountStatus;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The status over a given account and addressbook.
 */
#[CoversClass(\OCA\Pipelinq\Service\BackgroundServiceAccountStatus::class)]
class BackgroundServiceAccountStatusTest extends TestCase {
	/**
	 * Build the status over an account status and an addressbook answer.
	 *
	 * @param array{userId: string, usable: bool, reason: string|null} $status      The account status.
	 * @param bool|null                                                $addressBook What the addressbook read answers.
	 * @param int                                                      $reads       How often the read must run.
	 *
	 * @return BackgroundServiceAccountStatus The status.
	 */
	private function described(array $status, ?bool $addressBook, int $reads): BackgroundServiceAccountStatus {
		$account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$account->method('status')->willReturn($status);
		$account->method('assign')->willReturn($status);
		$addressBooks = $this->createMock(originalClassName: AccountAddressBook::class);
		$addressBooks->expects($this->exactly(count: $reads))->method('owns')->with($status['userId'])->willReturn($addressBook);

		return new BackgroundServiceAccountStatus(account: $account, addressBooks: $addressBooks);
	}//end described()

	/**
	 * A usable account that never signed in: addressBook false, with the group.
	 *
	 * @return void
	 */
	public function testAUsableAccountWithoutAnAddressbookSaysSo(): void {
		$usable = ['userId' => 'form-bot', 'usable' => true, 'reason' => null];

		$this->assertSame(
			expected: ['userId' => 'form-bot', 'usable' => true, 'reason' => null, 'group' => 'pipelinq-background-service', 'addressBook' => false],
			actual: $this->described(status: $usable, addressBook: false, reads: 1)->show()
		);
		$this->assertTrue(condition: $this->described(status: $usable, addressBook: true, reads: 1)->assign(userId: 'form-bot')['addressBook']);
	}//end testAUsableAccountWithoutAnAddressbookSaysSo()

	/**
	 * An account that cannot be used is not looked up: addressBook null.
	 *
	 * @return void
	 */
	public function testAnUnusableAccountIsNotLookedUp(): void {
		$unset = ['userId' => '', 'usable' => false, 'reason' => 'unset'];

		$this->assertNull(actual: $this->described(status: $unset, addressBook: false, reads: 0)->show()['addressBook']);
	}//end testAnUnusableAccountIsNotLookedUp()
}//end class
