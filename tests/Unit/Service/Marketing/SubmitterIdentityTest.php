<?php

/**
 * Tests for SubmitterIdentity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\Marketing\SubmitterIdentity;
use OCA\Pipelinq\Service\ServiceAccountUnavailableException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A form-made contact or client is saved with its Nextcloud contact.
 */
class SubmitterIdentityTest extends TestCase {

	/** @var ContactVcardService&MockObject */
	private ContactVcardService $vcards;

	/** @var BackgroundServiceAccount&MockObject */
	private BackgroundServiceAccount $account;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/**
	 * The collaborators, mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->vcards = $this->createMock(originalClassName: ContactVcardService::class);
		$this->account = $this->createMock(originalClassName: BackgroundServiceAccount::class);
		$this->session = $this->createMock(originalClassName: IUserSession::class);
	}//end setUp()

	/**
	 * The class under test.
	 *
	 * @return SubmitterIdentity
	 */
	private function identity(): SubmitterIdentity {
		return new SubmitterIdentity(vcards: $this->vcards, account: $this->account, userSession: $this->session);
	}//end identity()

	/**
	 * An anonymous submit resolves the contact and saves as the background service account.
	 *
	 * @return void
	 */
	public function testAnAnonymousSubmitWritesTheIdentityAsTheServiceAccount(): void {
		$this->session->method('getUser')->willReturn(null);
		$asAccount = false;
		$this->account->expects($this->once())->method('runAs')->willReturnCallback(
			static function (callable $operation) use (&$asAccount): mixed {
				$asAccount = true;
				$result = $operation();
				$asAccount = false;
				return $result;
			}
		);
		$this->vcards->expects($this->once())->method('provisionContactFromForm')
			->with(['name' => 'Anna', 'email' => 'a@x.nl'], 'contact')
			->willReturnCallback(
				static function () use (&$asAccount): array {
					self::assertTrue(condition: $asAccount, message: 'the vCard is written as the service account');
					return ['contactsUid' => 'uid-1', 'name' => 'Anna', 'email' => 'a@x.nl', 'phone' => ''];
				}
			);

		$saved = $this->identity()->save(
			objectType: 'contact',
			payload: ['name' => 'Anna', 'email' => 'a@x.nl'],
			save: static function (array $record) use (&$asAccount): array {
				self::assertTrue(condition: $asAccount, message: 'the record is saved as the service account');
				return ['id' => 'c-1'] + $record;
			}
		);

		$this->assertSame(expected: ['id' => 'c-1', 'name' => 'Anna', 'email' => 'a@x.nl', 'contactsUid' => 'uid-1'], actual: $saved);
	}//end testAnAnonymousSubmitWritesTheIdentityAsTheServiceAccount()

	/**
	 * A signed-in submitter keeps their own addressbook.
	 *
	 * @return void
	 */
	public function testASignedInSubmitterWritesAsThemselves(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->account->expects($this->never())->method('runAs');
		$this->vcards->method('provisionContactFromForm')->willReturn(['contactsUid' => 'uid-2', 'name' => 'Acme', 'email' => '', 'phone' => '']);

		$saved = $this->identity()->save(
			objectType: 'client',
			payload: ['name' => 'Acme'],
			save: static fn (array $record): array => $record
		);

		$this->assertSame(expected: ['name' => 'Acme', 'contactsUid' => 'uid-2'], actual: $saved);
	}//end testASignedInSubmitterWritesAsThemselves()

	/**
	 * No contact resolved: nothing is saved.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWithoutAContact(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->vcards->method('provisionContactFromForm')->willReturn(null);

		$saved = $this->identity()->save(
			objectType: 'contact',
			payload: ['name' => 'Anna'],
			save: static function (): array {
				self::fail(message: 'nothing may be saved without a contactsUid');
			}
		);

		$this->assertNull(actual: $saved);
	}//end testNothingIsSavedWithoutAContact()

	/**
	 * No usable service account: nothing is written at all.
	 *
	 * @return void
	 */
	public function testNoUsableServiceAccountSavesNothing(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->account->method('runAs')->willThrowException(new ServiceAccountUnavailableException(message: 'No usable background service account.'));
		$this->vcards->expects($this->never())->method('provisionContactFromForm');

		$saved = $this->identity()->save(
			objectType: 'contact',
			payload: ['name' => 'Anna'],
			save: static function (): array {
				self::fail(message: 'nothing may be saved without the service account');
			}
		);

		$this->assertNull(actual: $saved);
	}//end testNoUsableServiceAccountSavesNothing()
}//end class
