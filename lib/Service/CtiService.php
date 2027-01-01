<?php

/**
 * Pipelinq CtiService.
 *
 * Core orchestration service for the CTI screen-pop and click-to-dial adapter.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\BackgroundJob\CallTranscriptionJob;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CtiServiceInterface;
use OCA\Pipelinq\Service\CallReview\CallTranscriptionService;
use OCA\Pipelinq\Service\Cti\AdapterRegistry;
use OCA\Pipelinq\Service\Cti\CallAgent;
use OCA\Pipelinq\Service\Cti\CallCompletion;
use OCA\Pipelinq\Service\Cti\CallRecording;
use OCA\Pipelinq\Service\Cti\CtiAdapterInterface;
use OCA\Pipelinq\Service\Cti\CtiWebhookDelivery;
use OCA\Pipelinq\Service\Cti\EventLogPurge;
use OCA\Pipelinq\Service\Cti\EventLogQuery;
use OCA\Pipelinq\Service\Cti\PendingCall;
use OCA\Pipelinq\Service\Cti\Result\CtiCallResult;
use OCA\Pipelinq\Service\Cti\ScreenPopRecord;
use OCA\Pipelinq\Service\Cti\Result\CtiWebhookResult;
use OCA\Pipelinq\Service\Cti\Result\OriginateResult;
use OCA\Pipelinq\Service\Cti\Result\ScreenPopResult;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Core CTI orchestration service.
 *
 * Routes inbound webhook events through the registered adapter, logs them to
 * `ctiEventLog`, creates/updates contactmoment records, drives the screen-pop
 * lookup and originates outbound calls.
 *
 * Since unify-ticket-supertype a contactmoment is a `ticket` carrying
 * `ticketType: contactmoment`; every contactmoment read/write here goes through
 * {@see TicketService}. The CTI-owned schemas (`ctiEventLog`,
 * `ctiAdapterConfig`, `ctiAgentPresence`) are unaffected and keep their own
 * app-config keys.
 *
 * All public mutating methods log to the event log; all OR writes use
 * `saveObject` (per Hydra OR ObjectService API).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Central orchestrator that wires
 *  contact matching, disposition, adapter framework and OR persistence together.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Cohesive CTI orchestrator; splitting would fragment a single responsibility.
 * @SuppressWarnings(PHPMD.TooManyMethods)           Each method maps to one CTI event/operation; grouping keeps the flow readable.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Public surface mirrors the CTI controller/webhook operations it backs.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregate of many small guard-clause methods; no single hotspot.
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
 */
class CtiService implements CtiServiceInterface {
	use ResolvesRegister;
	use PayloadToArray;

	/**
	 * Container id of OpenRegister's object service.
	 */
	private const OBJECT_SERVICE_ID = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container for OR lookups.
	 * @param IAppConfig $appConfig The app config.
	 * @param AdapterRegistry $adapterRegistry Adapter registry.
	 * @param PhoneNormaliser $phoneNormaliser Phone normaliser.
	 * @param CtiContactMatcher $contactMatcher Contact matcher.
	 * @param CtiDispositionService $dispositionService Disposition service.
	 * @param TicketService $ticketService Unified ticket resolver.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private AdapterRegistry $adapterRegistry,
		private PhoneNormaliser $phoneNormaliser,
		private CtiContactMatcher $contactMatcher,
		private CtiDispositionService $dispositionService,
		private TicketService $ticketService,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an inbound webhook payload.
	 *
	 * Persists the raw payload to the event log, then dispatches based on the
	 * normalised event type:
	 *   - ringing/answered → create/update a pending contactmoment
	 *   - ended            → write call duration and recording fields
	 *   - presence         → update ctiAgentPresence
	 *
	 * @param string $platform Platform identifier.
	 * @param array<string,mixed> $payload Decoded webhook body.
	 * @param string|null $rawBody Raw body (for signature recheck).
	 * @param string|null $signature Signature header from the request.
	 *
	 * @return array{logged: bool, valid: bool, interactionId: string|null}
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	#[\Override]
	public function handleWebhook(
		string $platform,
		array $payload,
		?string $rawBody = null,
		?string $signature = null,
	): array {
		$adapter = $this->adapterRegistry->get($platform);

		// 🔴 ALWAYS VERIFY, INCLUDING WHEN NO SIGNATURE ARRIVED.
		//
		// This used to start at `$valid = true` and verify only `if ($signature
		// !== null)`, so a delivery carrying no signature header at all was
		// treated as verified and dispatched. The route is #[PublicPage] and
		// #[NoCSRFRequired], which made that an UNAUTHENTICATED WRITE PRIMITIVE:
		// an anonymous POST wrote a contactmoment.
		//
		// A missing signature is not a delivery to trust, it is the one to
		// trust least. Every adapter already answers false for an empty
		// signature or an unconfigured secret, so passing '' through is the
		// correct fail-closed call rather than a special case here.
		//
		// OPERATIONAL NOTE: an instance that has a CTI webhook wired but no
		// `cti_*_webhook_secret` configured accepted unsigned deliveries before
		// and now rejects them with 422. That is the point of the change, and
		// the fix for such an instance is to configure the secret the adapter
		// already reads.
		$valid = $adapter->verifyWebhookSignature($this->signedBody(payload: $payload, rawBody: $rawBody), ($signature ?? ''));

		// 🔴 A MALFORMED BODY IS THE EXPECTED CASE ON A PUBLIC ROUTE.
		//
		// This call sat outside any try/catch, and the controller caught only
		// RuntimeException, so an adapter that could not parse the payload
		// (JsonException, TypeError, anything) escaped as an unhandled 500 on a
		// #[PublicPage] endpoint -- a stack trace's worth of signal to an
		// anonymous caller, and a 5xx that tells the platform to redeliver a
		// body that will never parse.
		//
		// Wrapped as InvalidArgumentException so the controller can answer 400:
		// the delivery is the caller's problem, not the server's.
		$event = $this->parseWebhook(adapter: $adapter, delivery: new CtiWebhookDelivery(platform: $platform, payload: $payload));

		return $this->recordWebhook(event: $event, verdict: ['platform' => $platform, 'signatureValid' => $valid]);
	}//end handleWebhook()

	/**
	 * Dispatch a parsed webhook event when its signature was valid, then log
	 * it, as the pipelinq system account when no one is signed in.
	 *
	 * The webhook route is a public page, so the platform's delivery arrives
	 * without a session user, and OpenRegister refused the contact moment and
	 * the event log line to 'Anonymous'. The `ticket` and event log schemas
	 * grant create to `user:pipelinq-system`, the account a public intake
	 * writes as (WebFormIntakeService); the signature is checked before
	 * anything is written.
	 *
	 * @param CtiWebhookResult                              $event   Normalised event.
	 * @param array{platform: string, signatureValid: bool} $verdict The platform and whether the signature was valid.
	 *
	 * @return array{logged: bool, valid: bool, interactionId: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-3.2
	 */
	private function recordWebhook(CtiWebhookResult $event, array $verdict): array {
		$record = fn (): array => $this->recordWebhookAsCaller(event: $event, verdict: $verdict);
		$account = $this->systemAccount();
		if ($account === null) {
			return $record();
		}

		return $account->runAsCurrentOrSystem($record);
	}//end recordWebhook()

	/**
	 * Whether OpenRegister's object service is registered in the container.
	 *
	 * @return bool
	 *
	 * @spec exclude shared plumbing of the CTI adapter; it only guards the OpenRegister lookup
	 */
	private function isOpenRegisterAvailable(): bool {
		return $this->container->has(self::OBJECT_SERVICE_ID);
	}//end isOpenRegisterAvailable()

	/**
	 * OpenRegister's object service, only when OpenRegister is installed.
	 *
	 * @return object The object service.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 *
	 * @spec exclude shared plumbing of the CTI adapter; it only guards the OpenRegister lookup
	 */
	private function objectService(): object {
		if ($this->isOpenRegisterAvailable() === false) {
			throw new RuntimeException('OpenRegister is not installed');
		}

		return $this->container->get(self::OBJECT_SERVICE_ID);
	}//end objectService()

	/**
	 * The pipelinq system account, read from the container this service
	 * already holds; null when it cannot be had, and the webhook is then
	 * recorded as whoever is signed in.
	 *
	 * @return SystemServiceAccount|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-3.2
	 */
	private function systemAccount(): ?SystemServiceAccount {
		try {
			$account = $this->container->get(SystemServiceAccount::class);
		} catch (\Throwable $e) {
			$this->logger->warning('CTI webhook: the system account is not available', ['exception' => $e->getMessage()]);
			return null;
		}

		if ($account instanceof SystemServiceAccount) {
			return $account;
		}

		return null;
	}//end systemAccount()

	/**
	 * recordWebhook() in the account it runs in.
	 *
	 * @param CtiWebhookResult                              $event   Normalised event.
	 * @param array{platform: string, signatureValid: bool} $verdict The platform and whether the signature was valid.
	 *
	 * @return array{logged: bool, valid: bool, interactionId: string|null}
	 */
	private function recordWebhookAsCaller(CtiWebhookResult $event, array $verdict): array {
		$outcome = ['interactionId' => null, 'processingError' => 'Invalid signature'];
		if ($verdict['signatureValid'] === true) {
			$outcome = $this->dispatchVerifiedEvent(platform: $verdict['platform'], event: $event);
		}

		$this->logEvent(event: $event, verdict: $verdict + ['processingError' => $outcome['processingError']]);

		return [
			'logged' => true,
			'valid' => $verdict['signatureValid'],
			'interactionId' => $outcome['interactionId'],
		];
	}//end recordWebhookAsCaller()

	/**
	 * The body a webhook signature is checked against: the raw body when the
	 * controller has it, otherwise the re-encoded payload, or an empty string
	 * when that cannot be encoded.
	 *
	 * @param array<string,mixed> $payload Decoded webhook body.
	 * @param string|null         $rawBody Raw request body.
	 *
	 * @return string The signed body.
	 */
	private function signedBody(array $payload, ?string $rawBody): string {
		$rawForSig = ($rawBody ?? json_encode($payload));
		$rawForSigString = '';
		if ($rawForSig !== false) {
			$rawForSigString = (string)$rawForSig;
		}

		return $rawForSigString;
	}//end signedBody()

	/**
	 * Let the platform adapter normalise a delivery; a payload it cannot
	 * parse is logged and refused as the caller's problem.
	 *
	 * @param CtiAdapterInterface $adapter  The platform adapter.
	 * @param CtiWebhookDelivery  $delivery The platform and decoded body.
	 *
	 * @return CtiWebhookResult The normalised event.
	 *
	 * @throws InvalidArgumentException When the payload could not be parsed.
	 */
	private function parseWebhook(CtiAdapterInterface $adapter, CtiWebhookDelivery $delivery): CtiWebhookResult {
		try {
			return $adapter->handleInboundWebhook($delivery->payload);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI webhook: adapter could not parse the payload',
				['platform' => $delivery->platform, 'error' => $e->getMessage()]
			);
			throw new InvalidArgumentException('The webhook payload could not be parsed.', 0, $e);
		}
	}//end parseWebhook()

	/**
	 * Dispatch a verified event; a dispatch that fails is logged and its
	 * error recorded for the event log.
	 *
	 * @param string           $platform Platform identifier.
	 * @param CtiWebhookResult $event    The normalised event.
	 *
	 * @return array{interactionId: string|null, processingError: string|null} The outcome.
	 */
	private function dispatchVerifiedEvent(string $platform, CtiWebhookResult $event): array {
		try {
			return ['interactionId' => $this->dispatchEvent(platform: $platform, event: $event), 'processingError' => null];
		} catch (\Throwable $e) {
			$this->logger->error(
				'CTI webhook dispatch failed',
				['exception' => $e->getMessage(), 'platform' => $platform]
			);
			return ['interactionId' => null, 'processingError' => $e->getMessage()];
		}
	}//end dispatchVerifiedEvent()

	/**
	 * Dispatch a normalised event to the appropriate handler.
	 *
	 * @param string $platform Active platform identifier.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID when the event mutated one.
	 */
	private function dispatchEvent(string $platform, CtiWebhookResult $event): ?string {
		return match ($event->eventType) {
			'ringing', 'answered' => $this->upsertCallContactmoment(platform: $platform, event: $event),
			'ended' => $this->finaliseContactmoment(platform: $platform, event: $event),
			'abandoned' => $this->markAbandoned(platform: $platform, event: $event),
			'presence' => $this->syncPresenceFromEvent(platform: $platform, event: $event),
			'recording' => $this->attachRecordingFromEvent(platform: $platform, event: $event),
			default => null,
		};
	}//end dispatchEvent()

	/**
	 * Initiate a screen-pop lookup for an inbound call.
	 *
	 * @param string $fromNumber Raw caller phone number.
	 * @param string|null $orgId Reserved for multi-tenant pipelinq.
	 *
	 * @return ScreenPopResult The screen-pop result for the frontend.
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	#[\Override]
	public function initiateScreenPop(string $fromNumber, ?string $orgId = null): ScreenPopResult {
		$normalised = $this->phoneNormaliser->normaliseForOrg($fromNumber, $orgId);
		$result = $this->contactMatcher->findByPhoneNumber($normalised['e164'], $orgId);

		$action = ScreenPopResult::ACTION_INTAKE;
		if ($result['totalMatches'] === 1) {
			$action = ScreenPopResult::ACTION_NAVIGATE;
		} elseif ($result['totalMatches'] > 1) {
			$action = ScreenPopResult::ACTION_CHOOSER;
		}

		return new ScreenPopResult(
			action: $action,
			matches: $result['matches'],
			e164: $normalised['e164'],
			rawNumber: $normalised['raw'],
		);
	}//end initiateScreenPop()

	/**
	 * Create a pending contactmoment ticket.
	 *
	 * @param PendingCall         $call  The call: direction, numbers and agent.
	 * @param array<string,mixed> $extra Extra fields to merge in.
	 *
	 * @return string|null The new contactmoment ticket UUID or null on failure.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function createPendingContactmoment(PendingCall $call, array $extra = []): ?string {
		if ($this->ticketService->isConfigured() === false) {
			$this->logger->warning('CTI: ticket register/schema not configured.');
			return null;
		}

		return $this->savePendingContactmoment(
			payload: array_merge($this->pendingContactmomentFields(call: $call), $extra)
		);
	}//end createPendingContactmoment()

	/**
	 * The fields of a new pending contactmoment, with the numbers in E.164
	 * where they normalise and as given where they do not.
	 *
	 * @param PendingCall $call The call.
	 *
	 * @return array<string,mixed> The ticket fields.
	 */
	private function pendingContactmomentFields(PendingCall $call): array {
		$fromE164 = $this->phoneNormaliser->normaliseForOrg($call->fromNumber)['e164'];
		$toE164 = $this->phoneNormaliser->normaliseForOrg($call->toNumber)['e164'];

		return [
			'channel' => 'telephony',
			'direction' => $call->direction,
			'from_number' => ($fromE164 ?? $call->fromNumber),
			'to_number' => ($toE164 ?? $call->toNumber),
			'cti_extension' => $call->agent->extension,
			'assignee' => $call->agent->userId,
			'started_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'title' => 'CTI ' . $call->direction . ' call',
		];
	}//end pendingContactmomentFields()

	/**
	 * Save a new contactmoment ticket; a failed save is logged and gives null.
	 *
	 * @param array<string,mixed> $payload The ticket fields.
	 *
	 * @return string|null The new contactmoment ticket UUID or null on failure.
	 */
	private function savePendingContactmoment(array $payload): ?string {
		try {
			$saved = $this->ticketService->save(
				ticketType: TicketService::TYPE_CONTACTMOMENT,
				payload: $payload,
			);
			return $this->extractId(object: $saved);
		} catch (\Throwable $e) {
			$this->logger->error(
				'CTI createPendingContactmoment failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end savePendingContactmoment()

	/**
	 * Update a contactmoment ticket with final metadata once the call ended.
	 *
	 * @param string         $interactionId Contactmoment ticket UUID.
	 * @param CallCompletion $completion    Talk duration and disposition (outcome, subject, notes).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function completeContactmoment(string $interactionId, CallCompletion $completion): void {
		if ($this->ticketService->isConfigured() === false) {
			return;
		}

		try {
			$this->writeCompletion(interactionId: $interactionId, completion: $completion);
		} catch (\Throwable $e) {
			$this->logger->error(
				'CTI completeContactmoment failed',
				['exception' => $e->getMessage(), 'interactionId' => $interactionId]
			);
		}//end try
	}//end completeContactmoment()

	/**
	 * Write the final call metadata on a contactmoment ticket.
	 *
	 * @param string         $interactionId Contactmoment ticket UUID.
	 * @param CallCompletion $completion    Talk duration and disposition.
	 *
	 * @return void
	 */
	private function writeCompletion(string $interactionId, CallCompletion $completion): void {
		$this->ticketService->save(
			ticketType: TicketService::TYPE_CONTACTMOMENT,
			payload: [
				'duration_seconds' => $completion->durationSeconds,
				'ended_at' => gmdate('Y-m-d\TH:i:s\Z'),
				'disposition_subject' => $completion->subject,
				'disposition_outcome' => $completion->dispositionOutcome(),
				'disposition_notes' => $completion->notes,
			],
			uuid: $interactionId,
		);
	}//end writeCompletion()

	/**
	 * Attach recording metadata to an existing contactmoment ticket.
	 *
	 * @param string $interactionId Contactmoment ticket UUID.
	 * @param string $recordingUrl URL of the recording.
	 * @param string $expiresAt ISO 8601 retention expiry.
	 *
	 * @return bool True when the recording was written, false when the ticket
	 *              store is unconfigured or the write failed.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	#[\Override]
	public function attachRecording(string $interactionId, string $recordingUrl, string $expiresAt): bool {
		return $this->attachTo(interactionId: $interactionId, recording: new CallRecording(recordingUrl: $recordingUrl, expiresAt: $expiresAt));
	}//end attachRecording()

	/**
	 * Attach a recording to a contactmoment ticket and queue its transcription.
	 *
	 * @param string        $interactionId Contactmoment ticket UUID.
	 * @param CallRecording $recording     The recording URL and its retention expiry.
	 *
	 * @return bool True when the recording was written.
	 */
	private function attachTo(string $interactionId, CallRecording $recording): bool {
		// 🔴 RETURNS WHETHER THE WRITE HAPPENED.
		//
		// This was `: void`, and swallowed BOTH the unconfigured-store early
		// return and every Throwable — so the controller had nothing to read
		// and answered 200 {ok: true} over a write that never occurred. A
		// recording URL is the evidence of a recorded call; being told it was
		// attached when it was not is worse than being told it failed.
		if ($this->ticketService->isConfigured() === false) {
			$this->logger->warning(
				'CTI attachRecording: ticket store is not configured',
				['interactionId' => $interactionId]
			);
			return false;
		}

		$saved = $this->saveRecording(interactionId: $interactionId, recording: $recording);
		if ($saved === true) {
			$this->queueTranscription(interactionId: $interactionId);
		}

		return $saved;
	}//end attachTo()

	/**
	 * Queue the transcription of a call whose recording was just attached,
	 * when an administrator has switched it on (contact-moments-call-review D1).
	 * Queuing never fails the attach: the recording is already stored.
	 *
	 * @param string $interactionId Contactmoment ticket UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/contact-moments-call-review/tasks.md#task-1.2
	 */
	private function queueTranscription(string $interactionId): void {
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, CallTranscriptionService::ENABLED_KEY, 'false') !== 'true') {
			return;
		}

		try {
			$this->container->get(IJobList::class)->add(CallTranscriptionJob::class, ['ticketId' => $interactionId]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI attachRecording: the transcription could not be queued',
				['exception' => $e->getMessage(), 'interactionId' => $interactionId]
			);
		}
	}//end queueTranscription()

	/**
	 * Write a recording on a contactmoment ticket; a failed write is logged.
	 *
	 * @param string        $interactionId Contactmoment ticket UUID.
	 * @param CallRecording $recording     The recording URL and its retention expiry.
	 *
	 * @return bool True when the recording was written.
	 */
	private function saveRecording(string $interactionId, CallRecording $recording): bool {
		try {
			$this->writeRecording(interactionId: $interactionId, recording: $recording);
			return true;
		} catch (\Throwable $e) {
			$this->logger->error(
				'CTI attachRecording failed',
				['exception' => $e->getMessage(), 'interactionId' => $interactionId]
			);
			return false;
		}
	}//end saveRecording()

	/**
	 * Write the recording fields on a contactmoment ticket.
	 *
	 * @param string        $interactionId Contactmoment ticket UUID.
	 * @param CallRecording $recording     The recording URL and its retention expiry.
	 *
	 * @return void
	 */
	private function writeRecording(string $interactionId, CallRecording $recording): void {
		$this->ticketService->save(
			ticketType: TicketService::TYPE_CONTACTMOMENT,
			payload: [
				'recording_url' => $recording->recordingUrl,
				'recording_retention_expires_at' => $recording->expiresAt,
			],
			uuid: $interactionId,
		);
	}//end writeRecording()

	/**
	 * Originate an outbound call via the active adapter.
	 *
	 * @param string $userId Acting agent UID.
	 * @param string $extension Agent extension to ring.
	 * @param string $targetNumber Destination number (E.164 preferred).
	 *
	 * @return OriginateResult The outcome (success/failure, external call id, pre-created contactmoment id).
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	#[\Override]
	public function originateCall(string $userId, string $extension, string $targetNumber): OriginateResult {
		$platform = $this->activePlatform();
		if ($platform === '') {
			return new OriginateResult(
				success: false,
				error: 'No CTI platform configured.',
			);
		}

		$config = $this->loadConfig();
		$call = new PendingCall(
			direction: 'outbound',
			fromNumber: (string)($config['default_outbound_caller_id'] ?? ''),
			toNumber: $targetNumber,
			agent: new CallAgent(userId: $userId, extension: $extension),
		);

		return $this->dialOut(platform: $platform, call: $call);
	}//end originateCall()

	/**
	 * Let the platform's adapter place an outbound call and pre-create its contactmoment.
	 *
	 * @param string      $platform The active platform.
	 * @param PendingCall $call     The outbound call: caller id, destination and agent.
	 *
	 * @return OriginateResult The outcome.
	 */
	private function dialOut(string $platform, PendingCall $call): OriginateResult {
		try {
			$adapter = $this->adapterRegistry->get($platform);
			$callResult = $adapter->originateCall(
				extension: $call->agent->extension,
				targetNumber: $call->toNumber,
				callerId: $call->fromNumber,
			);
		} catch (\Throwable $e) {
			return new OriginateResult(
				success: false,
				error: 'CTI adapter error: ' . $e->getMessage(),
				platform: $platform,
			);
		}

		return $this->originated(call: $call, placed: ['platform' => $platform, 'result' => $callResult]);
	}//end dialOut()

	/**
	 * The outcome of a placed call, with its pre-created contactmoment when the platform accepted it.
	 *
	 * @param PendingCall                                     $call   The outbound call.
	 * @param array{platform: string, result: CtiCallResult} $placed The active platform and the adapter's answer.
	 *
	 * @return OriginateResult The outcome.
	 */
	private function originated(PendingCall $call, array $placed): OriginateResult {
		$result        = $placed['result'];
		$extra         = ['telephony_platform' => $placed['platform'], 'external_call_id' => ($result->externalCallId ?? '')];
		$interactionId = null;
		if ($result->success === true) {
			$interactionId = $this->createPendingContactmoment(call: $call, extra: $extra);
		}

		return new OriginateResult(
			success: $result->success,
			externalCallId: $result->externalCallId,
			interactionId: $interactionId,
			error: $result->error,
			platform: $placed['platform'],
		);
	}//end originated()

	/**
	 * Sync presence state for an agent (single source of truth).
	 *
	 * @param string $userId NC user UID.
	 * @param string $presenceState One of available|on-call|wrap-up|away|offline.
	 * @param string|null $extension Agent extension.
	 * @param string|null $platform Reporting platform.
	 *
	 * @return void
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	public function syncPresence(string $userId, string $presenceState, ?string $extension = null, ?string $platform = null): void {
		$target = $this->schemaTarget(schemaKey: 'ctiAgentPresence_schema');
		if ($target === null) {
			return;
		}

		$this->savePresence(
			target: $target,
			presence: ['user_id' => $userId, 'extension' => ($extension ?? ''), 'presence_state' => $presenceState, 'platform' => $platform]
		);
	}//end syncPresence()

	/**
	 * Store an agent's presence record over its existing one; a failure is logged.
	 *
	 * @param array{0: string, 1: string} $target The register and presence schema.
	 * @param array{user_id: string, extension: string, presence_state: string, platform: string|null} $presence The reported presence.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function savePresence(array $target, array $presence): void {
		try {
			[$register, $schema] = $target;
			$objectService = $this->objectService();
			$uuid = $this->firstId(objectService: $objectService, filters: ['register' => $register, 'schema' => $schema, 'user_id' => $presence['user_id']]);
			$objectService->saveObject(
				$this->presencePayload(presence: $presence),
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('CTI syncPresence failed', ['exception' => $e->getMessage(), 'userId' => $presence['user_id']]);
		}//end try
	}//end savePresence()

	/**
	 * The agent presence record to store.
	 *
	 * @param array{user_id: string, extension: string, presence_state: string, platform: string|null} $presence The reported presence.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function presencePayload(array $presence): array {
		return [
			'user_id' => $presence['user_id'],
			'extension' => $presence['extension'],
			'presence_state' => $presence['presence_state'],
			'last_updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'platform' => ($presence['platform'] ?? $this->activePlatform()),
		];
	}//end presencePayload()

	/**
	 * The configured register and the schema stored under a config key, or null when either is unset.
	 *
	 * @param string $schemaKey The app config key of the schema.
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function schemaTarget(string $schemaKey): array|null {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$register, $schema];
	}//end schemaTarget()

	/**
	 * The first object matching the filters, as a list of zero or one element.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function firstObject(object $objectService, array $filters): array {
		$existing = $objectService->findAll(['filters' => $filters, 'limit' => 1]);
		if (is_array($existing) === true && count($existing) > 0) {
			return [$existing[0]];
		}

		return [];
	}//end firstObject()

	/**
	 * The id of the first object matching the filters, or null when there is none.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function firstId(object $objectService, array $filters): string|null {
		$found = $this->firstObject(objectService: $objectService, filters: $filters);
		if ($found === []) {
			return null;
		}

		return $this->extractId(object: $found[0]);
	}//end firstId()

	/**
	 * Active CTI platform from configuration.
	 *
	 * @return string Platform identifier (empty when not configured).
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	public function activePlatform(): string {
		$config = $this->loadConfig();
		return (string)($config['platform'] ?? '');
	}//end activePlatform()

	/**
	 * Read the CTI singleton config.
	 *
	 * @return array<string,mixed>
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	#[\Override]
	public function loadConfig(): array {
		$target = $this->schemaTarget(schemaKey: 'ctiAdapterConfig_schema');
		if ($target === null) {
			return [];
		}

		if ($this->isOpenRegisterAvailable() === false) {
			return [];
		}

		try {
			return $this->configRecord(objectService: $this->objectService(), target: $target);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI loadConfig failed',
				['exception' => $e->getMessage()]
			);
		}//end try

		return [];
	}//end loadConfig()

	/**
	 * The stored CTI config record, or an empty array when none exists.
	 *
	 * @param object                      $objectService The OR ObjectService.
	 * @param array{0: string, 1: string} $target        The register and config schema.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function configRecord(object $objectService, array $target): array {
		[$register, $schema] = $target;
		$found = $this->firstObject(objectService: $objectService, filters: ['register' => $register, 'schema' => $schema]);
		if ($found === []) {
			return [];
		}

		return $this->toArray(value: $found[0]);
	}//end configRecord()

	/**
	 * Save the CTI singleton config (creating or updating).
	 *
	 * @param array<string,mixed> $config The config payload.
	 *
	 * @return array<string,mixed>
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	#[\Override]
	public function saveConfig(array $config): array {
		$target = $this->schemaTarget(schemaKey: 'ctiAdapterConfig_schema');
		if ($target === null) {
			return [];
		}

		try {
			$saved = $this->writeConfig(objectService: $this->objectService(), target: $target, config: $config);
			// The app page's record of the screen pop is stale now; the next read writes it again.
			$this->appConfig->deleteKey(AppIdentity::APP_ID, ScreenPopRecord::KEY);
			return $saved;
		} catch (\Throwable $e) {
			$this->logger->error(
				'CTI saveConfig failed',
				['exception' => $e->getMessage()]
			);
			return [];
		}//end try
	}//end saveConfig()

	/**
	 * Create or update the CTI config record.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param array{0: string, 1: string} $target The register and config schema.
	 * @param array<string, mixed> $config The config payload.
	 *
	 * @return array<string, mixed> The saved record.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	private function writeConfig(object $objectService, array $target, array $config): array {
		[$register, $schema] = $target;
		$uuid = $this->firstId(objectService: $objectService, filters: ['register' => $register, 'schema' => $schema]);

		$saved = $objectService->saveObject(
			$config,
			new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
		);
		return $this->toArray(value: $saved);
	}//end writeConfig()

	/**
	 * Test connectivity against the configured platform.
	 *
	 * @return array{ok: bool, platform: string, message: string}
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	#[\Override]
	public function testConnection(): array {
		$platform = $this->activePlatform();
		if ($platform === '') {
			return [
				'ok' => false,
				'platform' => '',
				'message' => 'No CTI platform configured.',
			];
		}

		try {
			$this->adapterRegistry->get($platform);
			return [
				'ok' => true,
				'platform' => $platform,
				'message' => 'Adapter resolved and configuration present.',
			];
		} catch (\Throwable $e) {
			return [
				'ok' => false,
				'platform' => $platform,
				'message' => $e->getMessage(),
			];
		}
	}//end testConnection()

	/**
	 * List event-log entries with optional filters (max 30 days back).
	 *
	 * @param array<string,mixed> $filters Filter map: platform, event_type, since, until.
	 * @param int $limit Page size.
	 * @param int $offset Page offset.
	 *
	 * @return array<int,array<string,mixed>>
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-inbound-screen-pop-on-call-answer-req-cti-001
	 */
	#[\Override]
	public function listEventLog(array $filters = [], int $limit = 50, int $offset = 0): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ctiEventLog_schema', '');
		if ($register === '' || $schema === '') {
			return [];
		}

		$query = new EventLogQuery(filters: $filters, limit: $limit, offset: $offset);
		return $this->readEventLog(config: $query->config(register: $register, schema: $schema));
	}//end listEventLog()

	/**
	 * Read event log rows as plain arrays; a failed read is logged and a
	 * non-list answer gives none.
	 *
	 * @param array<string,mixed> $config The findAll config.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function readEventLog(array $config): array {
		try {
			$objectService = $this->objectService();
			return $this->rowsToArrays(rows: $objectService->findAll($config));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI listEventLog failed',
				['exception' => $e->getMessage()]
			);
			return [];
		}//end try
	}//end readEventLog()

	/**
	 * Event log rows as a list of plain arrays; a non-list answer gives none.
	 *
	 * @param mixed $rows What findAll answered.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rowsToArrays(mixed $rows): array {
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(
			array_map(
				fn ($obj) => $this->toArray(value: $obj),
				$rows
			)
		);
	}//end rowsToArrays()

	/**
	 * Purge event-log entries older than 30 days.
	 *
	 * @return int Number of deleted records.
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	#[\Override]
	public function purgeOldEventLog(): int {
		$target = $this->schemaTarget(schemaKey: 'ctiEventLog_schema');
		if ($target === null) {
			return 0;
		}

		$cutoff = gmdate('Y-m-d\TH:i:s\Z', (time() - (30 * 86400)));

		try {
			return $this->purgeBefore(objectService: $this->objectService(), target: $target, cutoff: $cutoff);
		} catch (\Throwable $e) {
			$this->logger->warning('CTI purgeOldEventLog failed', ['exception' => $e->getMessage()]);
			return 0;
		}//end try
	}//end purgeOldEventLog()

	/**
	 * Delete the event-log entries received before the cutoff.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param array{0: string, 1: string} $target The register and event-log schema.
	 * @param string $cutoff The ISO-8601 cutoff.
	 *
	 * @return int Number of deleted records.
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	private function purgeBefore(object $objectService, array $target, string $cutoff): int {
		[$register, $schema] = $target;
		$oldEntries = $objectService->findAll(['filters' => ['register' => $register, 'schema' => $schema], 'limit' => 1000]);

		if (is_array($oldEntries) === false) {
			return 0;
		}

		$purge = new EventLogPurge(objectService: $objectService, register: $register, schema: $schema, cutoff: $cutoff);
		$deleted = 0;
		foreach ($oldEntries as $entry) {
			if ($this->purgeEntry(purge: $purge, entry: $entry) === true) {
				$deleted++;
			}
		}

		return $deleted;
	}//end purgeBefore()

	/**
	 * Delete one event-log entry when it was received before the cutoff.
	 *
	 * @param EventLogPurge $purge The purge pass.
	 * @param mixed $entry The event-log entry.
	 *
	 * @return bool Whether the entry was deleted.
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	private function purgeEntry(EventLogPurge $purge, $entry): bool {
		$data = $this->toArray(value: $entry);
		$receivedAt = (string)($data['received_at'] ?? '');
		if ($receivedAt === '' || $receivedAt >= $purge->cutoff) {
			return false;
		}

		$id = $this->extractId(object: $entry);
		if ($id === null) {
			return false;
		}

		return $this->deleteLogEntry(purge: $purge, id: $id);
	}//end purgeEntry()

	/**
	 * Delete one event-log entry, logging a failure.
	 *
	 * @param EventLogPurge $purge The purge pass.
	 * @param string $id The entry id.
	 *
	 * @return bool Whether the entry was deleted.
	 *
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	private function deleteLogEntry(EventLogPurge $purge, string $id): bool {
		try {
			$purge->objectService->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $purge->register, schema: $purge->schema))
			);
			return true;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI purgeOldEventLog: deleteObject failed',
				['exception' => $e->getMessage(), 'id' => $id]
			);
			return false;
		}
	}//end deleteLogEntry()

	/**
	 * Persist a webhook event in the CTI event log.
	 *
	 * @param CtiWebhookResult $event Normalised event.
	 * @param array{platform: string, signatureValid: bool, processingError: string|null} $verdict Platform, signature check, processing error.
	 *
	 * @return void
	 */
	private function logEvent(CtiWebhookResult $event, array $verdict): void {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ctiEventLog_schema', '');
		if ($register === '' || $schema === '') {
			return;
		}

		try {
			$objectService = $this->objectService();
			$objectService->saveObject(
				$this->eventLogRow(event: $event, verdict: $verdict),
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI logEvent failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end logEvent()

	/**
	 * The CTI event log row of a webhook event.
	 *
	 * @param CtiWebhookResult $event Normalised event.
	 * @param array{platform: string, signatureValid: bool, processingError: string|null} $verdict Platform, signature check, processing error.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function eventLogRow(CtiWebhookResult $event, array $verdict): array {
		return [
			'received_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'platform' => $verdict['platform'],
			'event_type' => $event->eventType,
			'external_call_id' => $event->externalCallId,
			'payload_json' => $event->raw,
			'processed_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'processing_error' => $verdict['processingError'],
			'signature_valid' => $verdict['signatureValid'],
		];
	}//end eventLogRow()

	/**
	 * Create or update the contactmoment on a ringing/answered event.
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID.
	 */
	private function upsertCallContactmoment(string $platform, CtiWebhookResult $event): ?string {
		$existing = $this->findContactmomentByCallId(externalCallId: $event->externalCallId);
		$extra = [
			'telephony_platform' => $platform,
			'external_call_id' => $event->externalCallId,
			'queue_name' => ($event->queueName ?? ''),
			'agent_skill' => ($event->agentSkill ?? ''),
		];
		if ($event->eventType === 'answered') {
			$extra['answered_at'] = gmdate('Y-m-d\TH:i:s\Z');
		}

		if ($existing === null) {
			return $this->createPendingContactmoment(
				call: $this->pendingCallFor(event: $event),
				extra: $extra,
			);
		}

		$this->updateContactmoment(id: $existing, fields: $extra);
		return $existing;
	}//end upsertCallContactmoment()

	/**
	 * The pending call a webhook event describes; an event without a
	 * direction is an inbound call, missing numbers and agent are empty.
	 *
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return PendingCall The call.
	 */
	private function pendingCallFor(CtiWebhookResult $event): PendingCall {
		return new PendingCall(
			direction: ($event->direction ?? 'inbound'),
			fromNumber: ($event->fromNumber ?? ''),
			toNumber: ($event->toNumber ?? ''),
			agent: new CallAgent(userId: ($event->userId ?? ''), extension: ($event->extension ?? '')),
		);
	}//end pendingCallFor()

	/**
	 * Finalise a contactmoment when a call ends.
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID.
	 */
	private function finaliseContactmoment(string $platform, CtiWebhookResult $event): ?string {
		$id = $this->contactmomentIdFor(platform: $platform, event: $event);
		if ($id === null) {
			return null;
		}

		$this->updateContactmoment(id: $id, fields: $this->endedFields(event: $event));
		return $id;
	}//end finaliseContactmoment()

	/**
	 * The contactmoment of an ended call, created when no earlier event made one.
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID.
	 */
	private function contactmomentIdFor(string $platform, CtiWebhookResult $event): string|null {
		$id = $this->findContactmomentByCallId(externalCallId: $event->externalCallId);
		if ($id === null) {
			// Late ended-event with no prior ringing/answered: still create the record.
			$id = $this->createPendingContactmoment(
				call: $this->pendingCallFor(event: $event),
				extra: [
					'telephony_platform' => $platform,
					'external_call_id' => $event->externalCallId,
				],
			);
		}

		return $id;
	}//end contactmomentIdFor()

	/**
	 * The fields an ended call writes on its contactmoment.
	 *
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return array<string, mixed>
	 */
	private function endedFields(CtiWebhookResult $event): array {
		$fields = [
			'ended_at' => gmdate('Y-m-d\TH:i:s\Z'),
			'duration_seconds' => ($event->durationSeconds ?? 0),
		];
		if ($event->recordingUrl !== null) {
			$fields['recording_url'] = $event->recordingUrl;
		}

		if ($event->recordingExpiresAt !== null) {
			$fields['recording_retention_expires_at'] = $event->recordingExpiresAt;
		}

		return $fields;
	}//end endedFields()

	/**
	 * Mark a contactmoment as abandoned (caller hung up before answer).
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID.
	 */
	private function markAbandoned(string $platform, CtiWebhookResult $event): ?string {
		$id = $this->upsertCallContactmoment(platform: $platform, event: $event);
		if ($id === null) {
			return null;
		}

		$this->updateContactmoment(
			id: $id,
			fields: [
				'ended_at' => gmdate('Y-m-d\TH:i:s\Z'),
				'duration_seconds' => 0,
				'disposition_outcome' => 'abandoned',
			]
		);
		return $id;
	}//end markAbandoned()

	/**
	 * Sync presence from a normalised webhook event.
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return null Always null (presence does not own a contactmoment).
	 */
	private function syncPresenceFromEvent(string $platform, CtiWebhookResult $event): null {
		if ($event->userId === null && $event->extension === null) {
			return null;
		}

		$this->syncPresence(
			userId: ($event->userId ?? ($event->extension ?? '')),
			presenceState: ($event->presenceState ?? 'available'),
			extension: $event->extension,
			platform: $platform,
		);
		return null;
	}//end syncPresenceFromEvent()

	/**
	 * Attach recording metadata from a normalised recording event.
	 *
	 * @param string $platform Adapter platform.
	 * @param CtiWebhookResult $event Normalised event.
	 *
	 * @return string|null Contactmoment UUID.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $platform is part of the shared dispatchEvent() handler signature.
	 */
	private function attachRecordingFromEvent(string $platform, CtiWebhookResult $event): ?string {
		if ($event->recordingUrl === null) {
			return null;
		}

		$id = $this->findContactmomentByCallId(externalCallId: $event->externalCallId);
		if ($id === null) {
			return null;
		}

		$this->attachRecording(
			interactionId: $id,
			recordingUrl: $event->recordingUrl,
			expiresAt: ($event->recordingExpiresAt ?? ''),
		);
		return $id;
	}//end attachRecordingFromEvent()

	/**
	 * Resolve a contactmoment ticket by external call ID.
	 *
	 * @param string $externalCallId Platform call UUID.
	 *
	 * @return string|null Contactmoment ticket UUID, null when none.
	 */
	private function findContactmomentByCallId(string $externalCallId): ?string {
		if ($externalCallId === '') {
			return null;
		}

		$found = $this->ticketService->findByType(
			ticketType: TicketService::TYPE_CONTACTMOMENT,
			extraFilters: ['external_call_id' => $externalCallId],
			limit: 1,
		);

		if (count($found) > 0) {
			return $this->extractId(object: $found[0]);
		}

		return null;
	}//end findContactmomentByCallId()

	/**
	 * Save partial fields onto an existing contactmoment ticket.
	 *
	 * @param string $id Contactmoment ticket UUID.
	 * @param array<string,mixed> $fields Fields to merge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	private function updateContactmoment(string $id, array $fields): void {
		if ($this->ticketService->isConfigured() === false) {
			return;
		}

		try {
			$this->ticketService->save(
				ticketType: TicketService::TYPE_CONTACTMOMENT,
				payload: array_merge($this->storedContactmoment(id: $id), $fields),
				uuid: $id,
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'CTI updateContactmoment failed',
				['exception' => $e->getMessage(), 'id' => $id]
			);
		}
	}//end updateContactmoment()

	/**
	 * The contactmoment as it is stored, so a call event's few fields are laid
	 * over the whole ticket.
	 *
	 * A save with a uuid writes the ticket it is given, and an interaction
	 * ticket must carry its direction: the `answered` and `ended` events,
	 * which send only their own fields, were refused with "A interaction
	 * ticket requires direction." and the call never ended. Same pattern as
	 * TicketService::updateTicket().
	 *
	 * @param string $id Contactmoment ticket UUID.
	 *
	 * @return array<string, mixed> The stored fields, or none when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-3.2
	 */
	private function storedContactmoment(string $id): array {
		$stored = $this->ticketService->getObjectService()->find(
			id: $id,
			options: new ObjectFindOptions(register: $this->ticketService->getRegisterId(), schema: $this->ticketService->getSchemaId()),
		);
		if ($stored === null) {
			return [];
		}

		$fields = $this->toArray(value: $stored);
		unset($fields['@self'], $fields['id']);
		return $fields;
	}//end storedContactmoment()

	/**
	 * Process an agent's disposition form submission.
	 *
	 * Delegates to {@see CtiDispositionService}.
	 *
	 * @param string $interactionId Contactmoment UUID.
	 * @param string $subject Disposition subject.
	 * @param string $outcome Outcome enum.
	 * @param string $notes Notes.
	 * @param string $queue The escalation queue id, or ''.
	 *
	 * @return array{outcome: string, interactionId: string, taskId: string|null}
	 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-2.1
	 */
	#[\Override]
	public function processDisposition(string $interactionId, string $subject, string $outcome, string $notes, string $queue=''): array {
		return $this->dispositionService->processDisposition(
			interactionId: $interactionId,
			subject: $subject,
			outcome: $outcome,
			notes: $notes,
			queue: $queue,
		);
	}//end processDisposition()

	/**
	 * The escalation queues an agent can choose at wrap-up, by id and label.
	 *
	 * @return array<int, array{id: string, label: string}> The queues.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-agent-chooses-the-escalation-queue-at-wrap-up
	 */
	#[\Override]
	public function escalationQueues(): array {
		return $this->dispositionService->queueChoices();
	}//end escalationQueues()

	/**
	 * Extract a UUID/id from an OR object or array.
	 *
	 * @param mixed $object OR entity, array, or serialised object.
	 *
	 * @return string|null
	 */
	private function extractId(mixed $object): ?string {
		if (is_array($object) === true) {
			return $this->arrayId(data: $object);
		}

		if (is_object($object) === true) {
			return $this->objectId(object: $object);
		}

		return null;
	}//end extractId()

	/**
	 * The `id`, else the `uuid`, of an array record.
	 *
	 * @param array<mixed> $data The record.
	 *
	 * @return string|null
	 */
	private function arrayId(array $data): string|null {
		$id = ($data['id'] ?? ($data['uuid'] ?? null));
		if ($id !== null) {
			return (string)$id;
		}

		return null;
	}//end arrayId()

	/**
	 * The id of an object: from its getters first, else from its serialised form.
	 *
	 * @param object $object The OR entity or object.
	 *
	 * @return string|null
	 */
	private function objectId(object $object): string|null {
		$id = $this->getterId(object: $object);
		if ($id !== null) {
			return $id;
		}

		return $this->serialisedId(object: $object);
	}//end objectId()

	/**
	 * The first non-null value of getUuid() or getId(), when the object has them.
	 *
	 * @param object $object The OR entity or object.
	 *
	 * @return string|null
	 */
	private function getterId(object $object): string|null {
		foreach (['getUuid', 'getId'] as $method) {
			if (method_exists($object, $method) === true) {
				$value = $object->$method();
				if ($value !== null) {
					return (string)$value;
				}
			}
		}

		return null;
	}//end getterId()

	/**
	 * The id of an object's jsonSerialize() array, when it serialises to one.
	 *
	 * @param object $object The OR entity or object.
	 *
	 * @return string|null
	 */
	private function serialisedId(object $object): string|null {
		if (method_exists($object, 'jsonSerialize') === true) {
			$serialised = $object->jsonSerialize();
			if (is_array($serialised) === true) {
				return $this->arrayId(data: $serialised);
			}
		}

		return null;
	}//end serialisedId()
}//end class
