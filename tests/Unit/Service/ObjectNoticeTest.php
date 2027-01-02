<?php

/**
 * Pipelinq ObjectNoticeTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ObjectNotice;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the change notice value object.
 */
class ObjectNoticeTest extends TestCase {
	/**
	 * The notice carries the title, recipient, object and author it was built with.
	 *
	 * @return void
	 */
	public function testANoticeKeepsWhatItWasBuiltWith(): void {
		$notice = new ObjectNotice(title: 'Acme renewal', recipientId: 'user2', objectId: '42', author: 'admin');

		$this->assertSame(expected: 'Acme renewal', actual: $notice->title);
		$this->assertSame(expected: 'user2', actual: $notice->recipientId);
		$this->assertSame(expected: '42', actual: $notice->objectId);
		$this->assertSame(expected: 'admin', actual: $notice->author);
	}//end testANoticeKeepsWhatItWasBuiltWith()

	/**
	 * Two notices with the same values are equal, so mocks can match on them.
	 *
	 * @return void
	 */
	public function testNoticesWithTheSameValuesAreEqual(): void {
		$first = new ObjectNotice(title: 'T', recipientId: 'a', objectId: '1', author: 'b');
		$second = new ObjectNotice(title: 'T', recipientId: 'a', objectId: '1', author: 'b');

		$this->assertEquals(expected: $first, actual: $second);
	}//end testNoticesWithTheSameValuesAreEqual()
}//end class
