<?php

/**
 * Whether a notice was written by a given user.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\UserNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The author check on a user notice.
 */
#[CoversClass(\OCA\Pipelinq\Service\UserNotice::class)]
class UserNoticeTest extends TestCase {

	/**
	 * A notice is by the user named in its `author` parameter, and by nobody else.
	 *
	 * @return void
	 */
	public function testANoticeIsByItsAuthorOnly(): void {
		$notice = new UserNotice(subject: 'note_added', parameters: ['author' => 'alice']);

		$this->assertTrue(condition: $notice->isBy(userId: 'alice'));
		$this->assertFalse(condition: $notice->isBy(userId: 'bob'));
	}//end testANoticeIsByItsAuthorOnly()

	/**
	 * A notice without an author is by nobody, and an empty user id does not match it.
	 *
	 * @return void
	 */
	public function testANoticeWithoutAnAuthorIsByNobody(): void {
		$notice = new UserNotice(subject: 'note_added', parameters: []);

		$this->assertFalse(condition: $notice->isBy(userId: 'alice'));
		$this->assertFalse(condition: $notice->isBy(userId: ''));
	}//end testANoticeWithoutAnAuthorIsByNobody()
}//end class
