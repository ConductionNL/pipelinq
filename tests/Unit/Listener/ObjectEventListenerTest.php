<?php

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\ObjectEventListener;
use OCA\Pipelinq\Service\ObjectEventHandlerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ObjectEventListenerTest extends TestCase {
	public function testHandleSkipsNonObjectEvent(): void {
		$handler = $this->createMock(ObjectEventHandlerService::class);
		$logger = $this->createMock(LoggerInterface::class);
		$handler->expects($this->never())->method('handleCreated');
		$listener = new ObjectEventListener($handler, $logger);
		// Calling handle with a wrong event type should do nothing.
		$event = new class extends \OCP\EventDispatcher\Event {};
		$listener->handle($event);
	}

	/**
	 * A lead a resync re-imports notifies nobody.
	 *
	 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
	 */
	public function testAQuietlyWrittenLeadNotifiesNobody(): void {
		$handler = $this->createMock(ObjectEventHandlerService::class);
		$handler->expects($this->never())->method('handleCreated');
		$handler->expects($this->never())->method('handleUpdated');
		$listener = new ObjectEventListener($handler, $this->createMock(LoggerInterface::class));

		$entity = new ObjectEntity();
		$entity->setObject(['assignee' => 'alice']);
		$listener->handle(new class($entity) extends ObjectCreatedEvent {
			public function isQuiet(): bool {
				return true;
			}
		});
		$listener->handle(new class($entity, $entity) extends ObjectUpdatedEvent {
			public function isQuiet(): bool {
				return true;
			}
		});
	}

	/**
	 * The regular sync still reaches the handler.
	 */
	public function testAnOrdinaryCreateReachesTheHandler(): void {
		$handler = $this->createMock(ObjectEventHandlerService::class);
		$handler->expects($this->once())->method('handleCreated');
		(new ObjectEventListener($handler, $this->createMock(LoggerInterface::class)))->handle(new ObjectCreatedEvent(new ObjectEntity()));
	}
}
