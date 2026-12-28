<?php

/**
 * Pipelinq TicketClientReplyWork.
 *
 * The deferred write of a client's portal reply: hand a ticket that waits on
 * that client back to its handler.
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
 *
 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Override;

/**
 * The queueing rule and the deferred resume of TicketClientReplyListener.
 *
 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
 */
trait TicketClientReplyWork {
	/**
	 * Resume the queued ticket when it still waits on the reply's client. A
	 * failure is logged by the deferral job; the reply itself is already saved.
	 *
	 * @param array<string, mixed> $entry The queued entry (uuid, schema, client).
	 *
	 * @spec openspec/changes/portal-reply-resumes-ticket/specs/portal-contribution/spec.md#requirement-a-clients-portal-reply-hands-a-waiting-ticket-back-to-the-handler
	 *
	 * @return void
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$register = $this->registerResolver->resolve();
		$target   = ['uuid' => (string)($entry['uuid'] ?? ''), 'schema' => (string)($entry['schema'] ?? ''), 'register' => $register];
		if (in_array('', $target, true) === true) {
			return;
		}

		$this->resume(target: $target, client: (string)($entry['client'] ?? ''));
	}//end runDeferredWork()

	/**
	 * Save the ticket as resumed when it waits on this client.
	 *
	 * @param array<string, string> $target The ticket's uuid, schema and register.
	 * @param string                $client The client the reply was filed for.
	 *
	 * @return void
	 */
	private function resume(array $target, string $client): void {
		$ticket = $this->objectService->find(id: $target['uuid'], options: new ObjectFindOptions(register: $target['register'], schema: $target['schema']));
		$data   = (array)($ticket?->getObject() ?? []);
		if (($data['status'] ?? null) !== self::WAITING || $client === '' || ($data['client'] ?? null) !== $client) {
			return;
		}

		$data['status'] = self::RESUMED;
		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']), uuid: $target['uuid'])
		);
	}//end resume()

	/**
	 * The deferral entry for a client's portal reply, or null for anything else.
	 *
	 * @param mixed $entity The created object.
	 *
	 * @return array<string, string>|null
	 */
	private function entryFor(mixed $entity): ?array {
		$schema = $this->ticketSchemaOf(entity: $entity);
		$reply  = (array)$entity->getObject();
		$parent = trim((string)($reply['parentTicket'] ?? ''));
		if ($schema === null || $parent === '' || self::isClientReply(reply: $reply) === false) {
			return null;
		}

		return ['handler' => self::HANDLER_KEY, 'uuid' => $parent, 'schema' => $schema, 'client' => (string)($reply['client'] ?? '')];
	}//end entryFor()

	/**
	 * The configured ticket schema when the object is a ticket, else null.
	 *
	 * @param mixed $entity The created object.
	 *
	 * @return string|null
	 */
	private function ticketSchemaOf(mixed $entity): ?string {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		return $schema;
	}//end ticketSchemaOf()

	/**
	 * Whether the object is the client's own message in the portal conversation.
	 *
	 * @param array<string, mixed> $reply The created object's data.
	 *
	 * @return bool
	 */
	private static function isClientReply(array $reply): bool {
		return ($reply['ticketType'] ?? null) === 'interaction'
			&& ($reply['channel'] ?? null) === 'portal'
			&& ($reply['direction'] ?? null) === 'inbound';
	}//end isClientReply()
}//end trait
