<?php

/**
 * Unit tests for ExportDestinationValidator.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#REQ-BIE-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\ExportDestinationValidator;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * An export destination is refused when incomplete or when it mails an unknown recipient.
 */
class ExportDestinationValidatorTest extends TestCase {
	/**
	 * A validator that knows user `ann` and group `staff`.
	 *
	 * @return ExportDestinationValidator The validator.
	 */
	private function validator(): ExportDestinationValidator {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'ann');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid === 'staff');

		return new ExportDestinationValidator(userManager: $users, groupManager: $groups);
	}//end validator()

	/**
	 * A mail destination with known recipients passes.
	 *
	 * @return void
	 */
	public function testKnownRecipientsPass(): void {
		$recipients = [['type' => 'user', 'id' => 'ann'], ['type' => 'group', 'id' => 'staff']];
		$this->assertNull(actual: $this->validator()->missingRecipient(recipients: $recipients));
		$this->validator()->validate(data: ['name' => 'Weekly', 'type' => 'mail', 'recipients' => $recipients]);
	}//end testKnownRecipientsPass()

	/**
	 * An unknown recipient is named.
	 *
	 * @return void
	 */
	public function testUnknownRecipientIsNamed(): void {
		$missing = $this->validator()->missingRecipient(recipients: [['type' => 'user', 'id' => 'bob']]);
		$this->assertSame(expected: 'user:bob', actual: $missing);
	}//end testUnknownRecipientIsNamed()

	/**
	 * A mail destination without recipients is refused.
	 *
	 * @return void
	 */
	public function testMailWithoutRecipientsIsRefused(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->validator()->validate(data: ['name' => 'Weekly', 'type' => 'mail', 'recipients' => []]);
	}//end testMailWithoutRecipientsIsRefused()

	/**
	 * A destination without a name is refused.
	 *
	 * @return void
	 */
	public function testNamelessDestinationIsRefused(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->validator()->validate(data: ['name' => ' ', 'type' => 'mail']);
	}//end testNamelessDestinationIsRefused()

	/**
	 * An unknown type is refused.
	 *
	 * @return void
	 */
	public function testUnknownTypeIsRefused(): void {
		$this->expectException(exception: OCSBadRequestException::class);
		$this->validator()->validate(data: ['name' => 'Weekly', 'type' => 'fax']);
	}//end testUnknownTypeIsRefused()
}//end class
