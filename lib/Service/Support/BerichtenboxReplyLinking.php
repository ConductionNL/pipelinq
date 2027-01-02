<?php

/**
 * Pipelinq BerichtenboxReplyLinking.
 *
 * Starts, saves and links an inbound Berichtenbox reply.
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

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\DeliveryAuditEntry;
use RuntimeException;

/**
 * Starts, saves and links an inbound Berichtenbox reply: the reply record with its
 * re-encrypted BSN, the save with its audited failure, and the Contactmoment link.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BerichtenboxReplyLinking {

	/**
	 * Start a BerichtenboxReply for a parent message, re-encrypting the parent's BSN.
	 *
	 * @param array  $parent          The parent BerichtenboxMessage.
	 * @param string $parentMessageId Parent BerichtenboxMessage uuid.
	 * @param string $logiusReplyId   Logius reply id.
	 *
	 * @return array The reply without its body and attachments.
	 */
	private function newReply(array $parent, string $parentMessageId, string $logiusReplyId): array {
		$tenantId = $this->resolveTenantId();
		$bsnPlain = $this->decryptBsn(row: $parent, tenantId: $tenantId);
		$bsnHash = $this->encryption->hashBsn($bsnPlain, $tenantId);
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

		return [
			'uuid' => $this->logius->newUuidV4(),
			'parentMessageId' => $parentMessageId,
			'logiusReplyId' => $logiusReplyId,
			'receivedAt' => $now->format(DATE_ATOM),
			'bsn' => $this->encryption->encrypt($bsnPlain, $tenantId),
			'bsnHash' => $bsnHash,
		];
	}//end newReply()

	/**
	 * Save a new reply and link it to a Contactmoment; a failure in either step is audited and rethrown.
	 *
	 * @param array $parent The parent BerichtenboxMessage.
	 * @param array $reply  The new reply, with its bodyText.
	 *
	 * @return array The saved and linked reply.
	 *
	 * @throws \Throwable When the reply cannot be saved or linked.
	 */
	private function saveAndLinkReply(array $parent, array $reply): array {
		$bodyText = (string)$reply['bodyText'];
		try {
			$reply = $this->saveReply(payload: $reply);
			return $this->linkReplyToContactmoment(parent: $parent, reply: $reply);
		} catch (\Throwable $e) {
			$this->auditLogger->logProcessingError(
				entry: new DeliveryAuditEntry(
					messageId: $reply['uuid'],
					event: 'processing-error',
					payloadHash: $this->auditLogger->hashPayload($bodyText),
					retentionUntil: null,
					actor: 'system'
				),
				reason: $e->getMessage()
			);
			throw $e;
		}
	}//end saveAndLinkReply()

	/**
	 * Create the Contactmoment for a saved reply and record it on the reply.
	 *
	 * @param array $parent The parent BerichtenboxMessage.
	 * @param array $reply  The saved reply.
	 *
	 * @return array The updated reply.
	 *
	 * @throws \Throwable When the Contactmoment cannot be created; the error is saved on the reply, and the caller audits it.
	 */
	private function linkReplyToContactmoment(array $parent, array $reply): array {
		try {
			$interactionId = $this->createContactmomentFromReply(parent: $parent, reply: $reply);
			$reply['createdInteractionId'] = $interactionId;
			$reply['processedAt'] = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
			$this->saveReply(payload: $reply);
		} catch (\Throwable $e) {
			$reply['processingError'] = $e->getMessage();
			$this->saveReply(payload: $reply);
			throw $e;
		}

		return $reply;
	}//end linkReplyToContactmoment()

	/**
	 * Create a Contactmoment row from an inbound reply, routed via
	 * skill-routing.
	 *
	 * The contactmoment is a `ticket` with `ticketType: contactmoment`
	 * (unify-ticket-supertype); the write is delegated to TicketService, which
	 * resolves the unified schema and stamps the discriminator. The legacy
	 * contactmoment fields are written under their ticket names
	 * (subject -> title, summary -> description).
	 *
	 * @param array $parent Parent BerichtenboxMessage.
	 * @param array $reply Reply payload.
	 *
	 * @return string Contactmoment uuid.
	 *
	 * @throws RuntimeException If the ticket register or schema is not configured.
	 */
	private function createContactmomentFromReply(array $parent, array $reply): string {
		if ($this->ticketService->isConfigured() === false) {
			throw new RuntimeException('Contactmoment register or schema not configured.');
		}

		$saved = $this->ticketService->save(
			ticketType: TicketServiceInterface::TYPE_CONTACTMOMENT,
			payload: $this->replyContactmomentPayload(parent: $parent, reply: $reply),
			uuid: null
		);
		$savedArray = $this->toArray(object: $saved);
		$this->routeContactmoment(saved: $savedArray);

		return (string)($savedArray['uuid'] ?? $savedArray['id'] ?? '');
	}//end createContactmomentFromReply()

	/**
	 * The ticket fields of the Contactmoment a reply becomes.
	 *
	 * @param array $parent Parent BerichtenboxMessage.
	 * @param array $reply  Reply payload.
	 *
	 * @return array<string, string> The ticket payload.
	 */
	private function replyContactmomentPayload(array $parent, array $reply): array {
		return [
			'title' => 'Re: ' . ((string)($parent['subject'] ?? '')),
			'description' => (string)($reply['bodyText'] ?? ''),
			'channel' => 'berichtenbox',
			// A Berichtenbox reply is the citizen writing to us, so the
			// direction is fixed rather than passed in: there is no path
			// through this method that records an outbound message.
			'direction' => 'inbound',
			'outcome' => 'opvolging-nodig',
			'caseId' => (string)($parent['caseId'] ?? ''),
			'parentMessageId' => (string)($parent['uuid'] ?? ''),
			'berichtenboxReplyId' => (string)($reply['uuid'] ?? ''),
		];
	}//end replyContactmomentPayload()

	/**
	 * Route the saved Contactmoment through skill-routing when that service exists.
	 *
	 * @param array $saved The saved Contactmoment.
	 *
	 * @return void
	 */
	private function routeContactmoment(array $saved): void {
		// Routing — best-effort; the skill-routing service is optional in dev.
		try {
			if ($this->container->has('OCA\\Pipelinq\\Service\\QueueRoutingService') === true) {
				$router = $this->container->get('OCA\\Pipelinq\\Service\\QueueRoutingService');
				if (method_exists($router, 'route') === true) {
					$router->route($saved);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Berichtenbox reply routing failed.',
				['exception' => $e->getMessage()]
			);
		}
	}//end routeContactmoment()
}//end trait
