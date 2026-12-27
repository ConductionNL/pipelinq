<?php

/**
 * Pipelinq QuoteController.
 *
 * Sends a quote from a lead's lines (products-quote-from-lead). The browser
 * talks only to pipelinq: pipelinq reads the lead as the caller, filinq
 * renders the PDF and files a copy in the caller's Files, pipelinq mails it
 * and logs an outbound contact moment on the lead.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\FilinqLetterAdapterInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCA\Pipelinq\Service\Quote\QuoteSender;
use OCA\Pipelinq\Service\Quote\QuoteSigningRequester;
use OCA\Pipelinq\Service\Quote\QuoteValidity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * Quotes sent from a lead.
 *
 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The quote surfaces of a lead (send, reminder, signing) share its access checks.
 */
class QuoteController extends Controller {

	/**
	 * Without a valid-until date a quote holds this many days.
	 *
	 * @var int
	 */
	private const DEFAULT_VALID_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request      The request.
	 * @param QuoteSender                  $sender       Renders, mails and logs the quote.
	 * @param FilinqLetterAdapterInterface $letters      Whether filinq is there, and the template.
	 * @param IUserSession                 $userSession  The acting user.
	 * @param CallerObjectReaderInterface  $reader       Reads the lead as the caller.
	 * @param ObjectOwnerAccessPolicy      $accessPolicy Who may act on a lead.
	 * @param QuoteSigningRequester        $signing      Sends a quote to the client to sign through filinq.
	 */
	public function __construct(
		IRequest $request,
		private readonly QuoteSender $sender,
		private readonly FilinqLetterAdapterInterface $letters,
		private readonly IUserSession $userSession,
		private readonly CallerObjectReaderInterface $reader,
		private readonly ObjectOwnerAccessPolicy $accessPolicy,
		private readonly QuoteSigningRequester $signing,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/leads/{id}/quotes: send a quote from this lead's lines.
	 *
	 * Body: `templateId`, and optionally `validUntil` (Y-m-d, today or later;
	 * thirty days from today when absent). Refuses, in this order: no user
	 * (401), no template id or a bad date (400), no filinq (503), a lead the
	 * caller may not read (404), an unknown template (404), no recipient
	 * (422), a render or mail that failed (502).
	 *
	 * @param string $id The lead id.
	 *
	 * @return JSONResponse The sent quote, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-sent-quote-does-not-change-afterwards-req-qslice-004
	 */
	#[NoAdminRequired]
	public function send(string $id): JSONResponse {
		$uid = $this->userId();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$inputs = $this->sendInputs();
		if ($inputs instanceof JSONResponse) {
			return $inputs;
		}

		[$templateId, $validUntil] = $inputs;
		$lead = $this->sendableLead(id: $id, uid: $uid, templateId: $templateId);
		if ($lead instanceof JSONResponse) {
			return $lead;
		}

		try {
			return new JSONResponse($this->sender->send(leadId: $id, lead: $lead, templateId: $templateId, validUntil: $validUntil));
		} catch (QuoteRefusedException $e) {
			return new JSONResponse(['message' => $e->getMessage()] + $e->getDetails(), $e->getStatus());
		}
	}//end send()

	/**
	 * Read the template id and the valid-until date of a send request.
	 *
	 * @return array{0: string, 1: string}|JSONResponse The template id and the date (Y-m-d), or the 400 refusal.
	 */
	private function sendInputs(): array|JSONResponse {
		$templateId = trim((string) $this->request->getParam('templateId', ''));
		if ($templateId === '') {
			return new JSONResponse(['message' => 'Missing required parameter: templateId'], Http::STATUS_BAD_REQUEST);
		}

		$validUntil = self::validUntil(
			value: (string) $this->request->getParam('validUntil', ''),
			today: new DateTimeImmutable('today'),
			days: $this->sender->validDays()
		);
		if ($validUntil === null) {
			return new JSONResponse(['message' => 'validUntil must be a date (Y-m-d), today or later'], Http::STATUS_BAD_REQUEST);
		}

		return [$templateId, $validUntil];
	}//end sendInputs()

	/**
	 * The lead a quote is sent from, once filinq, the lead and the template are there.
	 *
	 * @param string $id         The lead id.
	 * @param string $uid        The caller.
	 * @param string $templateId The quote template.
	 *
	 * @return array<string, mixed>|JSONResponse The lead, or the 503 or 404 refusal.
	 */
	private function sendableLead(string $id, string $uid, string $templateId): array|JSONResponse {
		$refusal = $this->unavailableRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$lead = $this->readLead(id: $id, uid: $uid);
		if ($lead === null) {
			return new JSONResponse(['message' => 'Lead not found'], Http::STATUS_NOT_FOUND);
		}

		$template = $this->template(templateId: $templateId);
		if ($template instanceof JSONResponse) {
			return $template;
		}

		return $lead;
	}//end sendableLead()

	/**
	 * GET /api/leads/{id}/quotes/recipient: who a quote for this lead would go to.
	 *
	 * The dialog shows it before sending. `recipient` is null when neither the
	 * contact nor the client has an email address. A lead the caller may not
	 * read answers 404.
	 *
	 * @param string $id The lead id.
	 *
	 * @return JSONResponse `{recipient: {email, name, source}|null}`, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 */
	#[NoAdminRequired]
	public function recipient(string $id): JSONResponse {
		$uid = $this->userId();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$lead = $this->readLead(id: $id, uid: $uid);
		if ($lead === null) {
			return new JSONResponse(['message' => 'Lead not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['recipient' => $this->sender->recipientFor(lead: $lead)]);
	}//end recipient()

	/**
	 * POST /api/leads/{id}/quotes/reminder: remind the client of a quote that waits for them.
	 *
	 * Body: `quoteId`, a quote of this lead that is sent and not accepted.
	 * Mails the lead's recipient and logs the outbound contact moment; filinq
	 * is not needed. Refuses, in this order: no user (401), no quote id (400),
	 * a lead the caller may not read (404), a quote that is not this lead's or
	 * cannot be read (404), a quote that no longer waits (409), no recipient
	 * (422), a mail that failed (502).
	 *
	 * @param string $id The lead id.
	 *
	 * @return JSONResponse `{number, recipient, contactMomentId}`, or the refusal.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	#[NoAdminRequired]
	public function remind(string $id): JSONResponse {
		$found = $this->requireLeadQuote(id: $id);
		if ($found instanceof JSONResponse) {
			return $found;
		}

		['lead' => $lead, 'quote' => $quote] = $found;

		if (self::waitsForClient(quote: $quote) === false) {
			return new JSONResponse(['message' => 'This quote no longer waits for the client'], Http::STATUS_CONFLICT);
		}

		try {
			return new JSONResponse($this->sender->remind(leadId: $id, lead: $lead, quote: $quote));
		} catch (QuoteRefusedException $e) {
			return new JSONResponse(['message' => $e->getMessage()] + $e->getDetails(), $e->getStatus());
		}
	}//end remind()

	/**
	 * Send a quote of this lead to the client to sign (capability row portal-sign).
	 *
	 * Body: `quoteId`, a quote of this lead that is sent and not accepted.
	 * Filinq mails the lead's recipient a signing link for the quote's PDF;
	 * the quote records the request, and later the signature.
	 *
	 * @param string $id The lead.
	 *
	 * @return JSONResponse The quote number, the signing request id, the signer and the level.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	#[NoAdminRequired]
	public function requestSignature(string $id): JSONResponse {
		$found = $this->requireLeadQuote(id: $id);
		if ($found instanceof JSONResponse) {
			return $found;
		}

		['uid' => $uid, 'lead' => $lead, 'quote' => $quote, 'quoteId' => $quoteId] = $found;

		if (self::waitsForClient(quote: $quote) === false || ($quote['signingStatus'] ?? '') === 'signed') {
			return new JSONResponse(['message' => 'This quote no longer waits for the client'], Http::STATUS_CONFLICT);
		}

		$quote['id'] = $quoteId;
		try {
			return new JSONResponse($this->signing->request(leadId: $id, lead: $lead, quote: $quote, uid: $uid));
		} catch (QuoteRefusedException $e) {
			return new JSONResponse(['message' => $e->getMessage()] + $e->getDetails(), $e->getStatus());
		}
	}//end requestSignature()

	/**
	 * Whether a quote still waits for the client: sent, and not accepted.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when a reminder makes sense.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-a-reminder-about-a-sent-quote-is-mailed-and-logged-req-qslice-005
	 */
	public static function waitsForClient(array $quote): bool {
		return ($quote['status'] ?? '') === 'sent' && trim((string) ($quote['acceptedAt'] ?? '')) === '';
	}//end waitsForClient()

	/**
	 * The id of the quote's lead, whether stored as a uuid string or an object with an id.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string The lead id, or '' when there is none.
	 */
	private static function leadOf(array $quote): string {
		$lead = ($quote['lead'] ?? '');
		if (is_array($lead) === true) {
			$lead = ($lead['id'] ?? ($lead['uuid'] ?? ''));
		}

		if (is_string($lead) === false) {
			return '';
		}

		return trim($lead);
	}//end leadOf()

	/**
	 * The last day a quote holds: the date asked for, or the admin's number
	 * of days (thirty unless set) from today.
	 *
	 * @param string            $value The requested date, or ''.
	 * @param DateTimeImmutable $today Today, at midnight.
	 * @param int               $days  How many days a quote holds without a date.
	 *
	 * @return string|null The date as Y-m-d, or null when it is not a date or lies in the past.
	 *
	 * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-a-quote-is-sent-as-a-pdf-and-logged-req-qslice-002
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public static function validUntil(string $value, DateTimeImmutable $today, int $days=self::DEFAULT_VALID_DAYS): ?string {
		return (new QuoteValidity())->until(value: $value, today: $today, days: $days);
	}//end validUntil()

	/**
	 * The acting user's id, or null when nobody is signed in.
	 *
	 * @return string|null The user id.
	 */
	private function userId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end userId()

	/**
	 * The 503 refusal when filinq is not available.
	 *
	 * @return JSONResponse|null The refusal, or null when filinq is available.
	 */
	private function unavailableRefusal(): ?JSONResponse {
		$reason = $this->letters->unavailableReason();
		if ($reason === null) {
			return null;
		}

		return new JSONResponse(
			['message' => 'filinq is not available, so no quote can be sent.', 'reason' => $reason],
			Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end unavailableRefusal()

	/**
	 * The caller, the lead and the quote a quote action names, or the refusal:
	 * no user (401), then the refusals of leadQuote().
	 *
	 * @param string $id The lead id.
	 *
	 * @return array{uid: string, lead: array, quote: array, quoteId: string}|JSONResponse The caller, lead and quote, or the refusal.
	 */
	private function requireLeadQuote(string $id): array|JSONResponse {
		$uid = $this->userId();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->leadQuote(id: $id, uid: $uid);
	}//end requireLeadQuote()

	/**
	 * The lead and the quote a quote action names, or the refusal: no quote id
	 * (400), a lead the caller may not read (404), a quote that is not this
	 * lead's or cannot be read (404).
	 *
	 * @param string $id  The lead id.
	 * @param string $uid The caller.
	 *
	 * @return array{uid: string, lead: array, quote: array, quoteId: string}|JSONResponse The caller, lead and quote, or the refusal.
	 */
	private function leadQuote(string $id, string $uid): array|JSONResponse {
		$quoteId = trim((string) $this->request->getParam('quoteId', ''));
		if ($quoteId === '') {
			return new JSONResponse(['message' => 'Missing required parameter: quoteId'], Http::STATUS_BAD_REQUEST);
		}

		$lead = $this->readLead(id: $id, uid: $uid);
		if ($lead === null) {
			return new JSONResponse(['message' => 'Lead not found'], Http::STATUS_NOT_FOUND);
		}

		$quote = $this->quoteOfLead(id: $id, quoteId: $quoteId);
		if ($quote === null) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		return ['uid' => $uid, 'lead' => $lead, 'quote' => $quote, 'quoteId' => $quoteId];
	}//end leadQuote()

	/**
	 * A quote that belongs to this lead, or null when it is absent or another lead's.
	 *
	 * @param string $id      The lead id.
	 * @param string $quoteId The quote id.
	 *
	 * @return array<string, mixed>|null The quote.
	 */
	private function quoteOfLead(string $id, string $quoteId): ?array {
		$quote = $this->reader->read(id: $quoteId, schemaKey: 'salesQuote_schema');
		if ($quote === null || self::leadOf(quote: $quote) !== $id) {
			return null;
		}

		return $quote;
	}//end quoteOfLead()

	/**
	 * The lead as the caller reads it, or null when it is absent or not theirs.
	 *
	 * @param string $id  The lead id.
	 * @param string $uid The caller.
	 *
	 * @return array<string, mixed>|null The lead.
	 */
	private function readLead(string $id, string $uid): ?array {
		$lead = $this->reader->read(id: $id, schemaKey: 'lead_schema');
		if ($lead === null) {
			return null;
		}

		$lead['id'] = ($lead['id'] ?? $id);
		// Existence is not authorization: OpenRegister answers a read whatever
		// `_rbac` says, so this app decides, as the lead pages do.
		if ($this->accessPolicy->mayAccess(uid: $uid, object: $lead, ownerField: 'assignee') === false) {
			return null;
		}

		return $lead;
	}//end readLead()

	/**
	 * The template when it is one of pipelinq's, else the 404 (or 502 when filinq refuses the lookup).
	 *
	 * @param string $templateId The template id.
	 *
	 * @return array<string, mixed>|JSONResponse The template, or the refusal.
	 */
	private function template(string $templateId): array|JSONResponse {
		try {
			$template = $this->letters->findTemplate(templateId: $templateId);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => 'filinq could not look up the template.', 'reason' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}

		if ($template === null) {
			return new JSONResponse(['message' => 'Template not found'], Http::STATUS_NOT_FOUND);
		}

		return $template;
	}//end template()
}//end class
