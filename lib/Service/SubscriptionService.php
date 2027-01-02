<?php

/**
 * Pipelinq SubscriptionService.
 *
 * Owns what happens to a `subscription`: a public signup mints a pending
 * membership and mails a signed confirmation link, the link confirms it and
 * writes the consent ledger, and a first-party unsubscribe closes it again.
 * The soft opt-in import and the preference centre are the two other doors
 * into the same state machine.
 *
 * The `state` transitions themselves are declared on the schema as an
 * `x-openregister-lifecycle` and enforced by OpenRegister (ADR-031). What
 * lives here is everything the schema grammar cannot express: verifying an
 * HMAC signature and comparing a nonce against a stored digest, sending a
 * message to someone who has no Nextcloud account, and writing the second
 * object that records why the membership is lawful.
 *
 * Every OpenRegister call passes `_rbac: false` and `_multitenancy: false`,
 * because the endpoints that drive this service run with no session at all.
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
 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\SubscriptionServiceInterface;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawalRequest;
use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;
use OCA\Pipelinq\Service\Support\SubscriptionContactKey;
use OCP\IL10N;
use OCP\Mail\IMailer;
use Override;
use Psr\Log\LoggerInterface;

/**
 * SubscriptionService — subscribe, confirm, unsubscribe and preferences.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     One membership lifecycle end to
 *  end; splitting it would put the token check, the state change and the consent
 *  write in three files that may only ever be called in one order.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Guard-heavy but flat: every
 *  public method fails closed on its own preconditions before touching a row.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the token primitive, the
 *  list a membership belongs to, the consent ledger it writes and the mailer that
 *  carries the link; each is the sole collaborator for one step.
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
 */
class SubscriptionService implements SubscriptionServiceInterface {
	use SubscriptionContactKey;

	/**
	 * A membership awaiting its confirmation link; see SubscriptionState, kept here for existing callers.
	 *
	 * @var string
	 */
	public const STATE_PENDING = SubscriptionState::PENDING;

	/**
	 * A membership that may receive a mailing; see SubscriptionState, kept here for existing callers.
	 *
	 * @var string
	 */
	public const STATE_CONFIRMED = SubscriptionState::CONFIRMED;

	/**
	 * A membership the subscriber ended; see SubscriptionState, kept here for existing callers.
	 *
	 * @var string
	 */
	public const STATE_UNSUBSCRIBED = SubscriptionState::UNSUBSCRIBED;

	/**
	 * A membership whose address stopped accepting mail; see SubscriptionState, kept here for existing callers.
	 *
	 * @var string
	 */
	public const STATE_BOUNCED = SubscriptionState::BOUNCED;

	/**
	 * Default Subscription schema slug, matching the register fragment.
	 *
	 * @var string
	 */
	private const DEFAULT_SUBSCRIPTION_SCHEMA_SLUG = 'subscription';

	/**
	 * The channel a mailing list sends on. Lists are email-only for now;
	 * the SMS and WhatsApp channels have their own consent surface in
	 * `80-whatsapp-sms-channel.json`.
	 *
	 * @var string
	 */
	private const CHANNEL = 'email';

	/**
	 * The transitions the `subscription` schema declares, mirrored here so
	 * the service can refuse an illegal state change before it writes a
	 * consent record for one.
	 *
	 * OpenRegister's lifecycle listener is the authority: it validates the
	 * same graph on save and rejects anything this mirror lets through. The
	 * mirror exists because the consent ledger is written alongside the
	 * transition, and discovering the refusal after that write would leave
	 * a record for a membership that never changed.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const TRANSITIONS = [
		'confirm' => [self::STATE_PENDING],
		'unsubscribe' => [self::STATE_PENDING, self::STATE_CONFIRMED, self::STATE_BOUNCED],
		'resubscribe' => [self::STATE_UNSUBSCRIBED],
		'markBounced' => [self::STATE_PENDING, self::STATE_CONFIRMED],
	];

	/**
	 * The state each transition lands in.
	 *
	 * @var array<string, string>
	 */
	private const TRANSITION_TARGETS = [
		'confirm' => self::STATE_CONFIRMED,
		'unsubscribe' => self::STATE_UNSUBSCRIBED,
		'resubscribe' => self::STATE_PENDING,
		'markBounced' => self::STATE_BOUNCED,
	];

	/**
	 * Constructor.
	 *
	 * @param ConfiguredListObjectStoreInterface $store Register-scoped, session-free object access.
	 * @param ListTokenService $tokens Signed-link minting and verification.
	 * @param MailingListService $lists The lists memberships belong to.
	 * @param ComplianceService $compliance The consent ledger.
	 * @param IMailer $mailer Nextcloud mailer.
	 * @param IL10N $l10n Localisation for the subscriber-facing mail.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
	 */
	public function __construct(
		private ConfiguredListObjectStoreInterface $store,
		private ListTokenService $tokens,
		private MailingListService $lists,
		private ComplianceService $compliance,
		private IMailer $mailer,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a public subscribe.
	 *
	 * Answers `accepted` whether the address was new, already pending or
	 * already confirmed, so the endpoint cannot be used to test whether an
	 * address is on a list. A filled honeypot is discarded and answered the
	 * same way. Only an unusable list or a malformed address answers
	 * differently, and neither of those reveals anything about a person.
	 *
	 * @param string $listId MailingList UUID or slug.
	 * @param string $email The address that wants to subscribe.
	 * @param string $honeypot The decoy field; a non-empty value is a bot.
	 * @param string|null $contactId Known contact, when the caller has one.
	 *
	 * @return array{status: string} `accepted`, `not-found` or `invalid`.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
	 */
	#[Override]
	public function subscribe(
		string $listId,
		string $email,
		string $honeypot = '',
		?string $contactId = null,
	): array {
		$list = $this->lists->getMailingListById(listId: $listId);
		if ($this->lists->acceptsPublicSignup(list: $list) === false) {
			return ['status' => 'not-found'];
		}

		$run = new ListSignupRun(listId: $listId, email: strtolower(trim($email)));
		$run->list = (array)$list;
		$run->contactId = $contactId;
		return $this->signupStatus(run: $run, honeypot: $honeypot);
	}//end subscribe()

	/**
	 * Screen the address of a public signup and start its confirmation.
	 *
	 * @param ListSignupRun $run      The signup, its list and contact set.
	 * @param string        $honeypot The decoy field; a non-empty value is a bot.
	 *
	 * @return array{status: string} `accepted` or `invalid`.
	 */
	private function signupStatus(ListSignupRun $run, string $honeypot): array {
		if ($this->mailer->validateMailAddress($run->email) === false) {
			return ['status' => 'invalid'];
		}

		if (trim($honeypot) !== '') {
			$this->logger->info(
				'SubscriptionService.subscribe: honeypot filled, discarding',
				['listId' => $run->listId, 'emailHash' => $this->tokens->hashAddress(address: $run->email)]
			);
			return ['status' => 'accepted'];
		}

		$run->existing = $this->findSubscription(listId: $run->listId, email: $run->email);
		$run->source = 'public-signup';
		$this->startConfirmation(run: $run);
		return ['status' => 'accepted'];
	}//end signupStatus()

	/**
	 * Confirm a membership from its signed link.
	 *
	 * Both checks must pass: the signature proves the link came from this
	 * instance unedited, and the nonce digest proves it is the link minted
	 * for this subscription and has not been spent. On success the digest
	 * is cleared, so the link cannot be replayed.
	 *
	 * @param string $token The signed confirmation token.
	 * @param string $ipAddress Caller address, hashed as opt-in evidence.
	 *
	 * @return array{status: string, list?: array<string, mixed>} `confirmed`
	 *         with the public list projection, or `invalid`.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-confirmation-token-is-verified-before-a-subscription-is-confirmed
	 */
	#[Override]
	public function confirm(string $token, string $ipAddress = ''): array {
		$payload = $this->tokens->verify(token: $token, purpose: ListTokenService::PURPOSE_CONFIRM);
		if ($payload === null) {
			return ['status' => 'invalid'];
		}

		$subscriptionId = (string)($payload['s'] ?? '');
		$subscription = $this->spendableSubscription(subscriptionId: $subscriptionId, nonce: (string)($payload['n'] ?? ''));
		if ($subscription === null) {
			return ['status' => 'invalid'];
		}

		$records = new SubscriptionRecords();
		$confirmed = $records->confirmed(subscription: $subscription, ipHash: $this->tokens->hashAddress(address: $ipAddress));
		if ($this->save(payload: $confirmed, id: $subscriptionId) === null) {
			return ['status' => 'invalid'];
		}

		$listId = (string)($confirmed['listId'] ?? '');
		$this->recordConsent(confirmed: $confirmed, evidence: $records->doubleOptInEvidence(confirmed: $confirmed, reference: $subscriptionId));
		$list = $this->lists->getMailingListById(listId: $listId);
		if ($list === null) {
			return ['status' => 'confirmed'];
		}

		return ['status' => 'confirmed', 'list' => $this->lists->publicProjection(list: $list)];
	}//end confirm()

	/**
	 * The membership a confirmation link may confirm, or null.
	 *
	 * Both checks must pass: the signature (already verified) proves the link
	 * came from this instance unedited, and the nonce digest proves it is the
	 * link minted for this subscription and has not been spent. The
	 * membership must also still be able to move to confirmed.
	 *
	 * @param string $subscriptionId The subscription id the link names.
	 * @param string $nonce          The nonce the link carries.
	 *
	 * @return array<string, mixed>|null The pending membership.
	 */
	private function spendableSubscription(string $subscriptionId, string $nonce): ?array {
		$subscription = $this->loadSubscription(id: $subscriptionId);
		if ($subscription === null || $nonce === '') {
			return null;
		}

		if ($this->nonceMatches(subscription: $subscription, nonce: $nonce) === false) {
			return null;
		}

		if ($this->canTransition(from: (string)($subscription['state'] ?? ''), action: 'confirm') === false) {
			return null;
		}

		return $subscription;
	}//end spendableSubscription()

	/**
	 * Whether a nonce is the one minted for this membership and not yet spent.
	 *
	 * @param array<string, mixed> $subscription The membership.
	 * @param string               $nonce        The nonce the link carries.
	 *
	 * @return bool True when the stored digest matches the nonce.
	 */
	private function nonceMatches(array $subscription, string $nonce): bool {
		$storedDigest = (string)($subscription['confirmTokenHash'] ?? '');
		if ($storedDigest === '') {
			return false;
		}

		return hash_equals($storedDigest, $this->tokens->digest(nonce: $nonce));
	}//end nonceMatches()

	/**
	 * Record the list consent of a membership confirmed from its link.
	 *
	 * @param array<string, mixed> $confirmed The confirmed record.
	 * @param array<string, mixed> $evidence  The double opt-in evidence.
	 *
	 * @return void
	 */
	private function recordConsent(array $confirmed, array $evidence): void {
		$this->compliance->recordListConsent(
			subject: [
				'contactId' => $this->contactKeyFor(subscription: $confirmed),
				'listId' => (string)($confirmed['listId'] ?? ''),
				'channel' => self::CHANNEL,
			],
			grounds: ['lawfulBasis' => 'consent', 'consentSource' => 'double-opt-in', 'evidence' => $evidence],
		);
	}//end recordConsent()

	/**
	 * Read what an unsubscribe link points at, without changing anything.
	 *
	 * The GET page renders this. It returns the list name and nothing that
	 * identifies the person beyond what the holder of the link already has.
	 *
	 * @param string $token The signed unsubscribe token.
	 *
	 * @return array{list: array<string, mixed>, state: string}|null Null when
	 *         the token or the membership is unusable.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-unsubscribe-is-first-party-and-takes-one-click
	 */
	#[Override]
	public function peekUnsubscribeToken(string $token): ?array {
		$subscription = $this->subscriptionForUnsubscribeToken(token: $token);
		if ($subscription === null) {
			return null;
		}

		$list = $this->lists->getMailingListById(listId: (string)($subscription['listId'] ?? ''));
		if ($list === null) {
			return null;
		}

		return [
			'list' => $this->lists->publicProjection(list: $list),
			'state' => (string)($subscription['state'] ?? ''),
		];
	}//end peekUnsubscribeToken()

	/**
	 * Act on an unsubscribe link.
	 *
	 * With `$global` set, every membership the contact holds is closed, not
	 * only the one the link names. A link whose subscription carries no
	 * contact id can only ever close its own membership, because there is
	 * nothing else to join the other lists on.
	 *
	 * @param string $token The signed unsubscribe token.
	 * @param bool $global Whether to leave every list at once.
	 * @param string $reason What the subscriber gave as the reason.
	 *
	 * @return array{status: string, count: int} `unsubscribed` with the number
	 *         of memberships closed, or `invalid`.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-unsubscribe-is-first-party-and-takes-one-click
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $global selects the documented
	 *  one-click-everything mode the RFC 8058 header and the footer link both
	 *  offer; it is the method's contract, not a toggle to split.
	 */
	#[Override]
	public function unsubscribeByToken(string $token, bool $global = false, string $reason = ''): array {
		$subscription = $this->subscriptionForUnsubscribeToken(token: $token);
		if ($subscription === null) {
			return ['status' => 'invalid', 'count' => 0];
		}

		$contactId = (string)($subscription['contactId'] ?? '');
		if ($global === true && $contactId !== '') {
			return ['status' => 'unsubscribed', 'count' => $this->globalUnsubscribe(contactId: $contactId, reason: $reason)];
		}

		$closed = $this->closeSubscription(subscription: $subscription, reason: $reason);
		if ($closed === false) {
			return ['status' => 'invalid', 'count' => 0];
		}

		return ['status' => 'unsubscribed', 'count' => 1];
	}//end unsubscribeByToken()

	/**
	 * Close one contact's membership of one list.
	 *
	 * @param string $listId MailingList UUID or slug.
	 * @param string $contactId Contact UUID or slug.
	 * @param string $reason What the subscriber or the operator gave.
	 *
	 * @return bool True when a membership was closed.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-unsubscribe-is-first-party-and-takes-one-click
	 */
	#[Override]
	public function unsubscribeFromList(string $listId, string $contactId, string $reason = ''): bool {
		foreach ($this->loadSubscriptions(filters: ['listId' => $listId, 'contactId' => $contactId]) as $subscription) {
			if ($this->closeSubscription(subscription: $subscription, reason: $reason) === true) {
				return true;
			}
		}

		return false;
	}//end unsubscribeFromList()

	/**
	 * Close every membership one contact holds.
	 *
	 * @param string $contactId Contact UUID or slug.
	 * @param string $reason What the subscriber gave as the reason.
	 *
	 * @return int The number of memberships closed.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-unsubscribe-is-first-party-and-takes-one-click
	 */
	#[Override]
	public function globalUnsubscribe(string $contactId, string $reason = ''): int {
		if ($contactId === '') {
			return 0;
		}

		$closed = 0;
		foreach ($this->loadSubscriptions(filters: ['contactId' => $contactId]) as $subscription) {
			if ($this->closeSubscription(subscription: $subscription, reason: $reason) === true) {
				$closed++;
			}
		}

		return $closed;
	}//end globalUnsubscribe()

	/**
	 * Add an existing customer to a soft opt-in list.
	 *
	 * Refused unless the list declares `soft` and the evidence records that
	 * an objection was offered. The refusal is the point: a soft opt-in
	 * whose ground cannot be shown is not a lawful basis, and letting the
	 * row exist would make it look like one.
	 *
	 * @param string $listId MailingList UUID or slug.
	 * @param string $contactId Contact UUID or slug.
	 * @param string $email The customer's address.
	 * @param array<string, mixed> $evidence Must carry `objectionOffered`
	 *                                       true, and may carry the wording
	 *                                       and the date it was offered.
	 *
	 * @return array{status: string, error?: string} `imported`, or `refused`
	 *         with the reason.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-soft-opt-in-records-its-ground-and-the-objection-offered
	 */
	#[Override]
	public function importSoftOptIn(string $listId, string $contactId, string $email, array $evidence): array {
		$list = $this->lists->getMailingListById(listId: $listId);
		$run = new ListSignupRun(listId: $listId, email: strtolower(trim($email)));
		$check = new SoftOptInCheck(mailer: $this->mailer);
		$refusal = ($check->listRefusal(list: $list) ?? $check->importRefusal(email: $run->email, evidence: $evidence));
		if ($refusal !== null) {
			return ['status' => 'refused', 'error' => $refusal];
		}

		$run->contactId = $contactId;
		return $this->storeSoftOptIn(run: $run, evidence: $evidence);
	}//end importSoftOptIn()

	/**
	 * Save an accepted soft opt-in and record its consent ground.
	 *
	 * @param ListSignupRun        $run      The import, its contact set.
	 * @param array<string, mixed> $evidence The objection evidence.
	 *
	 * @return array{status: string, error?: string} `imported`, or `refused` when it could not be saved.
	 */
	private function storeSoftOptIn(ListSignupRun $run, array $evidence): array {
		$run->existing = $this->findSubscription(listId: $run->listId, email: $run->email);
		$record = (new SubscriptionRecords())->softOptIn(run: $run);
		if ($this->save(payload: $record, id: $this->idOf(payload: $run->existing)) === null) {
			return ['status' => 'refused', 'error' => 'The subscription could not be saved'];
		}

		$this->compliance->recordListConsent(
			subject: ['contactId' => (string)$run->contactId, 'listId' => $run->listId, 'channel' => self::CHANNEL],
			grounds: [
				'lawfulBasis' => 'soft-opt-in',
				'consentSource' => 'soft-opt-in-import',
				'evidence' => array_merge(['mechanism' => 'soft-opt-in-import', 'recordedAt' => $record['confirmedAt']], $evidence),
			],
		);

		return ['status' => 'imported'];
	}//end storeSoftOptIn()

	/**
	 * Confirm one contact onto one list without a confirmation link.
	 *
	 * The caller has already proved the person's identity by another route
	 * that is at least as strong: today that is the preference centre, whose
	 * signed link only the holder of the mail can have. The membership is
	 * created when the contact did not hold one, which is what makes the
	 * preference centre able to ADD a list rather than only remove one.
	 *
	 * @param string $listId MailingList UUID or slug.
	 * @param string $contactId Contact UUID or slug.
	 * @param string $email The address every membership of this contact uses.
	 * @param string $source How the confirmation was reached.
	 *
	 * @return bool True when a membership was confirmed or created.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-the-preference-centre-shows-and-saves-a-subscribers-lists
	 */
	public function confirmForContact(
		string $listId,
		string $contactId,
		string $email,
		string $source = 'preference-centre',
	): bool {
		$list = $this->lists->getMailingListById(listId: $listId);
		if ($list === null || (string)($list['status'] ?? 'active') !== 'active') {
			return false;
		}

		$run = new ListSignupRun(listId: $listId, email: $email);
		$run->contactId = $contactId;
		$run->source = $source;
		return $this->confirmRun(run: $run);
	}//end confirmForContact()

	/**
	 * Confirm or create the contact's membership and record its consent.
	 *
	 * @param ListSignupRun $run The confirmation, its contact and source set.
	 *
	 * @return bool True when a membership was confirmed or created.
	 */
	private function confirmRun(ListSignupRun $run): bool {
		$filters = ['listId' => $run->listId, 'contactId' => $run->contactId];
		$run->existing = (array_values($this->loadSubscriptions(filters: $filters))[0] ?? null);
		$record = (new SubscriptionRecords())->forContact(run: $run);
		if ($record === null || $this->save(payload: $record, id: $this->idOf(payload: $run->existing)) === null) {
			return false;
		}

		$this->compliance->recordListConsent(
			subject: ['contactId' => (string)$run->contactId, 'listId' => $run->listId, 'channel' => self::CHANNEL],
			grounds: [
				'lawfulBasis' => 'consent',
				'consentSource' => $run->source,
				'evidence' => (new SubscriptionRecords())->contactEvidence(confirmed: $record),
			],
		);

		return true;
	}//end confirmRun()

	/**
	 * Resolve the Subscription schema slug from app config.
	 *
	 * @return string Schema slug.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
	 */
	public function getSubscriptionSchemaSlug(): string {
		return $this->store->schemaSlug(
			configKey: 'subscription_schema',
			default: self::DEFAULT_SUBSCRIPTION_SCHEMA_SLUG,
		);
	}//end getSubscriptionSchemaSlug()

	/**
	 * Whether the declared lifecycle allows an action from a state.
	 *
	 * @param string $from The current state.
	 * @param string $action The transition name.
	 *
	 * @return bool True when the transition is declared.
	 */
	private function canTransition(string $from, string $action): bool {
		$allowed = (self::TRANSITIONS[$action] ?? []);
		return in_array($from, $allowed, true);
	}//end canTransition()

	/**
	 * Create or refresh a pending membership and mail its link.
	 *
	 * An address that is already confirmed is left alone and sent nothing: a
	 * confirmed subscriber who submits the form again should not receive a link
	 * that could be forwarded to someone else.
	 *
	 * @param ListSignupRun $run The membership being started.
	 *
	 * @return void
	 */
	private function startConfirmation(ListSignupRun $run): void {
		if ($run->existing !== null && (string)($run->existing['state'] ?? '') === self::STATE_CONFIRMED) {
			return;
		}

		$nonce = $this->tokens->mintNonce();
		$record = (new SubscriptionRecords())->pending(run: $run, digest: $this->tokens->digest(nonce: $nonce));
		$saved = $this->save(payload: $record, id: $this->idOf(payload: $run->existing));
		if ($saved === null) {
			$this->logger->warning(
				'SubscriptionService.startConfirmation: subscription could not be saved',
				['listId' => $run->listId, 'emailHash' => $this->tokens->hashAddress(address: $run->email)]
			);
			return;
		}

		$subscriptionId = $this->idOf(payload: $saved);
		if ($subscriptionId === '') {
			return;
		}

		$this->sendConfirmationMail(run: $run, token: $this->tokens->signConfirmToken(subscriptionId: $subscriptionId, nonce: $nonce));
	}//end startConfirmation()

	/**
	 * Send the confirmation mail for a pending membership.
	 *
	 * A failure is logged and swallowed: the subscription stays pending and
	 * the endpoint answers exactly as it would have, because answering
	 * differently would say whether the address exists.
	 *
	 * @param ListSignupRun $run   The pending membership.
	 * @param string        $token The signed confirmation token.
	 *
	 * @return void
	 */
	private function sendConfirmationMail(ListSignupRun $run, string $token): void {
		$error = (new ConfirmationMail(mailer: $this->mailer, l10n: $this->l10n))->send(run: $run, confirmUrl: $this->tokens->confirmUrl(token: $token));
		if ($error !== null) {
			$this->logger->warning(
				'SubscriptionService.sendConfirmationMail: dispatch failed',
				['listName' => (string)($run->list['name'] ?? ''), 'exception' => $error]
			);
		}
	}//end sendConfirmationMail()

	/**
	 * Close one membership and record the withdrawal.
	 *
	 * @param array<string, mixed> $subscription The membership to close.
	 * @param string $reason What the subscriber gave as the reason.
	 *
	 * @return bool True when the membership moved to unsubscribed.
	 */
	private function closeSubscription(array $subscription, string $reason): bool {
		$state = (string)($subscription['state'] ?? '');
		if ($state === self::STATE_UNSUBSCRIBED) {
			// Already closed. Idempotent by design: an unsubscribe link is
			// clicked twice more often than once.
			return true;
		}

		if ($this->canTransition(from: $state, action: 'unsubscribe') === false) {
			return false;
		}

		$subscription = $this->unsubscribed(subscription: $subscription, reason: $reason);
		if ($this->save(payload: $subscription, id: $this->idOf(payload: $subscription)) === null) {
			return false;
		}

		$this->recordWithdrawal(subscription: $subscription);

		return true;
	}//end closeSubscription()

	/**
	 * The membership as it is once unsubscribed: new state, the moment, no confirm token, and the reason when one was given.
	 *
	 * @param array<string, mixed> $subscription The membership to close.
	 * @param string               $reason       What the subscriber gave as the reason.
	 *
	 * @return array<string, mixed> The closed membership.
	 */
	private function unsubscribed(array $subscription, string $reason): array {
		$subscription['state'] = self::TRANSITION_TARGETS['unsubscribe'];
		$subscription['unsubscribedAt'] = $this->nowIso();
		$subscription['confirmTokenHash'] = '';
		if ($reason !== '') {
			$subscription['reason'] = $reason;
		}

		return $subscription;
	}//end unsubscribed()

	/**
	 * Record the consent withdrawal of a membership that was just closed.
	 *
	 * @param array<string, mixed> $subscription The closed membership.
	 *
	 * @return void
	 */
	private function recordWithdrawal(array $subscription): void {
		$this->compliance->recordConsentWithdrawal(
			request: new ConsentWithdrawalRequest(
				contactId: $this->contactKeyFor(subscription: $subscription),
				channel: self::CHANNEL,
				reason: 'user-unsubscribed',
				sourceBlastId: null,
				listId: (string)($subscription['listId'] ?? ''),
			),
		);
	}//end recordWithdrawal()

	/**
	 * Resolve the subscription an unsubscribe token points at.
	 *
	 * @param string $token The signed unsubscribe token.
	 *
	 * @return array<string, mixed>|null The membership, or null.
	 */
	private function subscriptionForUnsubscribeToken(string $token): ?array {
		$payload = $this->tokens->verify(token: $token, purpose: ListTokenService::PURPOSE_UNSUBSCRIBE);
		if ($payload === null) {
			return null;
		}

		return $this->loadSubscription(id: (string)($payload['s'] ?? ''));
	}//end subscriptionForUnsubscribeToken()

	/**
	 * Find one membership by list and address.
	 *
	 * @param string $listId MailingList UUID or slug.
	 * @param string $email The address.
	 *
	 * @return array<string, mixed>|null The membership, or null.
	 */
	private function findSubscription(string $listId, string $email): ?array {
		foreach ($this->loadSubscriptions(filters: ['listId' => $listId]) as $subscription) {
			if (strtolower((string)($subscription['email'] ?? '')) === $email) {
				return $subscription;
			}
		}

		return null;
	}//end findSubscription()

	/**
	 * Load one membership by UUID or slug.
	 *
	 * @param string $id Subscription UUID or slug.
	 *
	 * @return array<string, mixed>|null The membership, or null.
	 */
	private function loadSubscription(string $id): ?array {
		return $this->store->find(schemaSlug: $this->getSubscriptionSchemaSlug(), id: $id);
	}//end loadSubscription()

	/**
	 * Load memberships matching a filter set.
	 *
	 * The filters are re-applied in PHP after the query, because OpenRegister's
	 * filter DSL ignores an unknown key silently and an ignored key looks
	 * exactly like an empty result.
	 *
	 * @param array<string, string> $filters Field-value pairs.
	 *
	 * @return array<int, array<string, mixed>> Plain payloads.
	 */
	private function loadSubscriptions(array $filters): array {
		return $this->store->findAll(schemaSlug: $this->getSubscriptionSchemaSlug(), filters: $filters);
	}//end loadSubscriptions()

	/**
	 * Persist a membership through ObjectService.
	 *
	 * The schema's declared lifecycle starts every new membership in `pending`
	 * and OpenRegister refuses a create in any other state. A membership that is
	 * born confirmed (a soft opt-in import, a list added from the preference
	 * centre) is therefore created pending and then moved along the declared
	 * `confirm` transition in a second write.
	 *
	 * @param array<string, mixed> $payload The payload to store.
	 * @param string|null $id Existing id when updating.
	 *
	 * @return array<string, mixed>|null Saved row, or null on failure.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-soft-opt-in-records-its-ground-and-the-objection-offered
	 */
	private function save(array $payload, ?string $id = null): ?array {
		if ($this->bornPastPending(payload: $payload, id: $id) === true) {
			$id = $this->idOf(
				payload: $this->store->save(
					schemaSlug: $this->getSubscriptionSchemaSlug(),
					payload: array_merge($payload, ['state' => self::STATE_PENDING]),
				)
			);
			if ($id === '') {
				return null;
			}
		}

		return $this->store->save(
			schemaSlug: $this->getSubscriptionSchemaSlug(),
			payload: $payload,
			id: $id,
		);
	}//end save()

	/**
	 * Whether a payload creates a membership in a state past pending, which
	 * needs a pending create first.
	 *
	 * @param array<string, mixed> $payload The payload to store.
	 * @param string|null          $id      Existing id when updating.
	 *
	 * @return bool True for a new membership that is not pending.
	 */
	private function bornPastPending(array $payload, ?string $id): bool {
		if ($id !== null && $id !== '') {
			return false;
		}

		return (string)($payload['state'] ?? self::STATE_PENDING) !== self::STATE_PENDING;
	}//end bornPastPending()

	/**
	 * Current UTC timestamp in the format the schemas declare.
	 *
	 * @return string ISO-8601 timestamp.
	 */
	private function nowIso(): string {
		return gmdate('Y-m-d\TH:i:s\Z');
	}//end nowIso()

	/**
	 * Extract the canonical id from an entity payload.
	 *
	 * @param array<string, mixed>|null $payload Entity payload.
	 *
	 * @return string Identifier, or an empty string.
	 */
	private function idOf(?array $payload): string {
		return $this->store->idOf(payload: $payload);
	}//end idOf()
}//end class
