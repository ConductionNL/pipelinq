<?php

/**
 * Pipelinq TicketFirstResponseWork.
 *
 * The deferred first-response write of a new ticket.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use Override;

/**
 * The deferred first-response write of a new ticket.
 *
 * The host class provides a `$registerResolver` property that finds the configured register.
 *
 * @property-read \OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface $registerResolver
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketFirstResponseWork {
	use StampsTicketOnce;

	/**
	 * Write `firstResponseAt` on the answered ticket when it has none.
	 *
	 * At-least-once safe: a ticket that already holds a moment is left alone,
	 * so a repeated or later entry never moves it.
	 *
	 * @param array<string, mixed> $entry The deferred entry (uuid, schema, at).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-first-response/specs/portal-contribution/spec.md#requirement-a-ticket-records-when-the-organisation-first-answered-it
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$uuid     = (string)($entry['uuid'] ?? '');
		$schema   = (string)($entry['schema'] ?? '');
		$at       = (string)($entry['at'] ?? '');
		$register = $this->registerResolver->resolve();
		if ($uuid === '' || $schema === '' || $at === '' || $register === '') {
			return;
		}

		$failure = 'TicketFirstResponseListener: the first answer could not be written on the ticket';
		$this->stampTicket(target: ['uuid' => $uuid, 'register' => $register, 'schema' => $schema, 'failure' => $failure], value: $at);
	}//end runDeferredWork()

	/**
	 * The ticket already has its first answer: the first one stays.
	 *
	 * @param array{current: mixed, value: mixed} $stamp The stored moment and the new one.
	 *
	 * @return bool
	 */
	private function alreadyStamped(array $stamp): bool {
		return is_string($stamp['current']) === true && trim($stamp['current']) !== '';
	}//end alreadyStamped()

	/**
	 * The deferral entry for a created object that answers a ticket, or null.
	 *
	 * @param mixed $entity The created object entity.
	 *
	 * @return array<string, string>|null The entry (handler, uuid, schema, at).
	 */
	private function entryFor(mixed $entity): ?array {
		$reply  = $this->dataOfConfiguredSchema(entity: $entity, schemaKey: 'ticket_schema');
		$parent = ($reply['parentTicket'] ?? null);
		if ($reply === null || is_string($parent) === false || trim($parent) === '' || self::isPortalAnswer(reply: $reply) === false) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid'    => trim($parent),
			'schema'  => (string)$entity->getSchema(),
			'at'      => $this->momentOf(),
		];
	}//end entryFor()

	/**
	 * Whether a reply is staff's answer in the portal: an interaction on the
	 * portal channel that is not the customer's own (inbound) message.
	 *
	 * @param array<string, mixed> $reply The reply's data.
	 *
	 * @return bool
	 */
	private static function isPortalAnswer(array $reply): bool {
		return ($reply['ticketType'] ?? null) === 'interaction'
			&& ($reply['channel'] ?? null) === 'portal'
			&& ($reply['direction'] ?? null) !== 'inbound';
	}//end isPortalAnswer()

	/**
	 * The reply's moment: now, since ObjectCreatedEvent fires right after the
	 * reply's save (the deferred write runs later, so the moment is taken here).
	 *
	 * @return string The moment, ISO 8601.
	 */
	private function momentOf(): string {
		return $this->time->getDateTime()->format(DATE_ATOM);
	}//end momentOf()
}//end trait
