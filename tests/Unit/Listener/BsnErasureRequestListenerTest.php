<?php

/**
 * BsnErasureRequestListener unit tests (REQ-BSN-008-02).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\DataSubjectErasedEvent;
use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\Pipelinq\Listener\BsnErasureRequestListener;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\DataDeletionService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A carried-out erasure of a BSN reaches the BSN erasure steps.
 */
#[CoversClass(\OCA\Pipelinq\Listener\BsnErasureRequestListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnValidationService::class)]
class BsnErasureRequestListenerTest extends TestCase {

	/**
	 * The BSN erasure.
	 *
	 * @var DataDeletionService&MockObject
	 */
	private DataDeletionService&MockObject $deletion;

	/**
	 * The listener under test.
	 *
	 * @var BsnErasureRequestListener
	 */
	private BsnErasureRequestListener $listener;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->deletion = $this->createMock(DataDeletionService::class);
		$this->listener = new BsnErasureRequestListener($this->deletion, new BsnValidationService());
	}//end setUp()

	/**
	 * A valid BSN as the erased subject runs the BSN erasure for that BSN.
	 *
	 * @return void
	 */
	public function testAnErasedBsnRunsTheBsnErasure(): void {
		$this->deletion->expects($this->once())->method('eraseBsnDataUnlessKeptBack')->with(rawBsn: '111222333', summary: ['held' => ['a']]);

		$this->listener->handle(new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: '111222333'), summary: ['held' => ['a']]));
	}//end testAnErasedBsnRunsTheBsnErasure()

	/**
	 * A subject that is not a valid BSN, or another event, runs nothing.
	 *
	 * @return void
	 */
	public function testAnotherSubjectOrEventRunsNothing(): void {
		$this->deletion->expects($this->never())->method('eraseBsnDataUnlessKeptBack');

		$this->listener->handle(new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: 'jan@example.com')));
		$this->listener->handle(new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: '111222334')));
		$this->listener->handle(new Event());
	}//end testAnotherSubjectOrEventRunsNothing()

	/**
	 * A failed delete is not swallowed: the failure reaches the dispatcher.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsNotSwallowed(): void {
		$this->deletion->method('eraseBsnDataUnlessKeptBack')->willThrowException(new RuntimeException('delete failed'));

		$this->expectException(RuntimeException::class);
		$this->listener->handle(new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: '111222333')));
	}//end testAFailedDeleteIsNotSwallowed()
}//end class
