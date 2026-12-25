<?php

/**
 * Pipelinq Semantic Handover
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two hand-overs a person starts on a record: a request ticket converted
 * into a case (`convert-to-case`) and a running contract sent to invoicing
 * (`send-to-invoicing`), each through OpenRegister's declared
 * x-openregister-handoff and with its write-back on the source record. Shared
 * by the routes in SemanticHandoffController and the flow nodes
 * `pipelinq.convert-to-case` / `pipelinq.send-to-invoicing` that the declared
 * actions run. Callers authorise first: the CRM privilege for a request, the
 * contract's owner for a contract ({@see self::mayActOnContract()}).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Handover
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Handover;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\SemanticHandoffServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Util\ConfiguredSchemaSlug;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Convert a request to a case, send a contract to invoicing; each answer is `{status, body}`.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Moved whole from SemanticHandoffController; the
 *   OpenRegister object surface and the handoff engine are its collaborators.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */
class SemanticHandover {
	use PayloadToArray;
	use ConfiguredSchemaSlug;

	/**
	 * Canonical semantic kind URIs.
	 */
	public const KIND_CASE    = 'https://openregister.app/ns#Case';
	public const KIND_INVOICE = 'https://openregister.app/ns#Invoice';

	/**
	 * Declared x-openregister-handoff entry ids.
	 */
	private const HANDOFF_CONVERT_TO_CASE   = 'convert-to-case';
	private const HANDOFF_SEND_TO_INVOICING = 'send-to-invoicing';

	/**
	 * The statuses of a running contract, which may be sent to invoicing: an
	 * expiring contract still runs until its end date (PqContract).
	 */
	public const INVOICEABLE_STATUSES = ['active', 'expiring'];

	/**
	 * Built-in slug of the unified ticket schema (app-config overridable).
	 */
	private const TICKET_SCHEMA_SLUG = 'ticket';

	/**
	 * Constructor.
	 *
	 * @param SemanticHandoffServiceInterface $handoffService Kind resolution + emit wrapper.
	 * @param ContainerInterface              $container      DI container (OR ObjectService).
	 * @param IAppConfig                      $appConfig      App config (register/schema slugs).
	 * @param TicketServiceInterface          $ticketService  Unified ticket resolver.
	 * @param ObjectOwnerAccessPolicy         $accessPolicy   Per-object owner authorization.
	 * @param LoggerInterface                 $logger         Logger.
	 * @param IL10N                           $l10n           Writes the answer that tells the customer the case number.
	 */
	public function __construct(
		private SemanticHandoffServiceInterface $handoffService,
		private ContainerInterface $container,
		protected readonly IAppConfig $appConfig,
		private TicketServiceInterface $ticketService,
		private ObjectOwnerAccessPolicy $accessPolicy,
		private LoggerInterface $logger,
		private IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Convert a loaded request ticket into a case.
	 *
	 * @param string               $id             Request-ticket UUID.
	 * @param array<string, mixed> $request        The request.
	 * @param string               $caseType       The case type chosen (a UUID), '' for none.
	 * @param bool                 $keepOpen       Whether the request stays open.
	 * @param bool                 $informCustomer Whether the customer is told the case number.
	 *
	 * @return array{status: int, body: array<string, mixed>} The conversion outcome.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
	 */
	public function convert(string $id, array $request, string $caseType, bool $keepOpen, bool $informCustomer): array {
		$unavailable = $this->conversionUnavailable(request: $request);
		if ($unavailable !== null) {
			return $unavailable;
		}

		$caseTypeError = $this->recordRequestedCaseType(id: $id, request: $request, caseType: trim($caseType));
		if ($caseTypeError !== null) {
			return $caseTypeError;
		}

		$result = $this->handoffService->handoff(
			register: $this->registerSlug(),
			schema: $this->ticketSchema(),
			id: $id,
			handoffId: self::HANDOFF_CONVERT_TO_CASE
		);
		if ($result['ok'] !== true) {
			return ['status' => Http::STATUS_BAD_GATEWAY, 'body' => ['status' => 'handoff-failed', 'reason' => (string)$result['reason']]];
		}

		return $this->closeConvertedRequest(
			id: $id,
			request: $request,
			result: $result,
			options: ['keepOpen' => $keepOpen, 'informCustomer' => $informCustomer]
		);
	}//end convert()

	/**
	 * The conflict response when a request cannot be converted, or null when it can.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private function conversionUnavailable(array $request): ?array {
		if ((string)($request['status'] ?? '') !== 'in_progress') {
			return [
				'status' => Http::STATUS_CONFLICT,
				'body'   => ['status' => 'invalid-status', 'message' => 'Conversion is only available from in_progress.'],
			];
		}

		if ($this->handoffService->hasImplementer(kindUri: self::KIND_CASE) === false) {
			return ['status' => Http::STATUS_CONFLICT, 'body' => ['status' => 'not-available']];
		}

		return null;
	}//end conversionUnavailable()

	/**
	 * Send an authorised, running contract through the invoicing handoff and record it.
	 *
	 * @param string               $id       Contract UUID.
	 * @param string               $uid      The acting user id.
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return array{status: int, body: array<string, mixed>} The handoff outcome.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
	 */
	public function invoice(string $id, string $uid, array $contract): array {
		if (in_array((string)($contract['status'] ?? ''), self::INVOICEABLE_STATUSES, true) === false) {
			return [
				'status' => Http::STATUS_CONFLICT,
				'body'   => ['status' => 'invalid-status', 'message' => 'Send to invoicing is only available on a running contract (active or expiring).'],
			];
		}

		if ($this->handoffService->hasImplementer(kindUri: self::KIND_INVOICE) === false) {
			return ['status' => Http::STATUS_CONFLICT, 'body' => ['status' => 'not-available']];
		}

		$result = $this->handoffService->handoff(
			register: $this->registerSlug(),
			schema: $this->contractSchema(),
			id: $id,
			handoffId: self::HANDOFF_SEND_TO_INVOICING
		);
		if ($result['ok'] !== true) {
			return ['status' => Http::STATUS_BAD_GATEWAY, 'body' => ['status' => 'handoff-failed', 'reason' => (string)$result['reason']]];
		}

		$this->recordInvoice(id: $id, uid: $uid, contract: $contract, result: $result);

		return [
			'status' => Http::STATUS_OK,
			'body'   => ['status' => 'sent', 'invoiceReference' => (string)$result['targetUuid'], 'correlationId' => (string)$result['correlationId']],
		];
	}//end invoice()

	/**
	 * A contract by id, or null when absent. Loads; the caller authorises.
	 *
	 * @param string $id Contract UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	public function loadContract(string $id): ?array {
		return $this->loadObject(schema: $this->contractSchema(), id: $id);
	}//end loadContract()

	/**
	 * The contract schema (app-config overridable).
	 *
	 * @return string Schema id or slug.
	 */
	public function contractSchema(): string {
		return $this->resolveSchemaSlug(key: 'contract_schema', default: 'salesContract');
	}//end contractSchema()

	/**
	 * Store the case type the person chose on the request, where the handoff
	 * mapping reads it (`caseType` <- `requestedCaseType`).
	 *
	 * @param string               $id       Request-ticket UUID.
	 * @param array<string, mixed> $request  The request, updated in place.
	 * @param string               $caseType The chosen case type, '' for none.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null An error, or null when there is none.
	 */
	private function recordRequestedCaseType(string $id, array &$request, string $caseType): ?array {
		if ($caseType === '') {
			return null;
		}

		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $caseType) !== 1) {
			return ['status' => Http::STATUS_BAD_REQUEST, 'body' => ['status' => 'invalid-case-type']];
		}

		$request['ticketType'] = TicketServiceInterface::TYPE_REQUEST;
		$request['requestedCaseType'] = $caseType;
		if ($this->saveObject(schema: $this->ticketSchema(), id: $id, payload: $request) === false) {
			return ['status' => Http::STATUS_BAD_GATEWAY, 'body' => ['status' => 'handoff-failed', 'reason' => 'case-type-not-saved']];
		}

		return null;
	}//end recordRequestedCaseType()

	/**
	 * Write the case reference back on a converted request and answer.
	 *
	 * @param string               $id             Request-ticket UUID.
	 * @param array<string, mixed> $request        The request.
	 * @param array<string, mixed> $result  The handoff result.
	 * @param array{keepOpen: bool, informCustomer: bool} $options Whether the request stays open and whether the customer is told the case number.
	 *
	 * @return array{status: int, body: array<string, mixed>} The conversion outcome.
	 */
	private function closeConvertedRequest(string $id, array $request, array $result, array $options): array {
		// Keep the discriminator pinned on the round-tripped payload so the
		// write can never silently untype the ticket.
		$request['ticketType'] = TicketServiceInterface::TYPE_REQUEST;
		if ($options['keepOpen'] === false) {
			$request['status'] = 'converted';
		}

		$request['caseReference'] = (string)$result['targetUuid'];
		if ($options['informCustomer'] === true) {
			$request = $this->withCaseAnswer(request: $request, caseUuid: (string)$result['targetUuid']);
		}

		if ($this->saveObject(schema: $this->ticketSchema(), id: $id, payload: $request) === false) {
			// The case was created + linked by the engine; only the local
			// status write failed. Surface it honestly without a 5xx.
			return ['status' => Http::STATUS_OK, 'body' => ['status' => 'converted-unsynced', 'caseReference' => (string)$result['targetUuid']]];
		}

		return [
			'status' => Http::STATUS_OK,
			'body'   => ['status' => 'converted', 'caseReference' => (string)$result['targetUuid'], 'correlationId' => (string)$result['correlationId']],
		];
	}//end closeConvertedRequest()

	/**
	 * Stamp the invoice reference and history on the contract and save it.
	 *
	 * @param string               $id       Contract UUID.
	 * @param string               $uid      The acting user id.
	 * @param array<string, mixed> $contract The contract.
	 * @param array<string, mixed> $result   The handoff result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-contract-to-invoicing-handoff-emit
	 */
	private function recordInvoice(string $id, string $uid, array $contract, array $result): void {
		$sentAt = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$contract['invoiceReference'] = (string)$result['targetUuid'];
		$contract['invoicedAt'] = $sentAt;
		$contract['invoicedBy'] = $uid;
		// Every send is kept, so this year's invoicing can be read back.
		$history = $contract['invoiceHistory'] ?? [];
		if (is_array($history) === false) {
			$history = [];
		}

		$history[] = [
			'reference' => (string)$result['targetUuid'],
			'sentAt' => $sentAt,
			'sentBy' => $uid,
			'amount' => (float)($contract['valuePerInterval'] ?? $contract['value'] ?? 0),
		];
		$contract['invoiceHistory'] = array_values($history);
		$this->saveObject(schema: $this->contractSchema(), id: $id, payload: $contract);
	}//end recordInvoice()

	/**
	 * Load a request-type ticket by id (per-object guard + subtype guard).
	 *
	 * A ticket of another subtype (complaint / contactmoment) is reported as
	 * absent so the request endpoints can never act on it.
	 *
	 * @param string $id Ticket UUID.
	 *
	 * @return array<string, mixed>|null The request ticket, or null when absent.
	 */
	public function loadRequestTicket(string $id): ?array {
		$ticket = $this->loadObject(schema: $this->ticketSchema(), id: $id);
		if ($ticket === null) {
			return null;
		}

		if ((string)($ticket['ticketType'] ?? '') !== TicketServiceInterface::TYPE_REQUEST) {
			return null;
		}

		return $ticket;
	}//end loadRequestTicket()

	/**
	 * The unified ticket schema: the configured id, else the built-in slug.
	 *
	 * @return string Schema id or slug.
	 */
	public function ticketSchema(): string {
		$schemaId = $this->ticketService->getSchemaId();
		if ($schemaId !== '') {
			return $schemaId;
		}

		return self::TICKET_SCHEMA_SLUG;
	}//end ticketSchema()

	/**
	 * Per-object authorization for a contract: owner or privileged group.
	 *
	 * @param string $uid The caller user ID.
	 * @param array<string,mixed> $contract The loaded contract.
	 *
	 * @return bool True when the caller may act on this contract.
	 */
	public function mayActOnContract(string $uid, array $contract): bool {
		return $this->accessPolicy->mayAccess(uid: $uid, object: $contract, ownerField: 'ownerId');
	}//end mayActOnContract()

	/**
	 * Load a pipelinq-register object by schema slug/id + id.
	 *
	 * ⚠️ This is a LOAD, not a guard. Its docblock used to say "per-object
	 * guard" and the body has only ever been `find(id, register, schema)`;
	 * callers must authorize the object themselves (#801).
	 *
	 * @param string $schema Schema id or slug.
	 * @param string $id Object UUID.
	 *
	 * @return array<string, mixed>|null The object, or null when absent.
	 */
	private function loadObject(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$entity = $objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $this->registerSlug(), schema: $schema)
			);
		} catch (Throwable $e) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end loadObject()

	/**
	 * The request with an answer to the customer that names the new case:
	 * its number and, when the case has one, its handler. The answer goes
	 * where every answer goes (`customerMessage`, appended to
	 * `portalAnswers`), so the portal shows it as it shows an answer.
	 *
	 * @param array<string, mixed> $request  The request ticket.
	 * @param string               $caseUuid The case the handoff created.
	 *
	 * @return array<string, mixed> The request with the answer.
	 *
	 * @spec openspec/specs/request-management/spec.md#requirement-converting-can-tell-the-customer-the-case-number
	 */
	private function withCaseAnswer(array $request, string $caseUuid): array {
		$case    = ($this->loadAnyObject(id: $caseUuid) ?? []);
		$number  = (string)($case['identifier'] ?? ($case['caseNumber'] ?? ($case['reference'] ?? '')));
		$handler = (string)($case['assigneeName'] ?? ($case['handlerName'] ?? ''));

		$message = $this->l10n->t('Your request is now a case. You can follow it on your personal page.');
		if ($number !== '') {
			$message = $this->l10n->t('Your request is now case %1$s. You can follow it on your personal page.', [$number]);
		}

		if ($handler !== '') {
			$message .= ' ' . $this->l10n->t('%1$s handles the case.', [$handler]);
		}

		$answers = $request['portalAnswers'] ?? [];
		if (is_array($answers) === false) {
			$answers = [];
		}

		$answers[] = ['message' => $message, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z')];
		$request['customerMessage'] = $message;
		$request['portalAnswers']   = array_values($answers);
		return $request;
	}//end withCaseAnswer()

	/**
	 * An object by its UUID in whatever register holds it (the case the
	 * handoff made lives in the case app's register), or null.
	 *
	 * @param string $id The UUID.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function loadAnyObject(string $id): ?array {
		$objectService = $this->objectService();
		if ($objectService === null || $id === '') {
			return null;
		}

		try {
			$entity = $objectService->find(id: $id);
		} catch (Throwable $e) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end loadAnyObject()

	/**
	 * Save an object payload back to the pipelinq register.
	 *
	 * @param string $schema Schema id or slug.
	 * @param string $id Object UUID.
	 * @param array<string, mixed> $payload Full object payload.
	 *
	 * @return bool True on success.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	private function saveObject(string $schema, string $id, array $payload): bool {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return false;
		}

		try {
			$objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $this->registerSlug(), schema: $schema),
					uuid: $id
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'SemanticHandover.saveObject: save failed',
				['id' => $id, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end saveObject()

	/**
	 * Resolve the OpenRegister ObjectService loosely.
	 *
	 * @return object|null Service or null.
	 */
	private function objectService(): ?object {
		try {
			$service = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($service) === false || method_exists($service, 'find') === false) {
			return null;
		}

		return $service;
	}//end objectService()

	/**
	 * The pipelinq register slug (app-config overridable).
	 *
	 * Fails closed on a blanked override. Passing the built-in slug as
	 * getValueString()'s default only covers an ABSENT key: a key that is
	 * present but set to an empty string returns '' verbatim, and none of the
	 * callers here check for that. An empty register is not the same as "no
	 * register" to OpenRegister — ObjectService skips setRegister() for an
	 * empty value, so the query silently inherits whatever register context an
	 * earlier call in the same request left on the shared service instance.
	 * Normalising '' back to the built-in slug, exactly as the sibling
	 * resolveSchemaSlug() already does, keeps every call scoped.
	 *
	 * @return string Slug; never empty.
	 */
	private function registerSlug(): string {
		return $this->resolveSchemaSlug(key: 'register', default: 'pipelinq');
	}//end registerSlug()
}//end class
