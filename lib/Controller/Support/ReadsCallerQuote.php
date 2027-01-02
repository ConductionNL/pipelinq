<?php

/**
 * Pipelinq ReadsCallerQuote.
 *
 * The quote a quote action names, read as the caller, or the refusal.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Shared prologue of the quote actions (new request, new version): a signed-in
 * caller, and a quote whose lead that caller may act on.
 *
 * The host controller has `$userSession` (IUserSession), `$reader`
 * (CallerObjectReaderInterface) and `$leadAccess` (QuoteLeadAccess).
 *
 * @property-read \OCP\IUserSession                                         $userSession
 * @property-read \OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface $reader
 * @property-read \OCA\Pipelinq\Service\Quote\QuoteLeadAccess               $leadAccess
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
trait ReadsCallerQuote {
	/**
	 * The quote, or the refusal: no user (401), a quote or lead the caller may
	 * not read (404). A quote without a lead is open to every user.
	 *
	 * @param string $id The quote.
	 *
	 * @return array<string, mixed>|JSONResponse The quote, or the refusal.
	 */
	private function requireCallerQuote(string $id): array|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		$quote = $this->reader->read(id: $id, schemaKey: 'salesQuote_schema');
		if ($quote === null || $this->leadAccess->mayUseLead(uid: $user->getUID(), quote: $quote) === false) {
			return new JSONResponse(['message' => 'Quote not found'], Http::STATUS_NOT_FOUND);
		}

		return $quote;
	}//end requireCallerQuote()
}//end trait
