<?php

/**
 * Pipelinq CustomerContactsQueryListener.
 *
 * Answers integriq's `CustomerContactsQueryEvent`: one page of pipelinq's
 * contact moments, rendered as VNG Klantinteracties klantcontacten. Integriq
 * serves the `klantcontacten` endpoint and adds each self url; pipelinq keeps
 * the mapping (decision 28 Nov 2026, specify-capability-rows 15.1, option a)
 * and adds no API surface of its own.
 *
 * The event is named by string so pipelinq boots without integriq.
 *
 * Two rules the listener keeps:
 *
 *   1. It answers only for the account acting in the request, and only when
 *      that account is the one integriq names in the event. Otherwise it stays
 *      silent, which integriq reads as "nothing from pipelinq".
 *   2. It reads with OpenRegister's access checks on (RBAC and organisation
 *      scoping), so the endpoint shows nobody a contact moment pipelinq itself
 *      would not show them.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @spec openspec/changes/specify-capability-rows/specs/vng-klantinteracties-leaf/spec.md#requirement-stored-contact-moments-can-be-read-in-the-vng-klantinteracties-format
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Integriq\Event\CustomerContactsQueryEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists pipelinq's contact moments as klantcontacten for integriq.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/specify-capability-rows/specs/vng-klantinteracties-leaf/spec.md#requirement-stored-contact-moments-can-be-read-in-the-vng-klantinteracties-format
 */
class CustomerContactsQueryListener implements IEventListener {

	/**
	 * Integriq's query event, named by string so pipelinq boots without integriq.
	 */
	public const EVENT = 'OCA\Integriq\Event\CustomerContactsQueryEvent';

	/**
	 * The declarative mapping: VNG klantcontact field => contact moment (ticket) field.
	 *
	 * The vng-klantinteracties-leaf contract (`onderwerp`, `kanaal`,
	 * `plaatsgevondenOp`), with the text under VNG's own name `inhoud`.
	 */
	public const FIELD_MAP = [
		'nummer'           => 'reference',
		'onderwerp'        => 'title',
		'inhoud'           => 'description',
		'kanaal'           => 'channel',
		'plaatsgevondenOp' => 'occurredAt',
	];

	/**
	 * The most rows one page may ask for.
	 */
	private const MAX_PAGE_SIZE = 100;

	/**
	 * Constructor.
	 *
	 * @param TicketServiceInterface $tickets The ticket store (contact moments are a ticket subtype).
	 * @param IUserSession           $session The account acting in the request.
	 * @param LoggerInterface        $logger  Logs a read that failed.
	 */
	public function __construct(
		private readonly TicketServiceInterface $tickets,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer the query with one page, or with the one contact moment asked for.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/vng-klantinteracties-leaf/spec.md#requirement-stored-contact-moments-can-be-read-in-the-vng-klantinteracties-format
	 */
	public function handle(Event $event): void {
		// An instanceof on a class that is not loaded is false, never an autoload fatal.
		if (($event instanceof CustomerContactsQueryEvent) === false || $this->mayAnswer(event: $event) === false) {
			return;
		}

		try {
			if ($event->uuid !== null && $event->uuid !== '') {
				$found = $this->one(uuid: $event->uuid);
				$event->answer(appId: AppIdentity::APP_ID, results: $found, count: count($found));
				return;
			}

			$this->page(event: $event);
		} catch (Throwable $e) {
			// Silence, not a wrong answer: integriq lists nothing from pipelinq.
			$this->logger->warning(
				'CustomerContactsQueryListener: the contact moments could not be read',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Render one contact moment (a ticket row) as a klantcontact.
	 *
	 * @param array<string, mixed> $moment The contact moment.
	 *
	 * @return array<string, mixed> The klantcontact, without its self url.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/vng-klantinteracties-leaf/spec.md#requirement-stored-contact-moments-can-be-read-in-the-vng-klantinteracties-format
	 */
	public static function toCustomerContact(array $moment): array {
		$contact = ['uuid' => (string)($moment['id'] ?? $moment['uuid'] ?? '')];
		foreach (self::FIELD_MAP as $vngField => $field) {
			$contact[$vngField] = (string)($moment[$field] ?? '');
		}

		// Required by VNG; pipelinq records neither per contact moment.
		$contact['taal']         = 'nld';
		$contact['vertrouwelijk'] = false;

		return $contact;
	}//end toCustomerContact()

	/**
	 * Whether the acting account is the one the event names, and the store is set up.
	 *
	 * @param CustomerContactsQueryEvent $event The query event.
	 *
	 * @return bool
	 */
	private function mayAnswer(CustomerContactsQueryEvent $event): bool {
		$user = $this->session->getUser();

		return $user !== null
			&& $event->userId !== ''
			&& $user->getUID() === $event->userId
			&& $this->tickets->isConfigured() === true;
	}//end mayAnswer()

	/**
	 * Answer one page of contact moments, newest first, with the total.
	 *
	 * @param CustomerContactsQueryEvent $event The query event.
	 *
	 * @return void
	 */
	private function page(CustomerContactsQueryEvent $event): void {
		$pageSize = max(1, min(self::MAX_PAGE_SIZE, $event->pageSize));
		$page     = max(1, $event->page);
		$filters  = [
			'register'   => $this->tickets->getRegisterId(),
			'schema'     => $this->tickets->getSchemaId(),
			'ticketType' => TicketServiceInterface::TYPE_CONTACTMOMENT,
		];

		$objects = $this->tickets->getObjectService();
		$rows    = $objects->findAll(
			config: [
				'filters' => $filters,
				'limit'   => $pageSize,
				'offset'  => (($page - 1) * $pageSize),
				'order'   => ['occurredAt' => 'DESC'],
			]
		);

		$results = array_map(
			fn (mixed $row): array => self::toCustomerContact(moment: $this->dataOf(row: $row)),
			$rows
		);

		$event->answer(appId: AppIdentity::APP_ID, results: $results, count: $objects->count(config: ['filters' => $filters]));
	}//end page()

	/**
	 * The one contact moment with this uuid, as a list of zero or one klantcontact.
	 *
	 * A uuid that is not a contact moment, or that the account may not read, is
	 * an empty list: integriq then answers 404 either way.
	 *
	 * @param string $uuid The contact moment's uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function one(string $uuid): array {
		$row = $this->tickets->getObjectService()->find(id: $uuid);
		if ($row === null) {
			return [];
		}

		$moment = $this->dataOf(row: $row);
		if ((string)($moment['ticketType'] ?? '') !== TicketServiceInterface::TYPE_CONTACTMOMENT) {
			return [];
		}

		return [self::toCustomerContact(moment: $moment)];
	}//end one()

	/**
	 * A stored row as an array.
	 *
	 * @param mixed $row An array or a JSON-serialisable object entity.
	 *
	 * @return array<string, mixed>
	 */
	private function dataOf(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (($row instanceof \JsonSerializable) === true) {
			$data = $row->jsonSerialize();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return [];
	}//end dataOf()
}//end class
