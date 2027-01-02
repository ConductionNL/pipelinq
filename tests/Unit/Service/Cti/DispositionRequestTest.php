<?php

/**
 * Unit tests for DispositionRequest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Service\Cti\DispositionRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A disposition request keeps what the agent submitted, and no chosen queue is empty.
 */
#[CoversClass(DispositionRequest::class)]
final class DispositionRequestTest extends TestCase {
	/**
	 * Every value comes back as given.
	 *
	 * @return void
	 */
	public function testItKeepsWhatTheAgentSubmitted(): void {
		$request = new DispositionRequest(interactionId: 'cm-1', subject: 'Klacht', outcome: 'escalated', notes: 'Bel terug', queue: 'q-2');

		$this->assertSame(
			['cm-1', 'Klacht', 'escalated', 'Bel terug', 'q-2'],
			[$request->interactionId, $request->subject, $request->outcome, $request->notes, $request->queue]
		);
	}//end testItKeepsWhatTheAgentSubmitted()

	/**
	 * Without a chosen queue the queue is empty, which means the first escalation queue.
	 *
	 * @return void
	 */
	public function testNoQueueIsEmpty(): void {
		$this->assertSame('', (new DispositionRequest(interactionId: 'cm-1', subject: 'S', outcome: 'callback', notes: ''))->queue);
	}//end testNoQueueIsEmpty()
}//end class
