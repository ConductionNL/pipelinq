<?php

/**
 * Unit tests for TicketClientReplyListener.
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
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Pipelinq\Listener\DeferredHandlers;
use OCA\Pipelinq\Listener\TicketClientReplyListener;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/RecordingDeferralService.php';

/**
 * A client's portal reply hands a waiting ticket back to the handler.
 */
class TicketClientReplyListenerTest extends TestCase {

	/**
	 * The configured ticket schema.
	 *
	 * @var string
	 */
	private const TICKET_SCHEMA = 'sch-ticket';

	/**
	 * Records what the listener queues.
	 *
	 * @var RecordingDeferralService
	 */
	private RecordingDeferralService $deferral;

	/**
	 * The objects the deferred work saved.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The ticket the object service finds.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $stored = null;

	/**
	 * The listener over recording collaborators.
	 *
	 * @return TicketClientReplyListener
	 */
	private function listener(): TicketClientReplyListener {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'ticket_schema' => self::TICKET_SCHEMA,
				'register' => 'reg-1',
				default => $default,
			}
		);

		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(fn () => $this->stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);

		$this->deferral = new RecordingDeferralService();

		return new TicketClientReplyListener(
			deferral: $this->deferral,
			registerResolver: new RegisterResolverService(appConfig: $config),
			objectService: $objects,
			appConfig: $config,
			logger: $this->createStub(LoggerInterface::class),
		);
	}//end listener()

	/**
	 * An object entity of a schema.
	 *
	 * @param array<string, mixed> $data   The object's data.
	 * @param string               $schema The object's schema.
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
	 * A client's portal reply, with overrides.
	 *
	 * @param array<string, mixed> $over The fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function reply(array $over = []): array {
		return array_merge(
			['ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'inbound', 'parentTicket' => 't-0871', 'client' => 'zuiddrecht'],
			$over
		);
	}//end reply()

	/**
	 * The deferred entry of a reply for Zuiddrecht.
	 *
	 * @param string $client The reply's client.
	 *
	 * @return array<string, string>
	 */
	private static function entry(string $client = 'zuiddrecht'): array {
		return ['uuid' => 't-0871', 'schema' => self::TICKET_SCHEMA, 'client' => $client];
	}//end entry()

	/**
	 * A client's reply queues the ticket it answers, with the reply's client.
	 *
	 * @return void
	 */
	public function testAClientsPortalReplyQueuesItsTicket(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply())));

		$this->assertSame(
			[['handler' => 'ticket-client-reply', 'uuid' => 't-0871', 'schema' => self::TICKET_SCHEMA, 'client' => 'zuiddrecht']],
			$this->deferral->entries
		);
		$this->assertSame(['ticket-client-reply|t-0871'], $this->deferral->dedupeKeys);
	}//end testAClientsPortalReplyQueuesItsTicket()

	/**
	 * The organisation's own answers and other objects are not client replies.
	 *
	 * @return void
	 */
	public function testOnlyTheClientsOwnPortalMessageCounts(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['direction' => 'outbound']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['channel' => 'email']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['ticketType' => 'request']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(['parentTicket' => ' ']))));
		$listener->handle(new ObjectCreatedEvent($this->entity($this->reply(), 'sch-other')));

		$this->assertSame([], $this->deferral->entries);
	}//end testOnlyTheClientsOwnPortalMessageCounts()

	/**
	 * Scenario: a client's portal reply resumes a waiting ticket.
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#scenario-a-clients-portal-reply-resumes-a-waiting-ticket
	 *
	 * @return void
	 */
	public function testAWaitingTicketIsHandedBackToTheHandler(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['title' => 'Export loopt vast', 'status' => 'awaiting_customer', 'client' => 'zuiddrecht']);

		$listener->runDeferredWork(self::entry());

		$this->assertCount(1, $this->saved);
		$this->assertSame('in_progress', $this->saved[0]['status']);
		$this->assertSame('Export loopt vast', $this->saved[0]['title']);
	}//end testAWaitingTicketIsHandedBackToTheHandler()

	/**
	 * Scenario: a reply to a ticket that does not wait leaves it alone.
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#scenario-a-reply-to-a-ticket-that-does-not-wait-leaves-it-alone
	 *
	 * @return void
	 */
	public function testATicketThatDoesNotWaitIsLeftAlone(): void {
		$listener = $this->listener();
		foreach (['in_progress', 'completed', 'new'] as $status) {
			$this->stored = $this->entity(['status' => $status, 'client' => 'zuiddrecht']);
			$listener->runDeferredWork(self::entry());
		}

		$this->assertSame([], $this->saved);
	}//end testATicketThatDoesNotWaitIsLeftAlone()

	/**
	 * Scenario: a reply naming another organisation's ticket changes nothing.
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#scenario-a-reply-naming-another-organisations-ticket-changes-nothing
	 *
	 * @return void
	 */
	public function testAnotherOrganisationsTicketKeepsWaiting(): void {
		$listener     = $this->listener();
		$this->stored = $this->entity(['status' => 'awaiting_customer', 'client' => 'noorderwaard']);

		$listener->runDeferredWork(self::entry());
		$listener->runDeferredWork(self::entry(client: ''));

		$this->assertSame([], $this->saved);
	}//end testAnotherOrganisationsTicketKeepsWaiting()

	/**
	 * A gone ticket or an incomplete entry writes nothing.
	 *
	 * @return void
	 */
	public function testAGoneTicketOrAnIncompleteEntryWritesNothing(): void {
		$listener = $this->listener();
		$listener->runDeferredWork(self::entry());
		$listener->runDeferredWork(['uuid' => '', 'schema' => self::TICKET_SCHEMA, 'client' => 'zuiddrecht']);

		$this->assertSame([], $this->saved);
	}//end testAGoneTicketOrAnIncompleteEntryWritesNothing()

	/**
	 * The deferral job routes this listener's entries back to it.
	 *
	 * @return void
	 */
	public function testTheDeferralJobKnowsTheHandler(): void {
		$this->assertSame(TicketClientReplyListener::class, DeferredHandlers::MAP[TicketClientReplyListener::HANDLER_KEY]);
	}//end testTheDeferralJobKnowsTheHandler()
}//end class
