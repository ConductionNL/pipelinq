<?php

/**
 * Tests for TicketFirstResponseListener.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use DateTime;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Pipelinq\Listener\DeferredHandlers;
use OCA\Pipelinq\Listener\TicketFirstResponseListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/RecordingDeferralService.php';

/**
 * TicketFirstResponseListener queues the answered ticket once per outbound
 * portal reply and writes `firstResponseAt` only while the ticket has none.
 */
class TicketFirstResponseListenerTest extends TestCase {

	private const TICKET_SCHEMA = 'sch-ticket';

	private RecordingDeferralService $deferral;

	/** @var array<int, array<string, mixed>> */
	private array $saved = [];

	private ?ObjectEntity $stored = null;

	/**
	 * A listener over a recording deferral and an object service that holds one ticket.
	 *
	 * @return TicketFirstResponseListener
	 */
	private function listener(): TicketFirstResponseListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'ticket_schema' => self::TICKET_SCHEMA,
				'register' => 'reg-1',
				default => $default,
			}
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(fn () => $this->stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-02T11:30:00+00:00'));

		$this->deferral = new RecordingDeferralService();

		return new TicketFirstResponseListener(
			$objects,
			$config,
			$this->deferral,
			$time,
			$this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end listener()

	/**
	 * An object entity.
	 *
	 * @param array<string, mixed> $data   The object's data.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $schema = self::TICKET_SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('reply-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * A reply from the organisation in the portal conversation.
	 *
	 * @param array<string, mixed> $over Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function reply(array $over = []): array {
		return array_merge(
			['ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'outbound', 'parentTicket' => 't-1'],
			$over
		);
	}//end reply()

	public function testAnOutboundPortalReplyQueuesItsTicketWithTheReplyMoment(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply())));

		$this->assertSame(
			[['handler' => 'ticket-first-response', 'uuid' => 't-1', 'schema' => self::TICKET_SCHEMA, 'at' => '2026-12-02T11:30:00+00:00']],
			$this->deferral->entries
		);
		$this->assertSame(['ticket-first-response|t-1'], $this->deferral->dedupeKeys);
	}//end testAnOutboundPortalReplyQueuesItsTicketWithTheReplyMoment()

	public function testTheCustomersOwnMessageIsNoAnswer(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['direction' => 'inbound']))));
		$this->assertSame([], $this->deferral->entries);
	}//end testTheCustomersOwnMessageIsNoAnswer()

	public function testOnlyPortalInteractionsWithAParentCount(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['channel' => 'email']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['ticketType' => 'request']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['parentTicket' => '']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(), 'sch-other')));
		$this->assertSame([], $this->deferral->entries);
	}//end testOnlyPortalInteractionsWithAParentCount()

	public function testTheDeferredWorkWritesTheMomentOnATicketWithoutOne(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['title' => 'Login werkt niet', 'status' => 'in_progress']);

		$listener->runDeferredWork(['uuid' => 't-1', 'schema' => self::TICKET_SCHEMA, 'at' => '2026-12-02T11:30:00+00:00']);

		$this->assertCount(1, $this->saved);
		$this->assertSame('2026-12-02T11:30:00+00:00', $this->saved[0]['firstResponseAt']);
		$this->assertSame('Login werkt niet', $this->saved[0]['title']);
	}//end testTheDeferredWorkWritesTheMomentOnATicketWithoutOne()

	public function testALaterReplyNeverMovesTheMoment(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['firstResponseAt' => '2026-12-02T11:30:00+00:00']);

		$listener->runDeferredWork(['uuid' => 't-1', 'schema' => self::TICKET_SCHEMA, 'at' => '2026-12-03T08:00:00+00:00']);

		$this->assertSame([], $this->saved);
	}//end testALaterReplyNeverMovesTheMoment()

	public function testAGoneTicketOrAnIncompleteEntryWritesNothing(): void {
		$listener = $this->listener();
		$listener->runDeferredWork(['uuid' => 't-1', 'schema' => self::TICKET_SCHEMA, 'at' => '2026-12-02T11:30:00+00:00']);
		$listener->runDeferredWork(['uuid' => '', 'schema' => self::TICKET_SCHEMA, 'at' => 'x']);
		$this->assertSame([], $this->saved);
	}//end testAGoneTicketOrAnIncompleteEntryWritesNothing()

	public function testTheDeferralJobKnowsTheHandler(): void {
		$this->assertSame(TicketFirstResponseListener::class, DeferredHandlers::MAP[TicketFirstResponseListener::HANDLER_KEY]);
	}//end testTheDeferralJobKnowsTheHandler()
}//end class
