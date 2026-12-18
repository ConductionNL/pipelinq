<?php

/**
 * Pipelinq QuoteRequestController
 *
 * POST /api/quotes/{id}/request: an accepted quote becomes a request.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteRequestConversion;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use RuntimeException;

/**
 * Convert an accepted quote to a request ("Convert to order" on the quote page, "Omzetten naar verzoek" in the spec).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */
class QuoteRequestController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request      The request.
	 * @param IUserSession                $userSession  The acting user.
	 * @param CallerObjectReaderInterface $reader       Reads the quote and lead as the caller.
	 * @param ObjectOwnerAccessPolicy     $accessPolicy Who may act on a lead.
	 * @param QuoteRequestConversion      $conversion   Makes the request.
	 * @param IURLGenerator               $urls         Builds the request's page address.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CallerObjectReaderInterface $reader,
		private readonly ObjectOwnerAccessPolicy $accessPolicy,
		private readonly QuoteRequestConversion $conversion,
		private readonly IURLGenerator $urls,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/quotes/{id}/request: make a request (ticket of type request) from an accepted quote.
	 *
	 * A quote converted before answers 409 with the existing request and its
	 * page, unless the body says `force: true` (the user confirmed a duplicate).
	 * Refuses: no user (401), a quote or lead the caller may not read (404),
	 * a quote that is not accepted or ordered (409), a register that is not set up (500).
	 *
	 * @param string $id The quote.
	 *
	 * @return JSONResponse `{id, title, url}` of the new request, or the refusal.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QuoteRequestConversion holds the pure quote-to-request rules.
	 */
	#[NoAdminRequired]
	public function create(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$quote = $this->reader->read(id: $id, schemaKey: 'salesQuote_schema');
		if ($quote === null || $this->mayUseLead(uid: $user->getUID(), quote: $quote) === false) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		if (QuoteRequestConversion::allowed(quote: $quote) === false) {
			return new JSONResponse(['message' => 'Only an accepted quote is converted to an order.'], Http::STATUS_CONFLICT);
		}

		$existing = QuoteRequestConversion::existingRequest(quote: $quote);
		$force = filter_var($this->request->getParam('force', false), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		if ($existing !== '' && $force !== true) {
			return new JSONResponse(
				[
					'message' => 'This quote has already been converted',
					'request' => $existing,
					'url'     => $this->requestUrl(requestId: $existing),
				],
				Http::STATUS_CONFLICT
			);
		}

		try {
			$made = $this->conversion->convert(quoteId: $id, quote: $quote);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$made['url'] = $this->requestUrl(requestId: $made['id']);
		return new JSONResponse($made, Http::STATUS_CREATED);
	}//end create()

	/**
	 * The request's page in the app.
	 *
	 * @param string $requestId The request.
	 *
	 * @return string The address.
	 */
	private function requestUrl(string $requestId): string {
		return $this->urls->linkToRoute('pipelinq.dashboard.page', ['path' => 'tickets/'.$requestId]);
	}//end requestUrl()

	/**
	 * Whether the caller may act on the quote's lead (a quote without a lead is open to every user).
	 *
	 * @param string               $uid   The caller.
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool True when allowed.
	 */
	private function mayUseLead(string $uid, array $quote): bool {
		$leadId = $quote['lead'] ?? '';
		if (is_array($leadId) === true) {
			$leadId = ($leadId['id'] ?? ($leadId['uuid'] ?? ''));
		}

		if (is_string($leadId) === false || $leadId === '') {
			return true;
		}

		$lead = $this->reader->read(id: $leadId, schemaKey: 'lead_schema');
		if ($lead === null) {
			return false;
		}

		$lead['id'] = ($lead['id'] ?? $leadId);
		return $this->accessPolicy->mayAccess(uid: $uid, object: $lead, ownerField: 'assignee');
	}//end mayUseLead()
}//end class
