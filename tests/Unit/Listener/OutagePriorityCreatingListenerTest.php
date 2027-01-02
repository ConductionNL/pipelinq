<?php

/**
 * Unit tests for OutagePriorityCreatingListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Listener\OutagePriorityCreatingListener;
use OCA\Pipelinq\Portal\PortalRequestTypes;
use OCA\Pipelinq\Service\ContractReportPriorityCap;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * An outage reported on the portal is a P1; other types keep their priority.
 */
class OutagePriorityCreatingListenerTest extends TestCase {

	/**
	 * The listener over a configured ticket schema.
	 *
	 * @param string                    $schema The configured ticket schema id.
	 * @param ContractReportPriorityCap $cap    The contract cap, a pass-through mock by default.
	 *
	 * @return OutagePriorityCreatingListener The listener.
	 */
	private function listener(string $schema = '40', ?ContractReportPriorityCap $cap = null): OutagePriorityCreatingListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'ticket_schema' ? $schema : $default
		);

		$cap ??= $this->createMock(ContractReportPriorityCap::class);
		if ($cap instanceof \PHPUnit\Framework\MockObject\MockObject) {
			$cap->method('capped')->willReturnArgument(1);
		}

		return new OutagePriorityCreatingListener($config, $cap);
	}//end listener()

	/**
	 * A creating event for the given schema and ticket data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The ticket data.
	 *
	 * @return ObjectCreatingEvent The event.
	 */
	private function event(string $schema, array $data): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setUuid('ticket-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return new ObjectCreatingEvent($entity);
	}//end event()

	/**
	 * A request of type storing becomes urgent and keeps an earlier hook's change.
	 *
	 * @return void
	 */
	public function testOutageRequestBecomesUrgent(): void {
		$event = $this->event('40', ['ticketType' => 'request', 'requestType' => 'storing', 'title' => 'Down']);
		$event->setModifiedData(['channel' => 'portal']);

		$this->listener()->handle($event);

		$this->assertSame('urgent', $event->getModifiedData()['priority']);
		$this->assertSame('portal', $event->getModifiedData()['channel']);
	}//end testOutageRequestBecomesUrgent()

	/**
	 * Other request types keep the priority they had.
	 *
	 * @return void
	 */
	public function testOtherTypesKeepTheirPriority(): void {
		foreach (['vraag', 'bug', 'aanvraag', ''] as $type) {
			$event = $this->event('40', ['ticketType' => 'request', 'requestType' => $type]);
			$this->listener()->handle($event);
			$this->assertArrayNotHasKey('priority', $event->getModifiedData(), "type '$type' must not change priority");
		}
	}//end testOtherTypesKeepTheirPriority()

	/**
	 * A complaint is never an outage, whatever its request type field says.
	 *
	 * @return void
	 */
	public function testComplaintIsNotAnOutage(): void {
		$event = $this->event('40', ['ticketType' => 'complaint', 'requestType' => 'storing']);
		$this->listener()->handle($event);
		$this->assertArrayNotHasKey('priority', $event->getModifiedData());
	}//end testComplaintIsNotAnOutage()

	/**
	 * Objects of other schemas, or an unconfigured ticket schema, are not touched.
	 *
	 * @return void
	 */
	public function testOtherSchemasAreIgnored(): void {
		$data = ['ticketType' => 'request', 'requestType' => 'storing'];

		$other = $this->event('99', $data);
		$this->listener()->handle($other);
		$this->assertSame([], $other->getModifiedData());

		$unconfigured = $this->event('40', $data);
		$this->listener('')->handle($unconfigured);
		$this->assertSame([], $unconfigured->getModifiedData());
	}//end testOtherSchemasAreIgnored()

	/**
	 * A client cannot raise her own ticket: `priority` is no portal intake field,
	 * and a non-outage request is not given one by the listener.
	 *
	 * @return void
	 */
	public function testAClientCannotRaiseHerOwnPriority(): void {
		$this->assertNotContains(needle: 'priority', haystack: PortalRequestTypes::fields());

		$event = $this->event('40', ['ticketType' => 'request', 'requestType' => 'vraag']);
		$this->listener()->handle($event);
		$this->assertArrayNotHasKey('priority', $event->getModifiedData());
	}//end testAClientCannotRaiseHerOwnPriority()

	/**
	 * The ceiling comes from the ticket's client: the listener asks the cap for that client.
	 *
	 * @return void
	 */
	public function testTheClientsContractCapsTheOutagePriority(): void {
		$cap = $this->createMock(ContractReportPriorityCap::class);
		$cap->expects($this->once())->method('capped')->with('client-7', 'urgent')->willReturn('high');

		$event = $this->event('40', ['ticketType' => 'request', 'requestType' => 'storing', 'client' => 'client-7']);
		$this->listener('40', $cap)->handle($event);

		$this->assertSame('high', $event->getModifiedData()['priority']);
	}//end testTheClientsContractCapsTheOutagePriority()
}//end class
