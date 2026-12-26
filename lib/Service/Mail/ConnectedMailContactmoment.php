<?php

/**
 * A mail connected to a ticket is that ticket's contactmoment.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Mail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Mail;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Records one inbound e-mail contactmoment per mail connected to a request or
 * complaint: a `ticket` of type `interaction` whose `parentTicket` is the
 * ticket, so the ticket's Contact moments list shows the mail. The mail link
 * is the contactmoment's external key, so connecting the same mail twice
 * records it once.
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
 */
class ConnectedMailContactmoment {

	/**
	 * The external system a mail contactmoment names.
	 *
	 * @var string
	 */
	public const EXTERNAL_SYSTEM = 'mail';

	/**
	 * The longest title a contactmoment takes.
	 *
	 * @var int
	 */
	private const MAX_TITLE = 255;

	/**
	 * The ticket fields a contactmoment carries over from its ticket.
	 *
	 * @var array<int, string>
	 */
	private const CARRIED = ['client', 'contact'];

	/**
	 * @param MainRegisterReader $store Reads and writes pipelinq's tickets.
	 * @param ITimeFactory       $time  The clock, for a mail without a date.
	 */
	public function __construct(
		private readonly MainRegisterReader $store,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Record the mail as a contactmoment on the ticket, once.
	 *
	 * @param array{id: string, data: array<string, mixed>}  $ticket The ticket's id and data.
	 * @param string                                         $link   The mail link, `<accountId>/<messageId>`.
	 * @param array{subject?: string, sentAt?: string}       $mail   What was read of the mail; empty when it was not readable.
	 *
	 * @return string|null The contactmoment's id, or null when none was recorded
	 *                     (not a request or complaint, or the mail is already on it).
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
	 */
	public function record(array $ticket, string $link, array $mail): ?string {
		$data = $ticket['data'];
		if ($ticket['id'] === '' || in_array(($data['ticketType'] ?? null), ['request', 'complaint'], true) === false) {
			return null;
		}

		$key      = $this->externalKey(link: $link);
		$existing = $this->store->findAll(schemaKey: 'ticket', filters: ['parentTicket' => $ticket['id'], 'externalKey' => $key]);
		if ($existing !== []) {
			return null;
		}

		$saved = $this->store->save(schemaKey: 'ticket', data: $this->payload(ticket: $ticket, key: $key, mail: $mail));
		return (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''));
	}//end record()

	/**
	 * The external key of a mail link.
	 *
	 * @param string $link The mail link.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-a-connected-mail-is-a-contactmoment-on-the-ticket-req-mtl-005
	 */
	public function externalKey(string $link): string {
		return self::EXTERNAL_SYSTEM.':'.trim($link);
	}//end externalKey()

	/**
	 * The contactmoment for a mail on a ticket.
	 *
	 * @param array{id: string, data: array<string, mixed>} $ticket The ticket.
	 * @param string                                        $key    The mail's external key.
	 * @param array{subject?: string, sentAt?: string}      $mail   What was read of the mail.
	 *
	 * @return array<string, mixed>
	 */
	private function payload(array $ticket, string $key, array $mail): array {
		$moment = [
			'ticketType'     => 'interaction',
			'channel'        => 'email',
			'direction'      => 'inbound',
			'status'         => 'completed',
			'parentTicket'   => $ticket['id'],
			'title'          => $this->titleOf(ticket: $ticket, mail: $mail),
			'occurredAt'     => $this->occurredAt(sentAt: (string)($mail['sentAt'] ?? '')),
			'externalKey'    => $key,
			'externalSystem' => self::EXTERNAL_SYSTEM,
		];

		return ($moment + $this->carriedFields(ticket: $ticket));
	}//end payload()

	/**
	 * The mail's subject, else the ticket's title, else 'E-mail'; cut to the title limit.
	 *
	 * @param array{id: string, data: array<string, mixed>} $ticket The ticket.
	 * @param array{subject?: string, sentAt?: string}      $mail   What was read of the mail.
	 *
	 * @return string The title.
	 */
	private function titleOf(array $ticket, array $mail): string {
		$title = trim((string)($mail['subject'] ?? ''));
		if ($title === '') {
			$title = trim((string)($ticket['data']['title'] ?? ''));
		}

		if ($title === '') {
			$title = 'E-mail';
		}

		return mb_substr($title, 0, self::MAX_TITLE);
	}//end titleOf()

	/**
	 * The non-empty string fields of the ticket that its contactmoment carries.
	 *
	 * @param array{id: string, data: array<string, mixed>} $ticket The ticket.
	 *
	 * @return array<string, string> The carried fields.
	 */
	private function carriedFields(array $ticket): array {
		$carried = [];
		foreach (self::CARRIED as $field) {
			$value = $ticket['data'][$field] ?? null;
			if (is_string($value) === true && $value !== '') {
				$carried[$field] = $value;
			}
		}

		return $carried;
	}//end carriedFields()

	/**
	 * When the mail was sent, or now when that is unknown.
	 *
	 * @param string $sentAt The mail's date as ATOM, or ''.
	 *
	 * @return string
	 */
	private function occurredAt(string $sentAt): string {
		if ($sentAt !== '') {
			return $sentAt;
		}

		return (new DateTimeImmutable('@'.$this->time->getTime()))->format(DateTimeInterface::ATOM);
	}//end occurredAt()
}//end class
