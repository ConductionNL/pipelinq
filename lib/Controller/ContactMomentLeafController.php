<?php

/**
 * Pipelinq ContactMomentLeafController.
 *
 * The HTTP face of the `pipelinq-contact-moments` leaf. A host app renders the
 * panel and calls these two routes with its own object's uuid; it never reads
 * pipelinq's register itself and never learns which schema holds a contact
 * moment.
 *
 * The controller is a thin mapper: every decision, including the refusal for a
 * caller who may not read the host, is the provider's, and the status it
 * returns is passed through unchanged.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactMomentFilingServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ContactMomentLeafProviderInterface;
use OCA\Pipelinq\Util\ReadsTypedRequestParameters;
use OCA\Pipelinq\Controller\Support\ServiceResultResponse;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Routes for the contact moments leaf.
 *
 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
 */
class ContactMomentLeafController extends Controller {
	use ReadsTypedRequestParameters;
	use ServiceResultResponse;

	/**
	 * The request parameters create() reads: name => [type, default]. The
	 * host id is required.
	 *
	 * @var array<string, array{0: string, 1: string|null}>
	 */
	private const CREATE_PARAMETERS = [
		'hostId' => ['string', null],
		'title' => ['string', ''],
		'channel' => ['string', ''],
		'direction' => ['string', ''],
		'outcome' => ['?string', null],
		'summary' => ['?string', null],
		'occurredAt' => ['?string', null],
		'client' => ['?string', null],
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ContactMomentLeafProviderInterface $provider The leaf's data provider.
	 * @param ContactMomentFilingServiceInterface $filingService The two filing acts.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContactMomentLeafProviderInterface $provider,
		private readonly ContactMomentFilingServiceInterface $filingService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List the contact moments filed on a host object.
	 *
	 * Per-object authorisation lives in the provider, which refuses a caller
	 * who cannot read the host through OpenRegister's own RBAC. The route is
	 * `#[NoAdminRequired]` because every handler uses it, not only admins.
	 *
	 * @param string $hostId The host object's uuid.
	 * @param int $limit Page size.
	 * @param string $partyId The party whose indicators travel with the panel,
	 *   resolved live. Optional: a contact moment on a case need not name one.
	 *
	 * @return JSONResponse The rows, or the provider's refusal.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
	 *
	 * @no-admin-idor-exempt ContactMomentLeafProvider reads the host through OpenRegister with RBAC on and
	 *   answers 403 for a host the caller may not read.
	 */
	#[NoAdminRequired]
	public function index(
		string $hostId,
		int $limit = ContactMomentLeafProviderInterface::DEFAULT_LIMIT,
		string $partyId = '',
	): JSONResponse {
		$result = $this->provider->list(hostId: $hostId, limit: $limit, partyId: $partyId);

		return $this->respond(result: $result);
	}//end index()

	/**
	 * Append one contact moment to a host object.
	 *
	 * Request parameters: `hostId`, the host object's uuid (required);
	 * `title`, the subject; `channel`, the channel it ran over; `direction`,
	 * inbound, outbound or internal; and the optional `outcome`, `summary`,
	 * `occurredAt` (defaults to now) and `client`, the party it is with. All
	 * are strings.
	 *
	 * @return Response The created row, the provider's refusal, or a bare 400 when a parameter is missing or not a string.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-contact-moments-are-a-data-provider-leaf-with-append-req-cmd-003
	 *
	 * @no-admin-idor-exempt ContactMomentLeafProvider refuses (403) a host the caller may not read through
	 *   OpenRegister with RBAC on before it appends.
	 */
	#[NoAdminRequired]
	public function create(): Response {
		$payload = $this->typedRequestParameters(spec: self::CREATE_PARAMETERS);
		if ($payload === null) {
			return new Response(Http::STATUS_BAD_REQUEST);
		}

		$hostId = $payload['hostId'];
		unset($payload['hostId']);
		$result = $this->provider->create(
			hostId: $hostId,
			payload: array_map(static fn (?string $value): string => ($value ?? ''), $payload),
		);

		return $this->respond(result: $result);
	}//end create()

	/**
	 * File an existing contact moment onto one further case.
	 *
	 * An act, not a copy: it appends a reference and records who did it. The
	 * number of contact moments is unchanged by design, which is the whole
	 * point of the capability.
	 *
	 * @param string $momentId The contact moment's uuid.
	 * @param string $caseId The case to file it onto.
	 *
	 * @return JSONResponse The updated contact moment, or the refusal.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-filing-onto-a-further-case-is-an-act-not-a-copy-req-cms-004
	 *
	 * @no-admin-idor-exempt ContactMomentFilingService reads and saves the moment through OpenRegister as the
	 *   calling user with RBAC on, so a moment the caller may not read answers 404.
	 */
	#[NoAdminRequired]
	public function fileOnAlsoCase(string $momentId, string $caseId = ''): JSONResponse {
		return $this->respond(
			result: $this->filingService->fileOnAlsoCase(momentId: $momentId, caseId: $caseId)
		);
	}//end fileOnAlsoCase()

	/**
	 * Take a contact moment off one case.
	 *
	 * @param string $momentId The contact moment's uuid.
	 * @param string $caseId The case to take it off.
	 * @param string|null $newPrimary The next primary, required when the
	 *   primary itself is being removed.
	 *
	 * @return JSONResponse The updated contact moment, or the refusal.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#requirement-a-contact-moment-cannot-be-left-with-no-case-req-cms-006
	 *
	 * @no-admin-idor-exempt ContactMomentFilingService reads and saves the moment through OpenRegister as the
	 *   calling user with RBAC on, so a moment the caller may not read answers 404.
	 */
	#[NoAdminRequired]
	public function unfileFromCase(string $momentId, string $caseId, ?string $newPrimary = null): JSONResponse {
		return $this->respond(
			result: $this->filingService->unfileFromCase(momentId: $momentId, caseId: $caseId, newPrimary: $newPrimary)
		);
	}//end unfileFromCase()
}//end class
