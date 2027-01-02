<?php

/**
 * Pipelinq BerichtenboxZaakStatusListener.
 *
 * Listens for OpenRegister ObjectUpdatedEvent on zaakafhandelapp's zaak
 * schema. When a zaak transitions to a terminal or notification-worthy
 * status (afgehandeld, afgewezen, meer-info-nodig, in-behandeling), it
 * calls BerichtenboxService::queueOutboundMessage() with the burger's
 * BSN resolved from the linked Contactmoment / Burger record. The
 * listener is best-effort: any error is logged and swallowed so zaak
 * processing is never blocked (REQ-OUTBOUND-001 / Acceptance 1).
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
 * @spec openspec/specs/berichtenbox/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Berichtenbox\CaseStatusMessage;
use OCA\Pipelinq\Service\Berichtenbox\MessageOptions;
use OCA\Pipelinq\Util\EntityAccessorTrait;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Zaak status-change → Berichtenbox dispatch listener.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
 */
class BerichtenboxZaakStatusListener implements IEventListener {
	use EntityAccessorTrait;

	/**
	 * Statuses that trigger a Berichtenbox dispatch.
	 *
	 * @var array<int, string>
	 */
	public const TRIGGER_STATUSES = [
		'received',
		'in-progress',
		'more-info-needed',
		'handled',
		'rejected',
	];

	/**
	 * Constructor.
	 *
	 * The bridge service and the ticket resolver are resolved from the
	 * container only for a case that moved into a trigger status: this
	 * listener runs on every object update of every app, and building the
	 * Berichtenbox delivery chain for the rest is work nobody asked for.
	 *
	 * @param IAppConfig         $appConfig App config.
	 * @param ContainerInterface $container Resolves the bridge service and the ticket resolver on first use.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OR ObjectUpdatedEvent for a zaak.
	 *
	 * Duck-typed on the event class name so we don't hard-require
	 * zaakafhandelapp at compile time (the listener is bound from the
	 * Application bootstrap and silently no-ops when the event class
	 * isn't loaded).
	 *
	 * @param Event $event Event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/berichtenbox/spec.md#REQ-OUTBOUND-001
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->isCaseUpdate(event: $event) === false) {
			return;
		}

		try {
			$this->queueStatusChange(event: $event);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'BerichtenboxZaakStatusListener: dispatch suppressed.',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end handle()

	/**
	 * Queue a Berichtenbox message when a case moved into a trigger status.
	 *
	 * @param Event $event Event.
	 *
	 * @return void
	 */
	private function queueStatusChange(Event $event): void {
		[$oldData, $newData] = $this->extractObjectPair(event: $event);
		if ($newData === null) {
			return;
		}

		$newStatus = $this->triggeredStatus(newData: $newData, oldStatus: (string)($oldData['status'] ?? ''));
		if ($newStatus === '') {
			return;
		}

		$bsn = $this->resolveCaseBsn(newData: $newData);
		if ($bsn === '') {
			$this->logNoBsn(newData: $newData);
			return;
		}

		$this->container->get(BerichtenboxServiceInterface::class)->queueOutboundMessage(
			message: new CaseStatusMessage(
				caseId: (string)($newData['id'] ?? $newData['uuid'] ?? ''),
				interactionId: (string)($newData['interactionId'] ?? null),
				status: $newStatus,
				bsn: $bsn
			),
			options: $this->statusMessageOptions(newData: $newData)
		);
	}//end queueStatusChange()

	/**
	 * The case's new status when it changed into a trigger status, else ''.
	 *
	 * @param array  $newData   The updated case.
	 * @param string $oldStatus The previous status.
	 *
	 * @return string
	 */
	private function triggeredStatus(array $newData, string $oldStatus): string {
		$newStatus = (string)($newData['status'] ?? '');
		if ($newStatus === '' || $newStatus === $oldStatus) {
			return '';
		}

		if (in_array($newStatus, self::TRIGGER_STATUSES, true) === false) {
			return '';
		}

		return $newStatus;
	}//end triggeredStatus()

	/**
	 * The case's BSN, falling back to the linked Contactmoment.
	 *
	 * @param array $newData The updated case.
	 *
	 * @return string The BSN, or '' when none resolves.
	 */
	private function resolveCaseBsn(array $newData): string {
		$bsn = (string)($newData['bsn'] ?? '');
		if ($bsn === '') {
			// Try the linked Contactmoment.
			$bsn = $this->resolveBsnViaContactmoment(
				interactionId: (string)($newData['interactionId'] ?? '')
			);
		}

		return $bsn;
	}//end resolveCaseBsn()

	/**
	 * Log a status change skipped because no BSN resolved.
	 *
	 * @param array $newData The updated case.
	 *
	 * @return void
	 */
	private function logNoBsn(array $newData): void {
		$this->logger->info(
			'BerichtenboxZaakStatusListener: no BSN resolved, skipping.',
			['caseId' => (string)($newData['id'] ?? '')]
		);
	}//end logNoBsn()

	/**
	 * Build the message options (template variables and attachments) for the updated case.
	 *
	 * @param array $newData The updated case.
	 *
	 * @return MessageOptions
	 */
	private function statusMessageOptions(array $newData): MessageOptions {
		return new MessageOptions(
			templateOverride: null,
			extraVariables: [
				'caseType' => (string)($newData['caseType'] ?? ''),
				'language' => (string)($newData['language'] ?? 'nl'),
			],
			attachments: ($newData['attachments'] ?? [])
		);
	}//end statusMessageOptions()

	/**
	 * Heuristic: is this an OR ObjectUpdatedEvent on a zaak schema?
	 *
	 * @param Event $event Event.
	 *
	 * @return bool
	 */
	private function isCaseUpdate(Event $event): bool {
		$class = $event::class;
		if (str_contains($class, 'ObjectUpdatedEvent') === false) {
			return false;
		}

		// Best-effort schema detection.
		if (method_exists($event, 'getNewObject') === false) {
			return false;
		}

		// `getSchema()` is served by Entity::__call, so method_exists() is FALSE
		// for it on a real ObjectEntity and this guard rejected every event
		// (pipelinq#807). Note the second, independent kill switch below: no
		// `zaak_schema` app-config key is written anywhere in this app and the
		// register declares no `zaak` schema, so `$zaakSchema` is '' and the
		// listener still cannot fire. That gap is a configuration/product
		// decision and is deliberately NOT invented here.
		$new = $event->getNewObject();
		$schemaId = $this->readEntityValue(entity: $new, getter: 'getSchema');
		if ($schemaId === '') {
			return false;
		}

		$caseSchema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'zaak_schema',
			''
		);
		// `$schemaId === $caseSchema` already excludes the empty case: $schemaId
		// is a non-empty-string here, so the `$caseSchema !== ''` conjunct this
		// replaces could never be false.
		return ($schemaId === $caseSchema);
	}//end isZaakUpdate()

	/**
	 * Extract (old, new) object data from an OR event.
	 *
	 * @param Event $event Event.
	 *
	 * @return array{0: ?array, 1: ?array}
	 */
	private function extractObjectPair(Event $event): array {
		$oldData = $this->objectDataOf(event: $event, getter: 'getOldObject');
		$newData = $this->objectDataOf(event: $event, getter: 'getNewObject');

		return [$oldData, $newData];
	}//end extractObjectPair()

	/**
	 * The object data an event carries behind a getter, or null when absent.
	 *
	 * @param Event  $event  Event.
	 * @param string $getter `getOldObject` or `getNewObject`.
	 *
	 * @return array|null
	 */
	private function objectDataOf(Event $event, string $getter): array|null {
		if (method_exists($event, $getter) === false) {
			return null;
		}

		$object = $event->{$getter}();
		if ($object !== null && method_exists($object, 'getObject') === true) {
			$candidate = $object->getObject();
			if (is_array($candidate) === true) {
				return $candidate;
			}
		}

		return null;
	}//end objectDataOf()

	/**
	 * Resolve a BSN by reading the linked Contactmoment + Burger.
	 *
	 * The contactmoment is a `ticket` with `ticketType: contactmoment`
	 * (unify-ticket-supertype), so the lookup resolves the unified ticket
	 * schema through TicketService instead of the retired
	 * `contactmoment_schema`.
	 *
	 * @param string $interactionId Contactmoment (ticket) uuid.
	 *
	 * @return string
	 */
	private function resolveBsnViaContactmoment(string $interactionId): string {
		$tickets = $this->configuredTickets(interactionId: $interactionId);
		if ($tickets === null) {
			return '';
		}

		try {
			return $this->bsnOfInteraction(tickets: $tickets, interactionId: $interactionId);
		} catch (\Throwable $e) {
			$this->logger->info(
				'BerichtenboxZaakStatusListener: BSN-via-contactmoment lookup failed.',
				['exception' => $e->getMessage()]
			);
			return '';
		}//end try
	}//end resolveBsnViaContactmoment()

	/**
	 * The ticket service, or null when there is no contact moment or tickets are not configured.
	 *
	 * @param string $interactionId Contactmoment (ticket) uuid.
	 *
	 * @return TicketServiceInterface|null
	 */
	private function configuredTickets(string $interactionId): ?TicketServiceInterface {
		if ($interactionId === '') {
			return null;
		}

		$tickets = $this->container->get(TicketServiceInterface::class);

		if ($tickets->isConfigured() === false) {
			return null;
		}

		return $tickets;
	}//end configuredTickets()

	/**
	 * Read the BSN stored on a contact moment.
	 *
	 * The find() contract returns an ObjectEntityInterface, whose getObject() is a
	 * non-nullable array, so the result needs no array check.
	 *
	 * @param TicketServiceInterface $tickets       The ticket service.
	 * @param string                 $interactionId The contact moment.
	 *
	 * @return string The BSN, '' when the contact moment is gone or holds none.
	 */
	private function bsnOfInteraction(TicketServiceInterface $tickets, string $interactionId): string {
		$options = new ObjectFindOptions(register: $tickets->getRegisterId(), schema: $tickets->getSchemaId());
		$row = $tickets->getObjectService()->find(id: $interactionId, options: $options);
		if ($row === null) {
			return '';
		}

		return (string)($row->getObject()['bsn'] ?? '');
	}//end bsnOfInteraction()
}//end class
