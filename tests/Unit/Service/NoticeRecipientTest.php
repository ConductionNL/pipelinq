<?php

/**
 * Unit tests for NoticeRecipient.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\NoticedObject;
use OCA\Pipelinq\Service\NoticeRecipient;
use PHPUnit\Framework\TestCase;

/**
 * A notice recipient is a user together with the object they are told about.
 */
class NoticeRecipientTest extends TestCase {

	/**
	 * The recipient keeps the user id and the very object it was given.
	 *
	 * @return void
	 */
	public function testKeepsTheUserAndTheObject(): void {
		$object = new NoticedObject(objectType: 'lead', objectId: 'l-7');
		$recipient = new NoticeRecipient(userId: 'alice', object: $object);

		$this->assertSame(expected: 'alice', actual: $recipient->userId);
		$this->assertSame(expected: $object, actual: $recipient->object);
		$this->assertSame(expected: 'lead', actual: $recipient->object->objectType);
		$this->assertSame(expected: 'l-7', actual: $recipient->object->objectId);
	}

	/**
	 * A recipient cannot be re-pointed at another user after it was made.
	 *
	 * @return void
	 */
	public function testTheUserCannotBeChanged(): void {
		$recipient = new NoticeRecipient(userId: 'alice', object: new NoticedObject(objectType: 'lead', objectId: 'l-7'));

		$this->expectException(exception: Error::class);
		$recipient->userId = 'bob';
	}
}
