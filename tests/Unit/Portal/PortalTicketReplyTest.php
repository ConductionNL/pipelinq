<?php

/**
 * Tests for PortalTicketReply.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalRequestSteps;
use OCA\Pipelinq\Portal\PortalTicketReply;
use PHPUnit\Framework\TestCase;

/**
 * A reply on a ticket takes one file of up to 50 MB; a new request keeps its own limit.
 *
 * @spec openspec/changes/ticket-reply-50mb/specs/portal-contribution/spec.md#requirement-a-ticket-reply-takes-one-file-of-up-to-50-mb
 */
class PortalTicketReplyTest extends TestCase {
	/**
	 * The reply's file field allows a full log file of up to 50 MB, one file at a time.
	 *
	 * @return void
	 */
	public function testAReplyTakesOneFileOfUpToFiftyMegabytes(): void {
		$file = PortalTicketReply::ACTION['fieldConfigs']['attachmentIds'];
		$this->assertSame(expected: 'file', actual: $file['type']);
		$this->assertFalse(condition: $file['multiple']);
		$this->assertSame(expected: 50, actual: $file['maxSizeMb']);
		$this->assertContains(needle: 'attachmentIds', haystack: PortalTicketReply::ACTION['fields']);
		$this->assertNotContains(needle: 'attachmentIds', haystack: PortalTicketReply::ACTION['requiredFields']);
	}//end testAReplyTakesOneFileOfUpToFiftyMegabytes()

	/**
	 * A new request's attachments keep the smaller limit.
	 *
	 * @return void
	 */
	public function testANewRequestKeepsItsOwnLimit(): void {
		$this->assertSame(expected: 20, actual: PortalRequestSteps::attachmentsConfig()['maxSizeMb']);
	}//end testANewRequestKeepsItsOwnLimit()
}//end class
