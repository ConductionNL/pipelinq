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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Override;
use Throwable;

/**
 * The deferred first-response write of a new ticket.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketFirstResponseWork {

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
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($uuid === '' || $schema === '' || $at === '' || $register === '') {
			return;
		}

		try {
			$ticket = $this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema));
			if ($ticket === null) {
				return;
			}

			$data = (array)$ticket->getObject();
			if (is_string($data[self::FIELD] ?? null) === true && trim($data[self::FIELD]) !== '') {
				return;
			}

			$data[self::FIELD] = $at;
			$this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketFirstResponseListener: the first answer could not be written on the ticket',
				['uuid' => $uuid, 'exception' => $e->getMessage()]
			);
		}//end try
	}//end runDeferredWork()

	/**
	 * The deferral entry for a created object that answers a ticket, or null.
	 *
	 * @param mixed $entity The created object entity.
	 *
	 * @return array<string, string>|null The entry (handler, uuid, schema, at).
	 */
	private function entryFor(mixed $entity): ?array {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return null;
		}

		$reply  = (array)$entity->getObject();
		$parent = $reply['parentTicket'] ?? null;
		if (is_string($parent) === false || trim($parent) === '') {
			return null;
		}

		if (($reply['ticketType'] ?? null) !== 'interaction'
			|| ($reply['channel'] ?? null) !== 'portal'
			|| ($reply['direction'] ?? null) === 'inbound'
		) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid'    => trim($parent),
			'schema'  => $ticketSchema,
			'at'      => $this->momentOf(),
		];
	}//end entryFor()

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
