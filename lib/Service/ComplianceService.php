<?php

/**
 * Pipelinq ComplianceService.
 *
 * GDPR/CAN-SPAM gate that blocks marketing sends without lawful basis,
 * enforces unsubscribe + physical-address tokens on email templates, and
 * withdraws consent on unsubscribe / bounce events. Reads ConsentRecord
 * and CampaignTemplate (chain root 01) through OpenRegister's
 * ObjectService and works alongside SegmentService (member 02) which
 * supplies the recipient list. The downstream BlastService (member 04)
 * calls into this service to filter a segment to its compliant subset
 * before dispatching.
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
 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ComplianceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\DeceasedContactCheck;
use OCA\Pipelinq\Service\Consent\SegmentConsentRun;
use OCA\Pipelinq\Service\Consent\SendPermitRequest;
use OCA\Pipelinq\Service\Marketing\SegmentSignalService;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\ObjectServiceTarget;
use OCA\Pipelinq\Service\Support\ComplianceTemplates;
use OCA\Pipelinq\Service\Support\ComplianceWithdrawal;
use OCA\Pipelinq\Service\Support\PageCount;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ComplianceService — GDPR/CAN-SPAM gate for marketing blasts.
 *
 * Public surface (filled in by subsequent tasks):
 *
 * - `checkSegmentCompliance($segmentId, $channel)` — list compliant and
 *   missing-consent members for a Segment on the requested channel.
 * - `hasConsentForChannel($contactId, $channel)` — per-contact gate.
 * - `recordConsentWithdrawal($contactId, $channel, $reason, ?$sourceBlastId)` —
 *   transition a ConsentRecord to withdrawn and skip queued deliveries.
 * - `validateTemplate(array $templateData, $channel)` — enforce
 *   `{{unsubscribe_link}}` + physical-address token on email templates;
 *   SMS templates pass through.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Cohesive consent + template + queued-delivery gate; splitting fragments one policy.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Guard-heavy but flat GDPR/CAN-SPAM checks; each operation is independently unit-tested.
 *
 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The register resolver is one more collaborator
 *  on a class that already sits at the limit; it replaces a direct app-config read.
 */
class ComplianceService implements ComplianceServiceInterface {
	use ComplianceTemplates;
	use ComplianceWithdrawal;

	use PayloadToArray;
	use ConfiguredRegisterSlug;
	use ContainerObjectService;
	use SavedPayloadId;
	use PageCount;
	use ObjectServiceTarget;

	/**
	 * Default register slug — matches SegmentService and the chain-root
	 * register fragment.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Default ConsentRecord schema slug — matches the register fragment.
	 */
	private const DEFAULT_CONSENT_RECORD_SCHEMA_SLUG = 'consentRecord';

	/**
	 * Default BlastDelivery schema slug — used by withdrawal to skip
	 * queued rows. Wired through to BlastService in member 04.
	 */
	private const DEFAULT_BLAST_DELIVERY_SCHEMA_SLUG = 'blastDelivery';

	/**
	 * Delivery statuses that should be transitioned to
	 * "unsubscribed-before-send" on a withdrawal — the queue is still
	 * upstream of the provider, so the message has not left the system.
	 *
	 * @var array<int, string>
	 */
	private const QUEUED_DELIVERY_STATUSES = ['queued'];

	/**
	 * The withdrawal-side delivery status applied by
	 * `recordConsentWithdrawal()` to queued rows.
	 */
	private const STATUS_UNSUBSCRIBED_BEFORE_SEND = 'unsubscribed-before-send';

	/**
	 * The token every compliant email body must embed (the renderer
	 * substitutes the unsubscribe URL on send).
	 */
	private const UNSUBSCRIBE_TOKEN = '{{'.'unsubscribe_link}}';

	/**
	 * Lawful-basis values that DO satisfy marketing consent gating.
	 *
	 * "imported" is intentionally NOT on this list — ADR-005 fail-safe
	 * rule: bulk-imported rows cannot stand in for documented consent.
	 * The withdrawal ledger may still carry the row, but a send is
	 * never permitted on the bare "imported" basis.
	 *
	 * @var array<int, string>
	 */
	private const LAWFUL_BASIS_ALLOWED = ['consent', 'legitimate-interest', 'contract', self::LAWFUL_BASIS_SOFT_OPT_IN];

	/**
	 * The soft opt-in basis. It permits a send, but only on a record whose
	 * evidence states that an objection was offered: a soft opt-in whose
	 * ground cannot be shown is not a lawful basis, and a record that claims
	 * it without the evidence would otherwise look like one.
	 *
	 * @var string
	 */
	public const LAWFUL_BASIS_SOFT_OPT_IN = 'soft-opt-in';

	/**
	 * A send the contact needs whatever their invoices say.
	 *
	 * @var string
	 */
	public const INTENT_SERVICE = 'service';

	/**
	 * The gate refused because no lawful basis permits the send.
	 *
	 * @var string
	 */
	public const REASON_NO_CONSENT = 'no_consent';

	/**
	 * The gate refused because the customer is in dunning.
	 *
	 * @var string
	 */
	public const REASON_SUPPRESSED = 'suppressed_dunning';

	/**
	 * The gate refused because the BRP reported the contact deceased.
	 *
	 * @var string
	 */
	public const REASON_DECEASED = 'deceased';

	/**
	 * Lawful-basis values that are recorded on a ConsentRecord but do
	 * NOT permit a marketing send. The list is consulted explicitly so
	 * an audit-log line surfaces every blocked "imported" send.
	 *
	 * @var array<int, string>
	 */
	private const LAWFUL_BASIS_UNSATISFYING = ['imported'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (lazy OR resolve).
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param SegmentService $segmentService Segment member projection.
	 * @param LoggerInterface $logger Logger.
	 * @param SegmentSignalService $signals Derived signals, for the dunning state.
	 * @param IntegriqMarketingConsent $integriq The consent question after the cutover.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param DeceasedContactCheck|null $deceased Refuses every send to a deceased contact; null skips it.
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private SegmentService $segmentService,
		private LoggerInterface $logger,
		private SegmentSignalService $signals,
		private IntegriqMarketingConsent $integriq,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly ?DeceasedContactCheck $deceased = null,
	) {
	}//end __construct()

	/**
	 * Whether this send may go out at all, and why not when it may not.
	 *
	 * One gate, two reasons. Consent answers whether the tenant is allowed
	 * to mail this contact; suppression answers whether it should right
	 * now. They are asked here together rather than in two engines, because
	 * a second rule engine beside the consent gate is a second place to
	 * forget a rule, and forgetting one of these is a mailing to somebody
	 * who is being chased for money.
	 *
	 * @param string $contactId Contact UUID or slug.
	 * @param string $channel "email" or "sms".
	 * @param string $intent `promotional` or `service`.
	 * @param string|null $listId The list, when the send is list-scoped.
	 *
	 * @return array{allowed: bool, reason: string} `reason` is empty when allowed,
	 *         otherwise `deceased`, `no_consent` or `suppressed_dunning`.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function permitsSend(string $contactId, string $channel, string $intent = self::INTENT_PROMOTIONAL, ?string $listId = null): array {
		// No intent reaches a person the BRP reported deceased, not even a service message.
		if ($this->deceased?->isDeceased(contactId: $contactId) === true) {
			return ['allowed' => false, 'reason' => self::REASON_DECEASED];
		}

		$request = new SendPermitRequest(contactId: $contactId, channel: $channel, intent: $intent, listId: $listId);
		if ($this->integriq->isActive() === true) {
			return $this->permitsSendViaIntegriq(request: $request);
		}

		if ($this->hasRequestedConsent(request: $request) === false) {
			return ['allowed' => false, 'reason' => self::REASON_NO_CONSENT];
		}

		return $this->suppressionVerdict(request: $request);
	}//end permitsSend()

	/**
	 * The send gate after the cutover: integriq answers the consent
	 * question; a bounce and the dunning state stay pipelinq's own and are
	 * asked after it.
	 *
	 * @param SendPermitRequest $request The send asked about.
	 *
	 * @return array{allowed: bool, reason: string}
	 */
	private function permitsSendViaIntegriq(SendPermitRequest $request): array {
		[$category, $requiresConsent] = $this->integriq->categoryFor(intent: $request->intent);
		$decision = $this->integriq->decide(
			contactId: $request->contactId,
			channel: strtolower(trim($request->channel)),
			category: $category,
			requiresConsent: $requiresConsent,
			listId: $request->listId
		);
		if ($decision['send'] === false || $this->isBounceWithdrawnFor(request: $request) === true) {
			return ['allowed' => false, 'reason' => self::REASON_NO_CONSENT];
		}

		return $this->suppressionVerdict(request: $request);
	}//end permitsSendViaIntegriq()

	/**
	 * Whether pipelinq withdrew the asked-about contact for a bounce.
	 *
	 * @param SendPermitRequest $request The send asked about.
	 *
	 * @return bool True when a channel or list record was withdrawn for a bounce.
	 */
	private function isBounceWithdrawnFor(SendPermitRequest $request): bool {
		return $this->isBounceWithdrawn(contactId: $request->contactId, channel: $request->channel, listId: $request->listId);
	}//end isBounceWithdrawnFor()

	/**
	 * Whether pipelinq's own ConsentRecord permits the send: the channel
	 * record, or the list record for a list-scoped send.
	 *
	 * @param SendPermitRequest $request The send asked about.
	 *
	 * @return bool True when the record permits it.
	 */
	private function hasRequestedConsent(SendPermitRequest $request): bool {
		$hasConsent = $this->hasConsentForChannel(contactId: $request->contactId, channel: $request->channel);
		if ($request->isListScoped() === true) {
			$hasConsent = $this->hasConsentForList(contactId: $request->contactId, listId: (string)$request->listId, channel: $request->channel);
		}

		return $hasConsent;
	}//end hasRequestedConsent()

	/**
	 * The verdict for a send that has consent: refused when suppressed,
	 * allowed otherwise.
	 *
	 * @param SendPermitRequest $request The send asked about.
	 *
	 * @return array{allowed: bool, reason: string}
	 */
	private function suppressionVerdict(SendPermitRequest $request): array {
		if ($this->isSuppressed(contactId: $request->contactId, intent: $request->intent) === true) {
			return ['allowed' => false, 'reason' => self::REASON_SUPPRESSED];
		}

		return ['allowed' => true, 'reason' => ''];
	}//end suppressionVerdict()

	/**
	 * Whether a promotional send to this contact is suppressed.
	 *
	 * A service message is never suppressed. An invoice reminder, a
	 * delivery notice and a password reset all have to reach a late payer,
	 * and the whole point of suppression is that the promotion does not.
	 *
	 * @param string $contactId Contact UUID or slug.
	 * @param string $intent `promotional` or `service`.
	 *
	 * @return bool True when the send is skipped.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	public function isSuppressed(string $contactId, string $intent = self::INTENT_PROMOTIONAL): bool {
		if ($intent !== self::INTENT_PROMOTIONAL) {
			return false;
		}

		if ($this->appConfig->getValueBool(AppIdentity::APP_ID, 'marketing.suppress_late_payers', true) === false) {
			return false;
		}

		$state = $this->signals->dunningStateForContact(contactId: $contactId);
		if ($state === null) {
			return false;
		}

		return in_array($state, $this->suppressingStates(), true);
	}//end isSuppressed()

	/**
	 * The dunning states a promotional send is suppressed on.
	 *
	 * @return array<int, string> The configured states, or the default pair.
	 */
	private function suppressingStates(): array {
		$raw = trim($this->appConfig->getValueString(AppIdentity::APP_ID, 'marketing.suppression_states', ''));
		if ($raw === '') {
			return SegmentSignalService::SUPPRESSING_DUNNING_STATES;
		}

		$states = [];
		foreach (explode(',', $raw) as $state) {
			$state = strtolower(trim($state));
			if ($state !== '') {
				$states[] = $state;
			}
		}

		if ($states === []) {
			return SegmentSignalService::SUPPRESSING_DUNNING_STATES;
		}

		return $states;
	}//end suppressingStates()

	/**
	 * Check every member of a Segment for a usable ConsentRecord on the
	 * requested channel.
	 *
	 * Returns a triple:
	 *
	 * - `compliant` (bool) — true when no member is missing consent.
	 * - `missingConsent` (string[]) — contactIds without a usable record.
	 * - `missingCount` (int) — convenience count of the above.
	 *
	 * Members without a contactId are conservatively treated as
	 * missing-consent (they cannot be matched to a ConsentRecord row, so
	 * the fail-safe rule applies). When SegmentService returns an empty
	 * recipient set (segment not found, OR unreachable, etc.) the result
	 * is `compliant: true, missingCount: 0` — there's nothing to send.
	 *
	 * @param string $segmentId Segment UUID or slug.
	 * @param string $channel "email" or "sms".
	 * @param string $intent `promotional` or `service`; a service message is never suppressed.
	 *
	 * @return array{compliant: bool, missingConsent: array<int, string>, missingCount: int, suppressed: array<int, string>, suppressedCount: int}
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	public function checkSegmentCompliance(string $segmentId, string $channel, string $intent = self::INTENT_PROMOTIONAL): array {
		$channel = strtolower(trim($channel));
		$members = $this->segmentService->getMembersForBlast(segmentId: $segmentId);
		$run = new SegmentConsentRun(channel: $channel, intent: $intent);
		if ($members === []) {
			return $run->result();
		}

		if ($this->integriq->isActive() === true) {
			// One question per 500 members, not one per contact.
			return $this->segmentComplianceViaIntegriq(members: $members, run: $run);
		}

		foreach ($members as $member) {
			$this->checkMemberConsent(member: $member, run: $run);
		}

		return $run->result();
	}//end checkSegmentCompliance()

	/**
	 * Check one Segment member against pipelinq's own ConsentRecord.
	 *
	 * @param array<string, mixed> $member The member.
	 * @param SegmentConsentRun    $run    The check in progress.
	 *
	 * @return void
	 */
	private function checkMemberConsent(array $member, SegmentConsentRun $run): void {
		$contactId = (string)($member['contactId'] ?? '');
		if ($contactId === '') {
			// Members without a stable contactId cannot be matched to
			// a ConsentRecord — fail safe, treat as missing.
			$run->missing(contactId: '');
			return;
		}

		if ($this->hasConsentForChannel(contactId: $contactId, channel: $run->channel) === false) {
			$run->missing(contactId: $contactId);
			return;
		}

		if ($this->isSuppressed(contactId: $contactId, intent: $run->intent) === true) {
			$run->suppressed(contactId: $contactId);
		}
	}//end checkMemberConsent()

	/**
	 * The segment check after the cutover: one question to integriq per 500 members.
	 *
	 * A refusal or a bounce counts as missing consent, dunning as suppressed,
	 * and every allowed member gets integriq's link for the delivery.
	 *
	 * @param array<int, array<string, mixed>> $members The segment members.
	 * @param SegmentConsentRun                $run     The check: channel, intent and findings.
	 *
	 * @return array{
	 *     compliant: bool,
	 *     missingConsent: array<int, string>,
	 *     missingCount: int,
	 *     suppressed: array<int, string>,
	 *     suppressedCount: int,
	 *     unsubscribe: array<string, string>
	 * } The segment check plus integriq's link per allowed member.
	 *
	 * @spec openspec/changes/archive/2026-11-28-opt-out-before-send/specs/consent-in-integriq/spec.md#requirement-pipelinq-asks-integriq-before-every-non-exempt-message-req-cii-002
	 */
	private function segmentComplianceViaIntegriq(array $members, SegmentConsentRun $run): array {
		[$category, $requiresConsent] = $this->integriq->categoryFor(intent: $run->intent);
		$run->useDecisions(
			decisions: $this->integriq->decideMembers(members: $members, channel: $run->channel, category: $category, requiresConsent: $requiresConsent)
		);

		foreach ($members as $member) {
			$this->applyMemberDecision(member: $member, run: $run);
		}

		return $run->resultWithLinks();
	}//end segmentComplianceViaIntegriq()

	/**
	 * Apply integriq's decision for one member: a refusal or a bounce is
	 * missing consent, dunning is suppressed, and an allowed member keeps
	 * integriq's link for the delivery.
	 *
	 * @param array<string, mixed> $member The member.
	 * @param SegmentConsentRun    $run    The check in progress.
	 *
	 * @return void
	 */
	private function applyMemberDecision(array $member, SegmentConsentRun $run): void {
		$contactId = (string)($member['contactId'] ?? '');
		$decision = $run->decisionFor(contactId: $contactId);
		if ($contactId === '' || $decision['send'] === false || $this->isBounceWithdrawn(contactId: $contactId, channel: $run->channel) === true) {
			$run->missing(contactId: $contactId);
			return;
		}

		$run->link(contactId: $contactId, url: (string)($decision['unsubscribe']['url'] ?? ''));
		if ($this->isSuppressed(contactId: $contactId, intent: $run->intent) === true) {
			$run->suppressed(contactId: $contactId);
		}
	}//end applyMemberDecision()

	/**
	 * Run every pre-send compliance check for one Blast in a single call.
	 *
	 * Convenience entry point for the blast-send path used by
	 * BlastService (member 04) and the blast controller (member 06) —
	 * it runs `validateTemplate()` over the supplied template payload
	 * and `checkSegmentCompliance()` over the supplied segment + channel,
	 * returning a structured `{ valid, templateError, segmentCompliance }`
	 * triple. Centralising the template-then-segment sequence here keeps
	 * every caller honest about the order: never queue a Blast whose
	 * template did not pass `validateTemplate()` first.
	 *
	 * Empty segment + empty template short-circuit to `valid: true` so
	 * downstream "what would block this blast?" preview endpoints can
	 * call the method without first proving they have data.
	 *
	 * @param string $segmentId Segment UUID / slug.
	 * @param array<string, mixed> $template CampaignTemplate payload.
	 * @param string $channel "email" or "sms".
	 * @param string $intent `promotional` or `service`; a service message is never suppressed.
	 *
	 * @return array<string, mixed> Preflight triple — see
	 *                              `validateTemplate()` / `checkSegmentCompliance()`
	 *                              for the field shapes.
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
	 */
	public function preflightBlast(string $segmentId, array $template, string $channel, string $intent = self::INTENT_PROMOTIONAL): array {
		$templateError = $this->validateTemplate(templateData: $template, channel: $channel);
		$segmentCheck = $this->checkSegmentCompliance(segmentId: $segmentId, channel: $channel, intent: $intent);

		$valid = ($templateError === null && $segmentCheck['compliant'] === true);

		return [
			'valid' => $valid,
			'templateError' => $templateError,
			'segmentCompliance' => $segmentCheck,
		];
	}//end preflightBlast()

	/**
	 * Return whether a Contact has a usable ConsentRecord on the channel.
	 *
	 * True iff a ConsentRecord exists for `(contactId, channel)` whose
	 * `lawfulBasis` is one of `consent`, `legitimate-interest`,
	 * `contract` AND whose `withdrawnAt` is empty. Any failure
	 * resolving the record returns false — the caller blocks the send.
	 *
	 * @param string $contactId Contact UUID / slug.
	 * @param string $channel "email" or "sms".
	 *
	 * @return bool True when the channel is gated open for this contact.
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
	 */
	public function hasConsentForChannel(string $contactId, string $channel): bool {
		$channel = strtolower(trim($channel));
		if ($contactId === '' || $channel === '') {
			return false;
		}

		if ($this->integriq->isActive() === true) {
			$decision = $this->integriq->decide(
				contactId: $contactId,
				channel: $channel,
				category: IntegriqConsentClient::CATEGORY_MARKETING,
				requiresConsent: true
			);
			return ($decision['send'] === true && $this->isBounceWithdrawn(contactId: $contactId, channel: $channel, listId: null) === false);
		}

		$record = $this->findConsentRecord(key: new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: null));
		return $this->recordPermitsSend(record: $record, contactId: $contactId, channel: $channel);
	}//end hasConsentForChannel()

	/**
	 * Whether one mailing list may be sent to this contact.
	 *
	 * Reads the list-scoped ConsentRecord, the one a confirmed subscription
	 * or a soft opt-in import wrote. A channel-wide record does NOT open a
	 * list and a list record does NOT open the channel: the two scopes are
	 * separate gates in one ledger.
	 *
	 * @param string $contactId Contact UUID / slug, or the address a public
	 *                          signup was recorded under.
	 * @param string $listId MailingList UUID / slug.
	 * @param string $channel "email" or "sms".
	 *
	 * @return bool True when the list is gated open for this contact.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-pending-subscription-never-receives-a-blast
	 */
	public function hasConsentForList(string $contactId, string $listId, string $channel = 'email'): bool {
		$channel = strtolower(trim($channel));
		if ($contactId === '' || $listId === '' || $channel === '') {
			return false;
		}

		if ($this->integriq->isActive() === true) {
			$decision = $this->integriq->decide(
				contactId: $contactId,
				channel: $channel,
				category: IntegriqConsentClient::CATEGORY_MARKETING,
				requiresConsent: true,
				listId: $listId
			);
			return ($decision['send'] === true && $this->isBounceWithdrawn(contactId: $contactId, channel: $channel, listId: $listId) === false);
		}

		$record = $this->findConsentRecord(key: new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: $listId));
		return $this->recordPermitsSend(record: $record, contactId: $contactId, channel: $channel);
	}//end hasConsentForList()

	/**
	 * Whether pipelinq withdrew the contact for a bounce. A bounce stays pipelinq's own.
	 *
	 * @param string      $contactId Contact UUID / slug.
	 * @param string      $channel   The channel.
	 * @param string|null $listId    The list, when the send is list-scoped.
	 *
	 * @return bool True when a channel or list record was withdrawn for a bounce.
	 *
	 * @spec openspec/changes/archive/2026-11-28-opt-out-before-send/specs/consent-in-integriq/spec.md#requirement-pipelinq-s-consent-records-are-migrated-into-integriq-once-req-cii-001
	 */
	private function isBounceWithdrawn(string $contactId, string $channel, ?string $listId = null): bool {
		$channel = strtolower(trim($channel));
		$records = [$this->findConsentRecord(key: new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: null))];
		if ($listId !== null && $listId !== '') {
			$records[] = $this->findConsentRecord(key: new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: $listId));
		}

		foreach ($records as $record) {
			$withdrawn = trim((string)($record['withdrawnAt'] ?? ''));
			$reason = (string)($record['withdrawnReason'] ?? '');
			if ($withdrawn !== '' && in_array($reason, IntegriqMarketingConsent::BOUNCE_REASONS, true) === true) {
				return true;
			}
		}

		return false;
	}//end isBounceWithdrawn()

	/**
	 * Whether a ConsentRecord, as stored, permits a marketing send.
	 *
	 * Shared by the channel-wide and the list-scoped gate so the two can
	 * never drift: a basis that stops permitting a send in one of them stops
	 * in both, which is the property a consent ledger has to have.
	 *
	 * @param array<string, mixed>|null $record The record, or null.
	 * @param string $contactId Contact id, for the audit line.
	 * @param string $channel Channel, for the audit line.
	 *
	 * @return bool True when the record permits a send.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Sequential guard clauses over one record; extraction adds no clarity.
	 */
	private function recordPermitsSend(?array $record, string $contactId, string $channel): bool {
		if ($record === null) {
			return false;
		}

		$lawfulBasis = strtolower(trim((string)($record['lawfulBasis'] ?? '')));
		if ($this->lawfulBasisPermitsSend(lawfulBasis: $lawfulBasis, record: $record, contactId: $contactId, channel: $channel) === false) {
			return false;
		}

		return $this->isWithdrawnRecord(record: $record) === false;
	}//end recordPermitsSend()

	/**
	 * Whether the record's lawful basis authorises a marketing send (blocks are logged).
	 *
	 * @param string $lawfulBasis The normalised lawful basis.
	 * @param array<string, mixed> $record The consent record.
	 * @param string $contactId The contact id.
	 * @param string $channel The channel.
	 *
	 * @return bool True when the basis permits the send.
	 */
	private function lawfulBasisPermitsSend(string $lawfulBasis, array $record, string $contactId, string $channel): bool {
		if ($lawfulBasis === '') {
			return false;
		}

		if (in_array($lawfulBasis, self::LAWFUL_BASIS_UNSATISFYING, true) === true) {
			// ADR-005 fail-safe: "imported" rows are recorded for
			// GDPR audit purposes but cannot themselves authorise a
			// marketing dispatch. Log the block so the operator sees
			// why the contact was excluded.
			$this->logger->info(
				'ComplianceService.recordPermitsSend: blocked — lawfulBasis "imported" does not permit marketing sends',
				['contactId' => $contactId, 'channel' => $channel]
			);
			return false;
		}

		if (in_array($lawfulBasis, self::LAWFUL_BASIS_ALLOWED, true) === false) {
			return false;
		}

		return $this->softOptInSatisfied(lawfulBasis: $lawfulBasis, record: $record, contactId: $contactId, channel: $channel);
	}//end lawfulBasisPermitsSend()

	/**
	 * Whether a soft opt-in has the objection recorded (always true for other bases; a block is logged).
	 *
	 * @param string $lawfulBasis The normalised lawful basis.
	 * @param array<string, mixed> $record The consent record.
	 * @param string $contactId The contact id.
	 * @param string $channel The channel.
	 *
	 * @return bool True unless a soft opt-in lacks the recorded objection.
	 */
	private function softOptInSatisfied(string $lawfulBasis, array $record, string $contactId, string $channel): bool {
		if ($lawfulBasis === self::LAWFUL_BASIS_SOFT_OPT_IN && $this->objectionWasOffered(record: $record) === false) {
			// A soft opt-in stands on the objection having been offered.
			// Without that recorded there is nothing to show a regulator,
			// so the basis fails its own check rather than being trusted.
			$this->logger->info(
				'ComplianceService.recordPermitsSend: blocked — soft opt-in needs the objection recorded in evidence',
				['contactId' => $contactId, 'channel' => $channel]
			);
			return false;
		}

		return true;
	}//end softOptInSatisfied()

	/**
	 * Whether a record's evidence states that an objection was offered.
	 *
	 * @param array<string, mixed> $record The ConsentRecord payload.
	 *
	 * @return bool True when the evidence records the offer.
	 */
	private function objectionWasOffered(array $record): bool {
		$evidence = ($record['evidence'] ?? null);
		if (is_array($evidence) === false) {
			return false;
		}

		return (bool)($evidence['objectionOffered'] ?? false);
	}//end objectionWasOffered()

	/**
	 * Record consent for one contact on one mailing list.
	 *
	 * Written by SubscriptionService when a confirmation link verifies, when
	 * a soft opt-in import runs, and when the preference centre is saved.
	 * An existing record for the same (contact, channel, list) is reopened
	 * rather than duplicated, so a person who leaves and comes back has one
	 * row with a readable history instead of two that disagree.
	 *
	 * @param string $contactId Contact UUID / slug, or the address a public
	 *                          signup was recorded under.
	 * @param string $listId MailingList UUID / slug.
	 * @param string $channel "email" or "sms".
	 * @param string $lawfulBasis GDPR Art. 6 basis.
	 * @param string $consentSource How the ground was established.
	 * @param array<string, mixed> $evidence What was shown and when.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-confirmation-token-is-verified-before-a-subscription-is-confirmed
	 */
	public function recordListConsent(
		string $contactId,
		string $listId,
		string $channel,
		string $lawfulBasis,
		string $consentSource,
		array $evidence,
	): void {
		$channel = strtolower(trim($channel));
		if ($contactId === '' || $listId === '' || $channel === '') {
			return;
		}

		$key = new ConsentRecordKey(contactId: $contactId, channel: $channel, listId: $listId);
		if ($this->integriqRecordedListConsent(key: $key, lawfulBasis: $lawfulBasis, consentSource: $consentSource, evidence: $evidence) === true) {
			// Integriq holds it now; pipelinq writes no consentRecord.
			return;
		}

		$this->storeListConsent(key: $key, lawfulBasis: $lawfulBasis, consentSource: $consentSource, evidence: $evidence);
	}//end recordListConsent()

	/**
	 * Hand the list consent to integriq when it is active; true when integriq took it.
	 *
	 * @param ConsentRecordKey $key The contact, channel and list.
	 * @param string $lawfulBasis The lawful basis.
	 * @param string $consentSource The consent source.
	 * @param array<string, mixed> $evidence The consent evidence.
	 *
	 * @return bool True when integriq recorded the consent.
	 */
	private function integriqRecordedListConsent(ConsentRecordKey $key, string $lawfulBasis, string $consentSource, array $evidence): bool {
		return $this->integriq->isActive() === true
			&& $this->integriq->recordListConsent(
				contactId: $key->contactId,
				listId: (string)$key->listId,
				channel: $key->channel,
				lawfulBasis: $lawfulBasis,
				source: $consentSource,
				evidence: $evidence
			) === true;
	}//end integriqRecordedListConsent()

	/**
	 * Create or reopen the pipelinq consentRecord for a list.
	 *
	 * @param ConsentRecordKey $key The contact, channel and list.
	 * @param string $lawfulBasis The lawful basis.
	 * @param string $consentSource The consent source.
	 * @param array<string, mixed> $evidence The consent evidence.
	 *
	 * @return void
	 */
	private function storeListConsent(ConsentRecordKey $key, string $lawfulBasis, string $consentSource, array $evidence): void {
		$now = gmdate('Y-m-d\TH:i:s\Z');
		$record = $this->findConsentRecord(key: $key);
		$payload = ($record ?? ['softBounceCount' => 0]);
		$payload['contactId'] = $key->contactId;
		$payload['channel'] = $key->channel;
		$payload['listId'] = $key->listId;
		$payload['lawfulBasis'] = $lawfulBasis;
		$payload['consentSource'] = $consentSource;
		$payload['consentedAt'] = $now;
		$payload['evidence'] = $evidence;

		// Reopening: the keys are REMOVED, not blanked. `withdrawnAt` is a
		// date-time and `withdrawnReason` an enum, and an empty string is a
		// valid value for neither, so blanking them fails schema validation
		// and the write is lost.
		unset($payload['withdrawnAt'], $payload['withdrawnReason']);

		$this->persistReopenedConsent(payload: $payload, record: $record);
	}//end storeListConsent()

	/**
	 * Persist a list consent, updating the existing record when there is one.
	 *
	 * @param array<string, mixed> $payload The consent payload.
	 * @param array<string, mixed>|null $record The existing record, if any.
	 *
	 * @return void
	 */
	private function persistReopenedConsent(array $payload, array|null $record): void {
		if ($record === null) {
			$this->persistConsentObject(payload: $payload, id: null);
			return;
		}

		$this->persistConsentObject(payload: $payload, id: $this->extractObjectId(payload: $record));
	}//end persistReopenedConsent()


	/**
	 * Look up a ConsentRecord by (contactId, channel, list scope).
	 *
	 * The list scope is matched EXACTLY rather than loosely. `null` finds
	 * only the channel-wide record, the one with no `listId`, which is what
	 * the Segment path has always consulted; a string finds only that list's
	 * record. Taking the first row that matched (contactId, channel) would
	 * have let a list-scoped record answer for the whole channel the moment
	 * mailing lists shipped, which is exactly the regression this argument
	 * exists to prevent.
	 *
	 * @param ConsentRecordKey $key Contact, channel ("email" or "sms") and
	 *                              list id, or no list for the channel-wide
	 *                              record.
	 *
	 * @return array<string, mixed>|null Record array or null.
	 */
	private function findConsentRecord(ConsentRecordKey $key): ?array {
		foreach ($this->consentRecordCandidates(key: $key) as $row) {
			$array = $this->toArray(value: $row);
			if ($key->matches(row: $array) === true) {
				return $array;
			}
		}

		return null;
	}//end findConsentRecord()

	/**
	 * The ConsentRecord rows OpenRegister returns for a key's contact and
	 * channel; none when the store is not configured or the lookup fails.
	 *
	 * @param ConsentRecordKey $key The record asked for.
	 *
	 * @return iterable<mixed> The candidate rows.
	 */
	private function consentRecordCandidates(ConsentRecordKey $key): iterable {
		$target = $this->objectTarget(register: $this->getRegisterSlug(), schema: $this->getConsentRecordSchemaSlug());
		if ($target === null) {
			return [];
		}

		[$register, $schema, $objectService] = $target;

		return $this->queryConsentRows(objectService: $objectService, filters: $key->filters(register: $register, schema: $schema));
	}//end consentRecordCandidates()

	/**
	 * Run the ConsentRecord query; a failing query is logged and gives no rows.
	 *
	 * @param object                $objectService The OpenRegister ObjectService.
	 * @param array<string, string> $filters       The filters, contact and channel first.
	 *
	 * @return iterable<mixed> The rows.
	 */
	private function queryConsentRows(object $objectService, array $filters): iterable {
		try {
			return ($objectService->findAll(
				config: ['filters' => $filters]
			) ?? []);
		} catch (Throwable $e) {
			$this->logConsentLookupFailure(filters: $filters, error: $e);
			return [];
		}
	}//end queryConsentRows()

	/**
	 * Log a ConsentRecord query that failed.
	 *
	 * @param array<string, string> $filters The filters of the failed query.
	 * @param Throwable             $error   What the query threw.
	 *
	 * @return void
	 */
	private function logConsentLookupFailure(array $filters, Throwable $error): void {
		$this->logger->warning(
			'ComplianceService.findConsentRecord: findAll failed',
			[
				'contactId' => $filters['contactId'],
				'channel' => $filters['channel'],
				'exception' => $error->getMessage(),
			]
		);
	}//end logConsentLookupFailure()

	/**
	 * Resolve the ConsentRecord schema slug from app config.
	 *
	 * @return string Schema slug.
	 */
	private function getConsentRecordSchemaSlug(): string {
		$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'consent_record_schema', '');
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_CONSENT_RECORD_SCHEMA_SLUG;
	}//end getConsentRecordSchemaSlug()

	/**
	 * Extract the canonical id from an OpenRegister entity payload.
	 *
	 * @param array<string, mixed> $payload Entity payload.
	 *
	 * @return string Identifier or empty string.
	 */
	private function extractObjectId(array $payload): string {
		$own = $this->firstFilled(fields: $payload, keys: ['id', 'uuid', 'slug']);
		if ($own !== '' || is_array($payload['@self'] ?? null) === false) {
			return $own;
		}

		return $this->firstFilled(fields: $payload['@self'], keys: ['uuid', 'id', 'slug']);
	}//end extractObjectId()

	/**
	 * The first of the keys whose value is a non-empty scalar, as a string.
	 *
	 * @param array<array-key, mixed> $fields The fields.
	 * @param list<string>            $keys   The keys, in order.
	 *
	 * @return string The value, or '' when none holds one.
	 */
	private function firstFilled(array $fields, array $keys): string {
		foreach ($keys as $key) {
			$value = $fields[$key] ?? null;
			if (is_scalar($value) === true && (string)$value !== '') {
				return (string)$value;
			}
		}

		return '';
	}//end firstFilled()
}//end class
