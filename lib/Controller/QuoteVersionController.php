<?php

/**
 * Pipelinq QuoteVersionController
 *
 * POST /api/quotes/{id}/versions: the next version of a quote.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteNewVersion;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use RuntimeException;

/**
 * A new version of a quote ("Nieuwe versie" on the quote page).
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */
class QuoteVersionController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request      The request.
	 * @param IUserSession                $userSession  The acting user.
	 * @param CallerObjectReaderInterface $reader       Reads the quote and lead as the caller.
	 * @param ObjectOwnerAccessPolicy     $accessPolicy Who may act on a lead.
	 * @param QuoteNewVersion             $versions     Makes the new version.
	 * @param IURLGenerator               $urls         Builds the new version's page address.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CallerObjectReaderInterface $reader,
		private readonly ObjectOwnerAccessPolicy $accessPolicy,
		private readonly QuoteNewVersion $versions,
		private readonly IURLGenerator $urls,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/quotes/{id}/versions: make the next version of a sent, accepted, rejected or expired quote.
	 *
	 * Refuses: no user (401), a quote or lead the caller may not read (404),
	 * a draft (409: edit it instead), a register that is not set up (500).
	 *
	 * @param string $id The quote.
	 *
	 * @return JSONResponse `{id, number, version, lines, url}` of the new draft, or the refusal.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QuoteNewVersion holds the pure new-version rules.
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

		if (QuoteNewVersion::allowed(quote: $quote) === false) {
			return new JSONResponse(['message' => 'A draft quote is edited, not versioned.'], Http::STATUS_CONFLICT);
		}

		try {
			$made = $this->versions->create(quoteId: $id, quote: $quote);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$made['url'] = $this->urls->linkToRoute('pipelinq.dashboard.page', ['path' => 'quotes/'.$made['id']]);
		return new JSONResponse($made, Http::STATUS_CREATED);
	}//end create()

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
