<?php

/**
 * Unit tests for the BerichtenboxReplyLinking trait: a citizen's reply becomes a stored reply with
 * an encrypted BSN, is linked to a new inbound contactmoment, and a failure is recorded on the
 * reply and in the audit log.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support trait of BerichtenboxService, the Berichtenbox specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\BerichtenboxReplyLinking;
use OCA\Pipelinq\Service\TicketService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Host for the trait: every collaborator is a recording fake.
 */
final class BerichtenboxReplyLinkingHost {
	use BerichtenboxReplyLinking {
		newReply as public;
		saveAndLinkReply as public;
	}

	/** @var list<array<string, mixed>> Every payload saveReply() received. */
	public array $saved = [];

	/** @var string|null When set, saveReply() throws this message on its first call. */
	public ?string $failFirstSave = null;

	/**
	 * Build the host.
	 *
	 * @param object $ticketService The ticket service fake.
	 * @param object $container     The container fake.
	 * @param object $auditLogger   The audit logger fake.
	 * @param object $logger        The logger fake.
	 * @param object $encryption    The BSN encryption fake.
	 * @param object $logius        The Logius client fake.
	 */
	public function __construct(
		public object $ticketService,
		public object $container,
		public object $auditLogger,
		public object $logger,
		public object $encryption,
		public object $logius,
	) {
	}

	private function resolveTenantId(): string {
		return 'tenant-1';
	}

	private function decryptBsn(array $row, string $tenantId): string {
		return 'plain:' . $row['bsn'] . '@' . $tenantId;
	}

	private function saveReply(array $payload): array {
		if ($this->failFirstSave !== null) {
			$message = $this->failFirstSave;
			$this->failFirstSave = null;
			throw new RuntimeException($message);
		}

		$this->saved[] = $payload;
		return $payload + ['saved' => true];
	}

	private function toArray(mixed $object): array {
		return (array)$object;
	}
}

/**
 * The reply-linking steps.
 */
class BerichtenboxReplyLinkingTest extends TestCase {

	/**
	 * A ticket service fake that records what it saves.
	 *
	 * @param bool $configured Whether the contactmoment register is configured.
	 *
	 * @return object The fake.
	 */
	private function tickets(bool $configured = true): object {
		return new class ($configured) {
			public array $saves = [];

			public function __construct(private bool $configured) {
			}

			public function isConfigured(): bool {
				return $this->configured;
			}

			public function save(string $ticketType, array $payload, ?string $uuid): array {
				$this->saves[] = ['type' => $ticketType, 'payload' => $payload, 'uuid' => $uuid];
				return ['uuid' => 'cm-1'];
			}
		};
	}

	/**
	 * A container fake that holds a router, or nothing.
	 *
	 * @param object|null $router The router, or null for none.
	 *
	 * @return object The fake.
	 */
	private function container(?object $router): object {
		return new class ($router) {
			public function __construct(private ?object $router) {
			}

			public function has(string $id): bool {
				return $this->router !== null && $id === 'OCA\\Pipelinq\\Service\\QueueRoutingService';
			}

			public function get(string $id): object {
				return $this->router;
			}
		};
	}

	/**
	 * A logger fake recording warnings and processing errors.
	 *
	 * @return object The fake.
	 */
	private function recorder(): object {
		return new class () {
			public array $entries = [];

			public function warning(string $message, array $context = []): void {
				$this->entries[] = ['warning', $message, $context];
			}

			public function logProcessingError(\OCA\Pipelinq\Service\DeliveryAuditEntry $entry, string $reason): void {
				$this->entries[] = ['error', $entry->messageId, $reason, $entry->payloadHash];
			}

			public function hashPayload(string $text): string {
				return 'hash:' . $text;
			}
		};
	}

	/**
	 * A host with the given ticket service and router.
	 *
	 * @param object      $tickets The ticket service fake.
	 * @param object|null $router  The router, or null.
	 *
	 * @return BerichtenboxReplyLinkingHost The host.
	 */
	private function host(object $tickets, ?object $router = null): BerichtenboxReplyLinkingHost {
		$encryption = new class () {
			public function hashBsn(string $bsn, string $tenant): string {
				return 'h(' . $bsn . ')';
			}

			public function encrypt(string $bsn, string $tenant): string {
				return 'e(' . $bsn . ')';
			}
		};
		$logius = new class () {
			public function newUuidV4(): string {
				return 'reply-uuid';
			}
		};

		return new BerichtenboxReplyLinkingHost(
			ticketService: $tickets,
			container: $this->container(router: $router),
			auditLogger: $this->recorder(),
			logger: $this->recorder(),
			encryption: $encryption,
			logius: $logius,
		);
	}

	/**
	 * A new reply carries both ids, a fresh uuid, the time and the parent's BSN re-encrypted and hashed.
	 *
	 * @return void
	 */
	public function testANewReplyCarriesTheParentsBsnEncrypted(): void {
		$reply = $this->host(tickets: $this->tickets())->newReply(
			parent: ['bsn' => 'cipher'],
			parentMessageId: 'msg-1',
			logiusReplyId: 'lg-9'
		);

		$this->assertSame('reply-uuid', $reply['uuid']);
		$this->assertSame('msg-1', $reply['parentMessageId']);
		$this->assertSame('lg-9', $reply['logiusReplyId']);
		$this->assertSame('e(plain:cipher@tenant-1)', $reply['bsn']);
		$this->assertSame('h(plain:cipher@tenant-1)', $reply['bsnHash']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $reply['receivedAt']));
	}

	/**
	 * A saved reply becomes an inbound contactmoment, is routed, and is stored again with its interaction.
	 *
	 * @return void
	 */
	public function testAReplyBecomesAnInboundContactmomentAndIsRouted(): void {
		$tickets = $this->tickets();
		$router  = new class () {
			public array $routed = [];

			public function route(array $ticket): void {
				$this->routed[] = $ticket;
			}
		};
		$host = $this->host(tickets: $tickets, router: $router);

		$reply = $host->saveAndLinkReply(
			parent: ['subject' => 'Your permit', 'caseId' => 'case-3', 'uuid' => 'msg-1'],
			reply: ['uuid' => 'reply-1', 'bodyText' => 'Thanks']
		);

		$this->assertSame(
			[
				'type'    => TicketService::TYPE_CONTACTMOMENT,
				'payload' => [
					'title'               => 'Re: Your permit',
					'description'         => 'Thanks',
					'channel'             => 'berichtenbox',
					'direction'           => 'inbound',
					'outcome'             => 'opvolging-nodig',
					'caseId'              => 'case-3',
					'parentMessageId'     => 'msg-1',
					'berichtenboxReplyId' => 'reply-1',
				],
				'uuid'    => null,
			],
			$tickets->saves[0]
		);
		$this->assertSame([['uuid' => 'cm-1']], $router->routed);
		$this->assertSame('cm-1', $reply['createdInteractionId']);
		$this->assertArrayHasKey('processedAt', $reply);
		$this->assertCount(2, $host->saved, 'saved once, then again with the interaction');
		$this->assertSame('cm-1', $host->saved[1]['createdInteractionId']);
	}

	/**
	 * Without a router, or with one that fails, the contactmoment still links; a failure is a warning.
	 *
	 * @return void
	 */
	public function testRoutingIsBestEffort(): void {
		$reply = $this->host(tickets: $this->tickets())->saveAndLinkReply(parent: [], reply: ['uuid' => 'r', 'bodyText' => '']);
		$this->assertSame('cm-1', $reply['createdInteractionId']);

		$failing = new class () {
			public function route(array $ticket): void {
				throw new RuntimeException('queue down');
			}
		};
		$host  = $this->host(tickets: $this->tickets(), router: $failing);
		$reply = $host->saveAndLinkReply(parent: [], reply: ['uuid' => 'r', 'bodyText' => '']);

		$this->assertSame('cm-1', $reply['createdInteractionId']);
		$this->assertSame(
			[['warning', 'Berichtenbox reply routing failed.', ['exception' => 'queue down']]],
			$host->logger->entries
		);
	}

	/**
	 * An unconfigured contactmoment register stores the error on the reply, audits it and rethrows.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterRecordsTheErrorAndRethrows(): void {
		$host = $this->host(tickets: $this->tickets(configured: false));

		try {
			$host->saveAndLinkReply(parent: [], reply: ['uuid' => 'reply-1', 'bodyText' => 'Hi']);
			$this->fail('expected the link to fail');
		} catch (RuntimeException $e) {
			$this->assertSame('Contactmoment register or schema not configured.', $e->getMessage());
		}

		$this->assertCount(2, $host->saved);
		$this->assertSame('Contactmoment register or schema not configured.', $host->saved[1]['processingError']);
		$this->assertArrayNotHasKey('createdInteractionId', $host->saved[1]);
		$this->assertSame(
			[['error', 'reply-1', 'Contactmoment register or schema not configured.', 'hash:Hi']],
			$host->auditLogger->entries
		);
	}

	/**
	 * A failing first save is audited and rethrown before anything is linked.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsAuditedAndNothingIsLinked(): void {
		$tickets = $this->tickets();
		$host    = $this->host(tickets: $tickets);
		$host->failFirstSave = 'disk full';

		try {
			$host->saveAndLinkReply(parent: [], reply: ['uuid' => 'reply-2', 'bodyText' => 'Body']);
			$this->fail('expected the save to fail');
		} catch (RuntimeException $e) {
			$this->assertSame('disk full', $e->getMessage());
		}

		$this->assertSame([], $tickets->saves);
		$this->assertSame([['error', 'reply-2', 'disk full', 'hash:Body']], $host->auditLogger->entries);
	}
}
