<?php

/**
 * Pipelinq BrpController.
 *
 * REST endpoints for BRP lookup, mutation-webhook ingest, BSN validation, geheimhouding
 * reveal, and local opt-out registration.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BrpMutationWebhookListenerInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\HaalCentraalClientInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\BsnAudit\LookupAudit;
use OCA\Pipelinq\Service\BsnAudit\LookupReason;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\BsnAudit\LookupSubject;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\HaalCentraalException;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\LookupQuery;
use OCA\Pipelinq\Service\PersonLookup\LookupRun;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;

/**
 * Controller for the BRP-lookup REST surface.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregates the full BRP surface (validate,
 *   lookup, webhook ingest, geheimhouding reveal, opt-out) behind one cohesive controller.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-003
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-005
 */
class BrpController extends Controller {
	use InjectedObjectService;

	/**
	 * Default role-based access list (group IDs).
	 *
	 * Admin always has access via the IGroupManager::isAdmin() check.
	 *
	 * @var array<int,string>
	 */
	private const DEFAULT_ALLOWED_GROUPS = [
		'behandelaar-burgerzaken',
		'behandelaar-avg',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IUserSession $userSession Current user.
	 * @param ObjectOwnerAccessPolicy $accessPolicy Per-object owner access policy.
	 * @param IGroupManager $groupManager Group manager.
	 * @param IL10N $l10n i18n.
	 * @param IAppConfig $appConfig App config.
	 * @param BsnValidationService $validation 11-proef service.
	 * @param BrpCacheServiceInterface $cacheService BRP cache.
	 * @param HaalCentraalClientInterface $haalCentraal HaalCentraal client.
	 * @param BsnAuditServiceInterface $audit Audit service.
	 * @param OptOutServiceInterface $optOut Opt-out service.
	 * @param BrpMutationWebhookListenerInterface $webhookListener Webhook listener.
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Standard NC constructor injection; each
	 *   parameter is a distinct collaborator wired by the DI container.
	 */
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private ObjectOwnerAccessPolicy $accessPolicy,
		private IGroupManager $groupManager,
		private IL10N $l10n,
		private IAppConfig $appConfig,
		private BsnValidationService $validation,
		private BrpCacheServiceInterface $cacheService,
		private HaalCentraalClientInterface $haalCentraal,
		private BsnAuditServiceInterface $audit,
		private OptOutServiceInterface $optOut,
		private BrpMutationWebhookListenerInterface $webhookListener,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/brp/access — whether the session user may look a person up in the BRP.
	 *
	 * The same two checks POST /api/brp/lookup runs before it asks the BRP: the
	 * CRM privilege and membership of a group `brp.allowed_groups` allows (or
	 * admin). Nothing is looked up, so nothing is audited; the lookup endpoint
	 * keeps checking both on every call.
	 *
	 * @return JSONResponse JSON shape: { allowed: bool }.
	 *
	 * @spec openspec/changes/request-dialog-client-lookups/specs/request-management/spec.md#requirement-the-new-request-dialog-finds-the-client-or-looks-them-up
	 */
	#[NoAdminRequired]
	public function access(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$actor = $user->getUID();
		$allowed = $this->accessPolicy->isPrivileged(uid: $actor) === true
			&& $this->resolveActorRole(actor: $actor) !== null;

		return new JSONResponse(['allowed' => $allowed]);
	}//end access()

	/**
	 * POST /api/brp/lookup — execute a BRP lookup with doelbinding.
	 *
	 * Body params:
	 *   - bsn:           string (required, 9 digits, must pass 11-proef)
	 *   - verzoekreden:  string (required, non-empty)
	 *   - purposeBinding:   string (required, non-empty)
	 *   - grondslag:     string (required, non-empty)
	 *   - gekoppeldVerzoek: string (optional UUID)
	 *   - gekoppeldContact: string (optional UUID)
	 *   - vogScreening:  bool   (optional, default false)
	 *
	 * @return JSONResponse JSON shape: { persoon?, lookupVerzoek, responseInCache, errorMessage? }.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-01
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-02
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-003-03
	 *
	 */
	#[NoAdminRequired]
	public function lookup(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$actor = $user->getUID();

		// Resolving a BSN against the BRP is a CRM capability, not an
		// any-authenticated-user one: this guard decides whether this caller
		// may look anyone up at all, before the role check below.
		// Every refused lookup is audited (who, why, when), with the BSN hashed.
		// 1) Doelbinding presence (REQ-BSN-002-01) is checked right after it.
		$query = $this->lookupQuery();
		$refusal = $this->privilegeOrPurposeRefusal(actor: $actor, query: $query);
		if ($refusal !== null) {
			return $refusal;
		}

		// 2) Permission check (REQ-BSN-005-03).
		$actorRole = $this->resolveActorRole(actor: $actor);
		if ($actorRole === null) {
			return $this->refuseLookup(actor: $actor, query: $query);
		}

		// 3) BSN must pass 11-proef before any external call (defense-in-depth — the UI
		// already validates, but a direct REST caller could skip the UI).
		$refusal = $this->formalBsnRefusal(actor: $actor, query: $query);
		if ($refusal !== null) {
			return $refusal;
		}

		$requestedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$run = new LookupRun(query: $query, actorRole: $actorRole, requestedAt: $requestedAt, fetch: $this->fetchPerson(query: $query));
		return $this->completeLookup(actor: $actor, run: $run);
	}//end lookup()

	/**
	 * The audited 403 for a caller who may not use the BRP at all, or null.
	 *
	 * @param string      $actor The caller's uid.
	 * @param LookupQuery $query The lookup query.
	 *
	 * @return JSONResponse|null
	 */
	private function privilegeRefusal(string $actor, LookupQuery $query): JSONResponse|null {
		if ($this->accessPolicy->isPrivileged(uid: $actor) === false) {
			$this->auditRefusal(actor: $actor, query: $query, outcome: 'refused-unauthorised', responseCode: Http::STATUS_FORBIDDEN);
			return new JSONResponse(
				['error' => $this->l10n->t('Forbidden')],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end privilegeRefusal()

	/**
	 * The privilege refusal, else the doelbinding refusal, else null.
	 *
	 * @param string      $actor The caller's uid.
	 * @param LookupQuery $query The lookup query.
	 *
	 * @return JSONResponse|null
	 */
	private function privilegeOrPurposeRefusal(string $actor, LookupQuery $query): JSONResponse|null {
		return $this->privilegeRefusal(actor: $actor, query: $query) ?? $this->purposeRefusal(actor: $actor, query: $query);
	}//end privilegeOrPurposeRefusal()

	/**
	 * The audited 400 for a BSN that fails the 11-proef, or null when it passes.
	 *
	 * @param string      $actor The caller's uid.
	 * @param LookupQuery $query The lookup query.
	 *
	 * @return JSONResponse|null
	 */
	private function formalBsnRefusal(string $actor, LookupQuery $query): JSONResponse|null {
		$validation = $this->validation->validate($query->rawBsn);
		if ($validation['isFormalValid'] === false) {
			$this->auditRefusal(actor: $actor, query: $query, outcome: 'refused-invalid-bsn', responseCode: Http::STATUS_BAD_REQUEST);
			return $this->badLookupRequest(errorCode: 'invalid-bsn', message: $validation['errorMessage'] ?? $this->l10n->t('Ongeldig BSN.'));
		}

		return null;
	}//end formalBsnRefusal()

	/**
	 * The audited 400 for a lookup without doelbinding, or null when it has one.
	 *
	 * @param string      $actor The caller's uid.
	 * @param LookupQuery $query The lookup query.
	 *
	 * @return JSONResponse|null
	 */
	private function purposeRefusal(string $actor, LookupQuery $query): JSONResponse|null {
		if ($query->hasPurpose() === false) {
			$this->auditRefusal(actor: $actor, query: $query, outcome: 'refused-missing-purpose', responseCode: Http::STATUS_BAD_REQUEST);
			return $this->badLookupRequest(errorCode: 'doelbinding-missing', message: $this->l10n->t('Verzoekreden en doelbinding zijn verplicht.'));
		}

		return null;
	}//end purposeRefusal()

	/**
	 * Read the lookup from the request body.
	 *
	 * @return LookupQuery
	 */
	private function lookupQuery(): LookupQuery {
		$purposeBinding = trim((string)$this->request->getParam('purposeBinding', ''));
		$basis = trim((string)$this->request->getParam('basis', ''));
		if ($basis === '') {
			$basis = $purposeBinding;
		}

		$linkedRequest = (string)$this->request->getParam('linkedRequest', '');
		if ($linkedRequest === '') {
			$linkedRequest = null;
		}

		return new LookupQuery(
			rawBsn: (string)$this->request->getParam('bsn', ''),
			reason: new LookupReason(
				verzoekreden: trim((string)$this->request->getParam('verzoekreden', '')),
				purposeBinding: $purposeBinding,
				linkedRequest: $linkedRequest,
				vogScreening: (bool)$this->request->getParam('vogScreening', false),
			),
			basis: $basis,
			links: new LookupLinks(
				contactId: (string)$this->request->getParam('gekoppeldContact', ''),
				clientId: (string)$this->request->getParam('verifiedClient', ''),
				identityCheck: trim((string)$this->request->getParam('identityCheck', '')),
			),
		);
	}//end lookupQuery()

	/**
	 * Refuse a lookup by a user without a BRP role, and audit the refusal.
	 *
	 * @param string      $actor The session user.
	 * @param LookupQuery $query The lookup.
	 *
	 * @return JSONResponse
	 */
	private function refuseLookup(string $actor, LookupQuery $query): JSONResponse {
		$this->auditRefusal(actor: $actor, query: $query, outcome: 'refused-unauthorised', responseCode: Http::STATUS_FORBIDDEN);
		return new JSONResponse(
			[
				'errorCode' => 'unauthorized',
				'errorMessage' => $this->l10n->t('U bent niet bevoegd voor deze lookup.'),
			],
			Http::STATUS_FORBIDDEN
		);
	}//end refuseLookup()

	/**
	 * Write the audit record of a refused lookup.
	 *
	 * @param string      $actor        The session user.
	 * @param LookupQuery $query        The lookup.
	 * @param string      $outcome      Why the lookup was refused.
	 * @param int         $responseCode The status the caller is answered with.
	 *
	 * @return void
	 */
	private function auditRefusal(string $actor, LookupQuery $query, string $outcome, int $responseCode): void {
		$this->audit->recordLookup(
			actor: $actor,
			lookup: new LookupAudit(
				subject: new LookupSubject(rawBsn: $query->rawBsn),
				reason: $query->reason,
				result: new LookupResult(outcome: $outcome, action: 'brp-lookup-refused', responseCode: $responseCode),
			),
		);
	}//end auditRefusal()

	/**
	 * A 400 answer to a lookup.
	 *
	 * @param string $errorCode The error code.
	 * @param string $message   The translated message.
	 *
	 * @return JSONResponse
	 */
	private function badLookupRequest(string $errorCode, string $message): JSONResponse {
		return new JSONResponse(['errorCode' => $errorCode, 'errorMessage' => $message], Http::STATUS_BAD_REQUEST);
	}//end badLookupRequest()

	/**
	 * Persist, audit and answer an authorised lookup whose person was fetched.
	 *
	 * @param string    $actor The session user.
	 * @param LookupRun $run   The lookup.
	 *
	 * @return JSONResponse
	 */
	private function completeLookup(string $actor, LookupRun $run): JSONResponse {
		$query = $run->query;

		// 4) Persist the lookup verzoek (audit trail) and back-fill its id on a fresh person.
		$requestSaved = $this->saveLookupRequest(request: $this->lookupRequestRecord(actor: $actor, run: $run));
		$requestUuid = (string)($requestSaved['@self']['id'] ?? $requestSaved['id'] ?? '');
		$fetch = $this->backfillLookupRequest(fetch: $run->fetch, requestUuid: $requestUuid);

		// 5) Audit record (always).
		$this->audit->recordLookup(
			actor: $actor,
			lookup: new LookupAudit(
				subject: new LookupSubject(rawBsn: $query->rawBsn),
				reason: $query->reason,
				result: $fetch->result,
				actorRole: $run->actorRole,
			),
		);

		// 6) Stamp the contact (REQ-BSN-008) and the client whose identity was verified.
		$this->stampVerifiedLinks(run: $run);

		return $this->lookupResponse(fetch: $fetch, requestUuid: $requestUuid);
	}//end completeLookup()

	/**
	 * The person for a lookup: from the cache, else from the BRP.
	 *
	 * @param LookupQuery $query The lookup.
	 *
	 * @return PersonFetch
	 */
	private function fetchPerson(LookupQuery $query): PersonFetch {
		$cached = $this->cacheService->get($query->rawBsn);
		if ($cached !== null) {
			return new PersonFetch(person: $cached, result: new LookupResult(outcome: 'succeeded', responseCode: 200), fromCache: true, durationMs: null);
		}

		return $this->fetchRemotePerson(query: $query);
	}//end fetchPerson()

	/**
	 * Fetch a person from the BRP, store it in the cache and record its opt-out flag.
	 *
	 * A failure after the BRP answered keeps the correlation id and the
	 * duration, and no person: the lookup answers an error.
	 *
	 * @param LookupQuery $query The lookup.
	 *
	 * @return PersonFetch
	 */
	private function fetchRemotePerson(LookupQuery $query): PersonFetch {
		$fetch = new PersonFetch(person: null, result: new LookupResult(outcome: 'error', responseCode: 0), fromCache: false, durationMs: null);
		try {
			$remote = $this->haalCentraal->lookupPersoon($query->rawBsn, $query->reason->linkedRequest);
			if ($remote === null) {
				return new PersonFetch(person: null, result: new LookupResult(outcome: 'not-found', responseCode: 404), fromCache: false, durationMs: null);
			}

			$fetch  = $this->remoteMeta(remote: $remote);
			$person = $this->remotePerson(remote: $remote, query: $query);

			// The opt-out flag is written before the person is cached, so a failed
			// write leaves no cached person behind a lookup that answered an error.
			$this->optOut->recordFromBrpResponse(
				$query->rawBsn,
				(string)($person['indicationSecret'] ?? '0')
			);
			return $fetch->succeeded(person: $this->cacheService->set($person));
		} catch (HaalCentraalException $e) {
			$outcome = 'error';
			if ($e->getStatusCode() === 0) {
				$outcome = 'timeout';
			}

			return $fetch->withResult(result: new LookupResult(outcome: $outcome, responseCode: $e->getStatusCode(), correlationId: $e->getCorrelationId()));
		} catch (Throwable $e) {
			$this->logger->error(
				'Unexpected BRP lookup failure',
				['error' => $e->getMessage()]
			);
			return $fetch->withResult(result: new LookupResult(outcome: 'error', responseCode: 500, correlationId: $fetch->result->correlationId));
		}//end try
	}//end fetchRemotePerson()

	/**
	 * The meta fields of a BRP answer, before its person is stored.
	 *
	 * @param array<string, mixed> $remote The BRP answer with its `_` meta keys.
	 *
	 * @return PersonFetch
	 */
	private function remoteMeta(array $remote): PersonFetch {
		return new PersonFetch(
			person: null,
			result: new LookupResult(
				outcome: 'error',
				responseCode: (int)($remote['_responseStatus'] ?? 200),
				correlationId: ($remote['_correlationId'] ?? null),
			),
			fromCache: false,
			durationMs: ($remote['_responseDurationMs'] ?? null),
		);
	}//end remoteMeta()

	/**
	 * A BRP answer as a person to cache: meta keys removed, BSN hashed, links set.
	 *
	 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
	 * @param array<string, mixed> $remote The BRP answer.
	 * @param LookupQuery          $query  The lookup.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash() is a pure static hashing utility.
	 */
	private function remotePerson(array $remote, LookupQuery $query): array {
		unset($remote['_correlationId'], $remote['_responseDurationMs'], $remote['_responseStatus']);

		$remote['bsnHash'] = BsnValidationService::hash($query->rawBsn);
		// `lookupRequestId` is back-filled once the lookup verzoek is saved,
		// and `gekoppeldContact` is set only when the lookup names a contact:
		// both are uuids, so an empty string would make the cache write fail.
		unset($remote['lookupRequestId'], $remote['gekoppeldContact']);
		if ($query->links->contactId !== '') {
			$remote['gekoppeldContact'] = $query->links->contactId;
		}

		return $remote;
	}//end remotePerson()

	/**
	 * The brpLookupVerzoek record of a lookup, without null fields.
	 *
	 * @param string    $actor The session user who looked up.
	 * @param LookupRun $run   The lookup.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash() is a pure static hashing utility.
	 */
	private function lookupRequestRecord(string $actor, LookupRun $run): array {
		$fetch = $run->fetch;
		$contactId = null;
		if ($run->query->links->contactId !== '') {
			$contactId = $run->query->links->contactId;
		}

		$record = [
			'bsnHash' => BsnValidationService::hash($run->query->rawBsn),
			'verzoekreden' => $run->query->reason->verzoekreden,
			'purposeBinding' => $run->query->reason->purposeBinding,
			'basis' => $run->query->basis,
			'requestedBy' => $actor,
			'requestedOnBehalfOf' => $run->actorRole,
			'requestMoment' => $run->requestedAt->format(DATE_ATOM),
			'linkedRequest' => $run->query->reason->linkedRequest,
			'gekoppeldContact' => $contactId,
			'responseStatus' => $fetch->result->outcome,
			'responseMoment' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
			'responseDurationMs' => $fetch->durationMs,
			'haalcentraalCorrelationId' => $fetch->result->correlationId,
			'responseContainsSecrecy' => $fetch->isSecret(),
			'responseInCache' => $fetch->fromCache,
			'cacheExpiresOn' => ($fetch->person['retentionTo'] ?? null),
		];
		return array_filter($record, static fn ($v) => $v !== null);
	}//end lookupRequestRecord()

	/**
	 * Store the saved verzoek's id on a person fetched from the BRP.
	 *
	 * @param PersonFetch $fetch       The fetch.
	 * @param string      $requestUuid The saved verzoek's id, or ''.
	 *
	 * @return PersonFetch The fetch with the back-filled person.
	 */
	private function backfillLookupRequest(PersonFetch $fetch, string $requestUuid): PersonFetch {
		if ($fetch->person === null || $fetch->fromCache === true || $requestUuid === '') {
			return $fetch;
		}

		$person = $fetch->person;
		$person['lookupRequestId'] = $requestUuid;
		$this->saveBrpPerson(person: $person);
		return $fetch->withPerson(person: $person);
	}//end backfillLookupRequest()

	/**
	 * Stamp the linked contact and client of a lookup that found a person.
	 *
	 * @param LookupRun $run The lookup.
	 *
	 * @return void
	 */
	private function stampVerifiedLinks(LookupRun $run): void {
		if ($run->fetch->person === null || $run->fetch->result->outcome !== 'succeeded') {
			return;
		}

		$links = $run->query->links;
		if ($links->contactId !== '') {
			$this->stampContactWithVerifiedBsn(contactId: $links->contactId, fetch: $run->fetch);
		}

		if ($links->clientId !== '') {
			$this->stampClientIdentity(links: $links, verifiedAt: $run->requestedAt);
		}
	}//end stampVerifiedLinks()

	/**
	 * The answer to a lookup; never echoes the BSN.
	 *
	 * @param PersonFetch $fetch       The fetch.
	 * @param string      $requestUuid The saved verzoek's id, or ''.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/specs/brp-lookup/spec.md#scenario-without-integriq-a-lookup-fails-and-says-why
	 */
	private function lookupResponse(PersonFetch $fetch, string $requestUuid): JSONResponse {
		$outcome = $fetch->result->outcome;
		if ($outcome === 'not-found') {
			return new JSONResponse(
				[
					'errorCode' => 'not-found',
					'errorMessage' => $this->l10n->t('BSN niet aangetroffen in BRP — controleer invoer.'),
					'responseInCache' => false,
					'lookupRequestId' => $requestUuid,
				],
				Http::STATUS_NOT_FOUND
			);
		}

		if ($outcome === 'error' || $outcome === 'timeout') {
			// Without a working integriq source the message names integriq
			// (brp-monitor-moves-to-integriq); otherwise the BRP is down.
			$message = $this->l10n->t('BRP momenteel niet bereikbaar — probeer over enkele minuten opnieuw.');
			if ($fetch->result->responseCode === HaalCentraalClientInterface::NO_SOURCE_STATUS) {
				$message = $this->l10n->t('BRP lookups go through integriq. Ask your administrator to set up the BRP connection there.');
			}

			return new JSONResponse(
				[
					'errorCode' => 'brp-unavailable',
					'errorMessage' => $message,
					'responseInCache' => false,
					'lookupRequestId' => $requestUuid,
				],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		$person = $fetch->person;
		unset($person['bsn']);
		return new JSONResponse(
			[
				'persoon' => $person,
				'responseInCache' => $fetch->fromCache,
				'lookupRequestId' => $requestUuid,
			],
			Http::STATUS_OK
		);
	}//end lookupResponse()

	/**
	 * POST /api/brp/contact/{id}/reveal-address — reveal a geheimhouding adres
	 * with an extra audit entry.
	 *
	 * @param string $id Contact UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-01
	 */
	#[NoAdminRequired]
	public function revealAddress(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$actor = $user->getUID();
		$refusal = $this->roleRefusal(actor: $actor);
		if ($refusal !== null) {
			return $refusal;
		}

		// The actual address surfacing happens on the frontend (it already has the persoon
		// payload from the lookup). This endpoint only writes the audit entry.
		$person = $this->findLatestPersonForContact(contactId: $id);
		if ($person === null) {
			return new JSONResponse(
				[
					'errorCode' => 'not-found',
					'errorMessage' => $this->l10n->t('Geen BRP-persoon gekoppeld aan dit contact.'),
				],
				Http::STATUS_NOT_FOUND
			);
		}

		// The raw BSN is not reconstructible here, but the persoon in hand carries
		// its own hash — so pass THAT, rather than letting the service hash ''.
		// It used to hash the empty string, which stamped every geheimhouding
		// reveal with the same sha256("") and produced an audit trail that named
		// no data subject at all.
		$auditId = $this->recordAddressReveal(actor: $actor, person: $person);

		// 🔴 NO AUDIT RECORD, NO REVEAL.
		//
		// recordLookup() answers '' when the write failed, and that return used
		// to be discarded — so a reveal whose audit record never landed still
		// answered 200 with the withheld residence. An unlogged disclosure of a
		// geheimhouding address is the exact thing the audit trail exists to
		// make impossible, so this fails closed: the caller is told the
		// disclosure could not be recorded, and gets no address.
		if ($auditId === '') {
			return $this->revealNotRecorded();
		}

		return new JSONResponse(
			[
				'residence' => $person['residence'] ?? null,
			],
			Http::STATUS_OK
		);
	}//end revealAddress()

	/**
	 * Write the audit entry for a geheimhouding address reveal.
	 *
	 * @param string              $actor  The caller's uid.
	 * @param array<string,mixed> $person The BRP person linked to the contact.
	 *
	 * @return string The audit id, '' when the write failed.
	 */
	private function recordAddressReveal(string $actor, array $person): string {
		return $this->audit->recordLookup(
			actor: $actor,
			lookup: new LookupAudit(
				subject: new LookupSubject(rawBsn: '', bsnHash: (string)($person['bsnHash'] ?? '')),
				reason: new LookupReason(
					verzoekreden: 'Adres onthuld op behandelaarsverantwoording',
					purposeBinding: 'Wet BRP art. 3.3 (uitzondering geheimhouding)',
					linkedRequest: null,
					vogScreening: false,
				),
				result: new LookupResult(outcome: 'address-revealed', action: 'brp-address-revealed', responseCode: 200),
				actorRole: $this->resolveActorRole(actor: $actor),
			),
		);
	}//end recordAddressReveal()

	/**
	 * The 500 for an address reveal whose audit record could not be written.
	 *
	 * @return JSONResponse
	 */
	private function revealNotRecorded(): JSONResponse {
		return new JSONResponse(
			[
				'error' => $this->l10n->t('Address reveal could not be recorded'),
				'errorMessage' => $this->l10n->t(
					'De onthulling kon niet worden vastgelegd in het BSN-auditlogboek. '
					. 'Het adres is daarom niet getoond.'
				),
			],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end revealNotRecorded()

	/**
	 * POST /api/brp/opt-out — manually register a local opt-out flag.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-02
	 */
	#[NoAdminRequired]
	public function optOutCreate(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$actor = $user->getUID();
		$refusal = $this->roleRefusal(actor: $actor);
		if ($refusal !== null) {
			return $refusal;
		}

		$rawBsn = (string)$this->request->getParam('bsn', '');
		$note = $this->request->getParam('note');
		$validation = $this->validation->validate($rawBsn);
		if ($validation['isFormalValid'] === false) {
			return $this->invalidBsnResponse(validation: $validation);
		}

		return $this->recordOptOut(rawBsn: $rawBsn, actor: $actor, note: $note);
	}//end optOutCreate()

	/**
	 * The 403 for a caller without a BRP role, or null when they have one.
	 *
	 * @param string $actor The caller's uid.
	 *
	 * @return JSONResponse|null
	 */
	private function roleRefusal(string $actor): JSONResponse|null {
		if ($this->resolveActorRole(actor: $actor) === null) {
			return new JSONResponse(
				[
					'errorCode' => 'unauthorized',
					'errorMessage' => $this->l10n->t('U bent niet bevoegd voor deze actie.'),
				],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end roleRefusal()

	/**
	 * The 400 for a BSN that fails the 11-proef.
	 *
	 * @param array<string,mixed> $validation The validation result.
	 *
	 * @return JSONResponse
	 */
	private function invalidBsnResponse(array $validation): JSONResponse {
		return new JSONResponse(
			[
				'errorCode' => 'invalid-bsn',
				'errorMessage' => $validation['errorMessage'] ?? $this->l10n->t('Ongeldig BSN.'),
			],
			Http::STATUS_BAD_REQUEST
		);
	}//end invalidBsnResponse()

	/**
	 * Record a local opt-out and answer 201, or 500 when it was not recorded.
	 *
	 * @param string $rawBsn The validated BSN.
	 * @param string $actor  The caller's uid.
	 * @param mixed  $note   The optional note parameter.
	 *
	 * @return JSONResponse
	 */
	private function recordOptOut(
		#[SensitiveParameter]
		string $rawBsn,
		string $actor,
		mixed $note,
	): JSONResponse {
		$noteValue = null;
		if (is_string($note) === true) {
			$noteValue = $note;
		}

		$recorded = $this->optOut->recordLocalOptOut($rawBsn, $actor, $noteValue);
		if ($recorded === false) {
			return new JSONResponse(['errorCode' => 'internal'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['result' => 'ok'], Http::STATUS_CREATED);
	}//end recordOptOut()

	/**
	 * POST /api/brp/mutations — external HaalCentraal mutation webhook.
	 *
	 * Public (no NC session) — but HMAC-SHA256-verified inside the listener.
	 *
	 * The rate limit is a volume ceiling only: the sender authenticates by its
	 * own credential, and refusing a citizen-record mutation because of a rate
	 * limit would leave this app's data silently stale.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-03
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function mutationWebhook(): JSONResponse {
		$rawBody = (string)file_get_contents('php://input');
		$signature = (string)$this->request->getHeader('X-Signature');
		if ($signature === '') {
			$signature = (string)$this->request->getHeader('x-signature');
		}

		// 🔴 A REJECTED DELIVERY MUST NOT BE ACKNOWLEDGED WITH 200.
		//
		// This answered 200 for every outcome, including `forbidden` (the HMAC
		// did not verify) and `bad-request` (the body was malformed), on the
		// stated grounds that "HaalCentraal expects to ack the delivery
		// regardless of inner outcome". A 200 IS the acknowledgement: it tells
		// the sender the mutation was taken. A rejected delivery was therefore
		// indistinguishable from an accepted one at the only layer the sender
		// can see, and a genuine misconfiguration -- a wrong shared secret --
		// would look like a working integration forever while every mutation
		// was dropped.
		//
		// The structured `result` field stays, so a client that reads the body
		// loses nothing; the status now agrees with it. A bad signature is 403
		// and a malformed body is 400, which are the two things the sender can
		// actually act on.
		$outcome = $this->webhookListener->handle($rawBody, $signature);

		$status = Http::STATUS_OK;
		if ($outcome['result'] === BrpMutationWebhookListenerInterface::RESULT_FORBIDDEN) {
			$status = Http::STATUS_FORBIDDEN;
		}

		if ($outcome['result'] === BrpMutationWebhookListenerInterface::RESULT_BAD_REQUEST) {
			$status = Http::STATUS_BAD_REQUEST;
		}

		return new JSONResponse(
			[
				'result' => $outcome['result'],
				'invalidated' => $outcome['invalidated'],
			],
			$status
		);
	}//end mutationWebhook()

	/**
	 * Determine the actor's role for BRP lookups.
	 *
	 * Admins are always authorised. Other users must be a member of an allowed group
	 * (configurable via `brp.allowed_groups` app-config).
	 *
	 * @param string $actor User UID.
	 *
	 * @return string|null Role label or null when unauthorised.
	 */
	private function resolveActorRole(string $actor): ?string {
		if ($this->groupManager->isAdmin($actor) === true) {
			return 'beheerder';
		}

		$allowed = $this->allowedLookupGroups();

		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $this->firstMemberGroup(user: $user, groupIds: $allowed);
	}//end resolveActorRol()

	/**
	 * The groups whose members may use the BRP: `brp.allowed_groups` when it
	 * is set, otherwise the default groups.
	 *
	 * @return array<int|string, string>
	 */
	private function allowedLookupGroups(): array {
		$configured = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'brp.allowed_groups',
			''
		);
		if ($configured === '') {
			return self::DEFAULT_ALLOWED_GROUPS;
		}

		return array_filter(array_map('trim', explode(',', $configured)));
	}//end allowedLookupGroups()

	/**
	 * The first of the groups that exists and has the user as a member.
	 *
	 * @param \OCP\IUser               $user     The session user.
	 * @param array<int|string, string> $groupIds The allowed groups, in order.
	 *
	 * @return string|null The group id, or null when the user is in none.
	 */
	private function firstMemberGroup(\OCP\IUser $user, array $groupIds): ?string {
		foreach ($groupIds as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group !== null && $group->inGroup($user) === true) {
				return $groupId;
			}
		}

		return null;
	}//end firstMemberGroup()

	/**
	 * Persist a brpLookupVerzoek record.
	 *
	 * @param array<string,mixed> $request The lookup-verzoek payload to persist.
	 *
	 * @return array<string,mixed>
	 */
	private function saveLookupRequest(array $request): array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpLookupVerzoek_schema', '');
		if ($register === '' || $schema === '') {
			return $request;
		}

		try {
			$saved = $this->getObjectService()->saveObject(
				object: $request,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
			return $this->savedOrFallback(saved: $saved, fallback: $request);
		} catch (Throwable $e) {
			$this->logger->error('lookupVerzoek save failed', ['error' => $e->getMessage()]);
			return $request;
		}
	}//end saveLookupVerzoek()

	/**
	 * Persist a brpPersoon record.
	 *
	 * @param array<string,mixed> $person The BRP-persoon payload to persist.
	 *
	 * @return array<string,mixed>
	 */
	private function saveBrpPerson(array $person): array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		$uuidRef = $this->uuidRefOf(person: $person);
		if ($register === '' || $schema === '') {
			return $person;
		}

		try {
			$saved = $this->getObjectService()->saveObject(
				object: $person,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuidRef
				)
			);
			return $this->savedOrFallback(saved: $saved, fallback: $person);
		} catch (Throwable $e) {
			$this->logger->error('brpPersoon save failed', ['error' => $e->getMessage()]);
			return $person;
		}//end try
	}//end saveBrpPersoon()

	/**
	 * The person's own id to save it under, or null for a new person.
	 *
	 * @param array<string,mixed> $person The BRP-persoon payload.
	 *
	 * @return string|null
	 */
	private function uuidRefOf(array $person): string|null {
		$uuid = (string)($person['@self']['id'] ?? $person['id'] ?? '');

		$uuidRef = null;
		if ($uuid !== '') {
			$uuidRef = $uuid;
		}

		return $uuidRef;
	}//end uuidRefOf()

	/**
	 * An object-service answer as an array, or the fallback when it has no array shape.
	 *
	 * @param mixed               $saved    The object service's return value.
	 * @param array<string,mixed> $fallback The array returned otherwise.
	 *
	 * @return array<string,mixed>
	 */
	private function savedOrFallback(mixed $saved, array $fallback): array {
		if (is_array($saved) === true) {
			return $saved;
		}

		if (method_exists($saved, 'jsonSerialize') === true) {
			return (array)$saved->jsonSerialize();
		}

		return $fallback;
	}//end savedOrFallback()

	/**
	 * Record on a client that its identity was verified in the BRP: when, via
	 * what, and what the employee checked with the customer.
	 *
	 * @param LookupLinks       $links      The client UUID and what the employee checked ('' keeps the earlier one).
	 * @param DateTimeImmutable $verifiedAt When the lookup ran.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/brp-lookup/spec.md#requirement-a-brp-lookup-can-verify-a-clients-identity
	 */
	private function stampClientIdentity(LookupLinks $links, DateTimeImmutable $verifiedAt): void {
		$clientId = $links->clientId;
		$identityCheck = $links->identityCheck;
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			return;
		}

		try {
			$existing = $this->getObjectService()->find(id: $clientId, options: new ObjectFindOptions(register: $register, schema: $schema));
			$client = $this->clientAsArray(existing: $existing);

			if ($client === []) {
				return;
			}

			$client = $this->withIdentityStamp(client: $client, verifiedAt: $verifiedAt, identityCheck: $identityCheck);

			$this->getObjectService()->saveObject(
				object: $client,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $clientId)
			);
		} catch (Throwable $e) {
			$this->logger->error('client identity stamp failed', ['clientId' => $clientId, 'error' => $e->getMessage()]);
		}//end try
	}//end stampClientIdentity()

	/**
	 * A found client as an array ([] when it has no array shape).
	 *
	 * @param mixed $existing The object service's return value.
	 *
	 * @return array<string,mixed>
	 */
	private function clientAsArray(mixed $existing): array {
		$client = [];
		if (is_array($existing) === true) {
			$client = $existing;
		} else if (is_object($existing) === true && method_exists($existing, 'jsonSerialize') === true) {
			$client = (array)$existing->jsonSerialize();
		}

		return $client;
	}//end clientAsArray()

	/**
	 * Set the BRP identity-verification fields on a client.
	 *
	 * @param array<string,mixed> $client        The client.
	 * @param DateTimeImmutable   $verifiedAt    When the lookup ran.
	 * @param string              $identityCheck What the employee checked ('' keeps the earlier one).
	 *
	 * @return array<string,mixed>
	 */
	private function withIdentityStamp(array $client, DateTimeImmutable $verifiedAt, string $identityCheck): array {
		$client['identityVerifiedAt'] = $verifiedAt->format(DATE_ATOM);
		$client['identityVerifiedVia'] = 'BRP';
		if ($identityCheck !== '') {
			$client['identityCheck'] = $identityCheck;
		}

		return $client;
	}//end withIdentityStamp()

	/**
	 * Stamp the Pipelinq contact with verifiedBSN/brpPersoonId/geheimhouding.
	 *
	 * @param string      $contactId Contact UUID.
	 * @param PersonFetch $fetch     The fetch whose person is stamped on the contact.
	 *
	 * @return void
	 */
	private function stampContactWithVerifiedBsn(string $contactId, PersonFetch $fetch): void {
		$brpPersonId = (string)($fetch->person['@self']['id'] ?? $fetch->person['id'] ?? '');
		$secrecy = $fetch->isSecret();
		if ($contactId === '' || $brpPersonId === '') {
			return;
		}

		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		if ($register === '' || $schema === '') {
			return;
		}

		$this->stampContact(
			target: ['id' => $contactId, 'register' => $register, 'schema' => $schema],
			stamp: ['verifiedBSN' => true, 'brpPersonId' => $brpPersonId, 'secrecy' => $secrecy]
		);
	}//end stampContactWithVerifiedBsn()

	/**
	 * Mark a stored contact BSN-verified and link its BRP person.
	 *
	 * @param array<string,string> $target Keys: id (the contact UUID), register, schema.
	 * @param array<string,mixed>  $stamp  Keys: verifiedBSN, brpPersonId and secrecy (the geheimhouding flag).
	 *
	 * @return void
	 */
	private function stampContact(array $target, array $stamp): void {
		try {
			$existing = $this->getObjectService()->find(
				id: $target['id'],
				options: new ObjectFindOptions(register: $target['register'], schema: $target['schema'])
			);
			$existingArr = $this->savedOrFallback(saved: $existing, fallback: []);

			if (empty($existingArr) === true) {
				return;
			}

			$this->getObjectService()->saveObject(
				object: array_replace($existingArr, $stamp),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
					uuid: $target['id']
				)
			);
		} catch (Throwable $e) {
			$this->logger->error('contact stamp with verifiedBSN failed', ['contactId' => $target['id'], 'error' => $e->getMessage()]);
		}//end try
	}//end stampContact()

	/**
	 * Find the most recent BrpPersoon linked to a contact (or null).
	 *
	 * @param string $contactId Contact UUID.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findLatestPersonForContact(string $contactId): ?array {
		$filters = $this->linkedPersonFilters(contactId: $contactId);
		if ($filters === null) {
			return null;
		}

		try {
			return $this->latestFetched(results: $this->getObjectService()->findAll(config: ['filters' => $filters]));
		} catch (Throwable $e) {
			$this->logger->error('findLatestPersoonForContact failed', ['error' => $e->getMessage()]);
			return null;
		}//end try
	}//end findLatestPersoonForContact()

	/**
	 * The filters for the BrpPersoon objects linked to a contact; null when
	 * the register or schema is unconfigured.
	 *
	 * @param string $contactId Contact UUID.
	 *
	 * @return array<string, string>|null
	 */
	private function linkedPersonFilters(string $contactId): ?array {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'brpPersoon_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [
			'gekoppeldContact' => $contactId,
			'register' => $register,
			'schema' => $schema,
		];
	}//end linkedPersonFilters()

	/**
	 * The person with the latest `fetchedOn`; the first one wins a tie.
	 *
	 * @param mixed $results The stored BrpPersoon objects.
	 *
	 * @return array<string, mixed>|null
	 */
	private function latestFetched(mixed $results): ?array {
		$latest = null;
		foreach (($results ?? []) as $object) {
			$arr = $this->personRow(object: $object);
			if ($latest === null || (string)($arr['fetchedOn'] ?? '') > (string)($latest['fetchedOn'] ?? '')) {
				$latest = $arr;
			}
		}

		return $latest;
	}//end latestFetched()

	/**
	 * A stored person as an array: as is, serialised, or empty.
	 *
	 * @param mixed $object A stored BrpPersoon.
	 *
	 * @return array<string, mixed>
	 */
	private function personRow(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return [];
	}//end personRow()
}//end class
