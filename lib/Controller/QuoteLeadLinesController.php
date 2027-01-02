<?php

/**
 * Pipelinq QuoteLeadLinesController
 *
 * GET and POST /api/quotes/{id}/lead-lines: offer, and copy, the lead's products onto a new quote.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteLeadLines;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * "Copy the lead's products" on a quote made from a lead.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
 */
class QuoteLeadLinesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request      The request.
	 * @param IUserSession                $userSession  The acting user.
	 * @param CallerObjectReaderInterface $reader       Reads the quote and lead as the caller.
	 * @param ObjectOwnerAccessPolicy     $accessPolicy Who may act on a lead.
	 * @param QuoteLeadLines              $leadLines    Offers and copies the lead's lines.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CallerObjectReaderInterface $reader,
		private readonly ObjectOwnerAccessPolicy $accessPolicy,
		private readonly QuoteLeadLines $leadLines,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/quotes/{id}/lead-lines: whether the lead's products are on offer for this quote.
	 *
	 * @param string $id The quote.
	 *
	 * @return JSONResponse `{available, count}`, or 401/404.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	#[NoAdminRequired]
	public function offer(string $id): JSONResponse {
		$quote = $this->readable(id: $id);
		if ($quote instanceof JSONResponse) {
			return $quote;
		}

		try {
			return new JSONResponse($this->leadLines->offer(quoteId: $id, quote: $quote));
		} catch (RuntimeException $e) {
			return new JSONResponse(['available' => false, 'count' => 0, 'message' => $e->getMessage()]);
		}
	}//end offer()

	/**
	 * POST /api/quotes/{id}/lead-lines: copy the lead's products onto the quote.
	 *
	 * Refuses: no user (401), a quote or lead the caller may not read (404),
	 * a quote that is not a draft, has no lead products or already has lines (409),
	 * a register that is not set up (500).
	 *
	 * @param string $id The quote.
	 *
	 * @return JSONResponse `{lines}` copied, or the refusal.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-line-items-enterprise
	 */
	#[NoAdminRequired]
	public function copy(string $id): JSONResponse {
		$quote = $this->readable(id: $id);
		if ($quote instanceof JSONResponse) {
			return $quote;
		}

		try {
			return new JSONResponse(['lines' => $this->leadLines->copy(quoteId: $id, quote: $quote)], Http::STATUS_CREATED);
		} catch (QuoteRefusedException $e) {
			return new JSONResponse(['message' => $e->getMessage()], $e->getStatus());
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end copy()

	/**
	 * The quote when the caller may act on it and its lead, else the refusal.
	 *
	 * @param string $id The quote.
	 *
	 * @return array<string, mixed>|JSONResponse The quote, or 401/404.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QuoteLeadLines is the shared, pure quote-line mapper.
	 */
	private function readable(string $id): array|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$quote = $this->reader->read(id: $id, schemaKey: 'salesQuote_schema');
		if ($quote === null) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		$leadId = QuoteLeadLines::leadOf(quote: $quote);
		if ($leadId === '') {
			return $quote;
		}

		$lead = $this->reader->read(id: $leadId, schemaKey: 'lead_schema');
		if ($lead === null) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		$lead['id'] = ($lead['id'] ?? $leadId);
		if ($this->accessPolicy->mayAccess(uid: $user->getUID(), object: $lead, ownerField: 'assignee') === false) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		return $quote;
	}//end readable()
}//end class
