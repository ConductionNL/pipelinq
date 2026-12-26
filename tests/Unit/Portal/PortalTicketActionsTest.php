<?php

/**
 * Unit tests for PortalTicketActions.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalTicketActions;
use OCA\Pipelinq\Portal\PortalTicketAnswer;
use OCA\Pipelinq\Portal\PortalTicketApprove;
use OCA\Pipelinq\Portal\PortalTicketReply;
use OCA\Pipelinq\Portal\PortalTicketResolve;
use PHPUnit\Framework\TestCase;

/**
 * The four ticket actions, each once, in manifest order.
 */
class PortalTicketActionsTest extends TestCase {

	/**
	 * The list is reply, resolve, approve, answer.
	 *
	 * @return void
	 */
	public function testTheFourTicketActionsInOrder(): void {
		$this->assertSame(
			[PortalTicketReply::ACTION, PortalTicketResolve::ACTION, PortalTicketApprove::ACTION, PortalTicketAnswer::ACTION],
			PortalTicketActions::all()
		);
		$this->assertSame(
			[PortalTicketReply::ACTION['id'], PortalTicketResolve::ACTION['id'], PortalTicketApprove::ACTION['id'], PortalTicketAnswer::ACTION['id']],
			array_column(PortalTicketActions::all(), 'id')
		);
		$this->assertCount(4, array_unique(array_column(PortalTicketActions::all(), 'id')));
	}//end testTheFourTicketActionsInOrder()
}//end class
