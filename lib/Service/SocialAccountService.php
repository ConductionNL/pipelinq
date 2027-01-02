<?php

/**
 * Pipelinq SocialAccountService.
 *
 * Connecting, reconnecting and revoking a social account, and the one guard
 * that says who may act on one.
 *
 * The connect flow is deliberately split across the browser and this service,
 * and the split is where the security lives. This service answers WHAT to
 * connect (the broker provider, the scopes, the app grant, where to come back
 * to) and refuses when the network has no developer application filed. The
 * browser then posts that to OpenRegister's own connect endpoint with the
 * user's own session, walks the network's consent screen, and comes back. The
 * authorization code, the token and the refresh token never pass through
 * Pipelinq at any point in that journey; the only thing that lands here
 * afterwards is a credential UUID.
 *
 * {@see attachCredential()} is the one method a client can push a payload
 * into, so it takes exactly one field out of it and re-reads everything else
 * from the broker. Handing it a token, a refresh token or a client secret
 * changes nothing, which is asserted rather than asserted-in-a-comment.
 *
 * WHO MAY ACT ON AN ACCOUNT is not `ObjectOwnerAccessPolicy::mayAccess()`.
 * That policy admits the `sales` group on any owned object, which is right for
 * a contract and wrong for a colleague's own LinkedIn profile: it would let a
 * co-worker post as them. A `person` account admits its owner and a Nextcloud
 * administrator, and nobody else.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SocialAccountServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Kernel\Contracts\ConfiguredListObjectStoreInterface;
use OCA\Pipelinq\Service\Social\BrokerCredentialReader;
use OCA\Pipelinq\Service\Social\SocialReadinessLookupInterface;
use OCA\Pipelinq\Service\Social\SocialReadiness;
use OCA\Pipelinq\Service\Support\ClientWritableFields;
use OCP\IGroupManager;
use Override;

/**
 * The social account lifecycle and its ownership boundary.
 *
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Connect, reconnect, attach,
 *  revoke, status sync and the ownership guard are one account lifecycle;
 *  splitting them would put the guard somewhere the lifecycle has to reach
 *  across for, which is how a guard gets skipped.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Same reason: the lifecycle
 *  is several independently-simple steps, each of which is a short method, and
 *  the complexity is the sum rather than any one tangle.
 */
class SocialAccountService implements SocialAccountServiceInterface {
	use ClientWritableFields;

	/**
	 * The account schema slug, matching the register fragment.
	 *
	 * @var string
	 */
	public const SCHEMA = 'socialAccount';

	/**
	 * App-config key that may override the schema slug.
	 *
	 * @var string
	 */
	public const SCHEMA_CONFIG_KEY = 'social_account_schema';

	/**
	 * The status of a connection nobody has completed yet.
	 *
	 * @var string
	 */
	public const STATUS_PENDING = 'pending';

	/**
	 * The status of a working connection.
	 *
	 * @var string
	 */
	public const STATUS_ACTIVE = 'active';

	/**
	 * The status of a connection whose grant has ended.
	 *
	 * @var string
	 */
	public const STATUS_RELINK_NEEDED = 'relink_needed';

	/**
	 * The status of a connection somebody revoked.
	 *
	 * @var string
	 */
	public const STATUS_DISABLED = 'disabled';

	/**
	 * The status of an account on a network with nothing filed.
	 *
	 * @var string
	 */
	public const STATUS_NOT_CONFIGURED = 'not_configured';

	/**
	 * A personal account: its owner and an administrator, and nobody else.
	 *
	 * @var string
	 */
	public const KIND_PERSON = 'person';

	/**
	 * The notification subject sent to an account's owner when its grant dies.
	 *
	 * @var string
	 */
	public const SUBJECT_RELINK_NEEDED = 'social_relink_needed';

	/**
	 * Constructor.
	 *
	 * @param ConfiguredListObjectStoreInterface $store The register-scoped object plumbing.
	 * @param SocialReadinessLookupInterface $registry The network adapters and their readiness.
	 * @param BrokerCredentialReader $credentials Metadata-only reads of a brokered credential.
	 * @param ObjectOwnerAccessPolicy $policy Owner-or-privileged policy, for company accounts.
	 * @param IGroupManager $groupManager Group manager, for the administrator half of the personal guard.
	 * @param NotificationService $notifications Nextcloud notifications, for the reconnect prompt.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConfiguredListObjectStoreInterface $store,
		private readonly SocialReadinessLookupInterface $registry,
		private readonly BrokerCredentialReader $credentials,
		private readonly ObjectOwnerAccessPolicy $policy,
		private readonly IGroupManager $groupManager,
		private readonly NotificationService $notifications,
	) {
	}//end __construct()

	/**
	 * Every account, with each network's readiness.
	 *
	 * @return array{data: array<int, array<string, mixed>>, readiness: array<string, array{state: string, reason: string}>}
	 *         The accounts and the per-network readiness.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
	 */
	#[Override]
	public function listAccounts(): array {
		return [
			'data' => $this->store->findAll(schemaSlug: $this->schema()),
			'readiness' => $this->registry->readiness(),
		];
	}//end listAccounts()

	/**
	 * Only the accounts the composer may pick and the daily pull should read.
	 *
	 * A revoked account keeps its row so the publications that already went out
	 * still name it, which is exactly why "every account" and "every usable
	 * account" are two different questions and two different methods.
	 *
	 * @return array<int, array<string, mixed>> The active accounts.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	public function activeAccounts(): array {
		$out = [];
		foreach ($this->store->findAll(schemaSlug: $this->schema()) as $row) {
			if (($row['active'] ?? true) !== true) {
				continue;
			}

			$out[] = $row;
		}

		return $out;
	}//end activeAccounts()

	/**
	 * One account, or null.
	 *
	 * @param string $accountId The account UUID or slug.
	 *
	 * @return array<string, mixed>|null The account, or null.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	#[Override]
	public function getAccount(string $accountId): ?array {
		return $this->store->find(schemaSlug: $this->schema(), id: $accountId);
	}//end getAccount()

	/**
	 * Whether this user may publish as, reconnect or revoke this account.
	 *
	 * A `person` account admits its owner and a Nextcloud administrator. An
	 * `organisation` account admits anyone the app's own privileged-group
	 * policy admits, which is the company's marketers.
	 *
	 * @param string $uid The caller.
	 * @param array<string, mixed> $account The account.
	 *
	 * @return bool True when the caller may act on it.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-personal-account-belongs-to-the-person-who-connected-it
	 */
	#[Override]
	public function mayActOn(string $uid, array $account): bool {
		if (trim($uid) === '') {
			return false;
		}

		if ((string)($account['kind'] ?? '') !== self::KIND_PERSON) {
			return $this->policy->isPrivileged(uid: $uid);
		}

		if (trim((string)($account['ownerUserId'] ?? '')) === $uid) {
			return true;
		}

		return $this->groupManager->isAdmin($uid);
	}//end mayActOn()

	/**
	 * Create an account row, before anything is connected.
	 *
	 * @param array<string, mixed> $payload The client's fields.
	 * @param string $uid The user creating it, stamped as the owner.
	 *
	 * @return array{error?: string, account?: array<string, mixed>} The created account, or an error.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-personal-account-belongs-to-the-person-who-connected-it
	 */
	#[Override]
	public function createAccount(array $payload, string $uid): array {
		$network = trim((string)($payload['network'] ?? ''));
		if ($this->registry->forNetwork(network: $network) === null) {
			return ['error' => 'Pick a network Pipelinq can publish to.'];
		}

		if (trim((string)($payload['handle'] ?? '')) === '') {
			return ['error' => 'An account needs the handle its own network shows.'];
		}

		$saved = $this->store->save(
			schemaSlug: $this->schema(),
			payload: $this->newAccount(payload: $payload, owner: ['uid' => $uid, 'network' => $network])
		);
		if ($saved === null) {
			return ['error' => 'The account could not be saved.'];
		}

		return ['account' => $saved];
	}//end createAccount()

	/**
	 * The record of a new account: the client's fields, its owner and the status its network allows.
	 *
	 * @param array<string, mixed>                $payload The client's fields.
	 * @param array{uid: string, network: string} $owner   The connecting user's id and the network's key.
	 *
	 * @return array<string, mixed> The record to save.
	 */
	private function newAccount(array $payload, array $owner): array {
		$account = $this->clientFields(payload: $payload);
		$account['ownerUserId'] = $owner['uid'];
		$account['credentialRef'] = '';
		$account['active'] = true;
		$account['followerCount'] = 0;

		$readiness = $this->registry->readinessFor(network: $owner['network']);
		$account['status'] = self::STATUS_PENDING;
		$account['statusReason'] = '';
		if ($readiness['state'] === SocialReadiness::NOT_CONFIGURED) {
			$account['status'] = self::STATUS_NOT_CONFIGURED;
			$account['statusReason'] = $readiness['reason'];
		}

		return $account;
	}//end newAccount()

	/**
	 * The parameters the browser needs to start, or restart, a connection.
	 *
	 * Nothing is written here and no outbound call is made. The browser posts
	 * these to OpenRegister's own connect endpoint with the user's session, so
	 * the authorization code never passes through Pipelinq.
	 *
	 * @param string $accountId The account to connect.
	 * @param string $uid The caller.
	 * @param string $returnUrl A path on this instance to come back to.
	 *
	 * @return array{error?: string, connect?: array<string, mixed>} The parameters, or an error.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	#[Override]
	public function connectRequest(string $accountId, string $uid, string $returnUrl): array {
		$found = $this->connectableAccount(accountId: $accountId, uid: $uid);
		if (isset($found['error']) === true) {
			return $found;
		}

		return $this->connectParameters(account: $found['account'], request: ['accountId' => $accountId, 'returnUrl' => $returnUrl]);
	}//end connectRequest()

	/**
	 * The connect parameters of an account the user may connect, or the refusal when its network is not configured.
	 *
	 * @param array<string, mixed>                       $account The account as read.
	 * @param array{accountId: string, returnUrl: string} $request The account id and the path to come back to.
	 *
	 * @return array{error?: string, connect?: array<string, mixed>} The parameters, or an error.
	 */
	private function connectParameters(array $account, array $request): array {
		$network = (string)($account['network'] ?? '');
		$readiness = $this->registry->readinessFor(network: $network);
		if ($readiness['state'] === SocialReadiness::NOT_CONFIGURED) {
			// Refuse, and say what is missing. The account is left as it is: a
			// row sitting in `pending` would read as a connection under way.
			$this->store->save(
				schemaSlug: $this->schema(),
				payload: self::withStatus(account: $account, status: self::STATUS_NOT_CONFIGURED, reason: $readiness['reason']),
				id: $request['accountId']
			);
			return ['error' => $readiness['reason']];
		}

		$tail = ['returnUrl' => $request['returnUrl'], 'readiness' => $readiness];
		return ['connect' => array_merge($this->connectFor(account: $account, network: $network), $tail, $this->optionalConnectFields(account: $account))];
	}//end connectParameters()

	/**
	 * The account the user may connect, or the refusal: it does not exist,
	 * or the user may not act on it.
	 *
	 * @param string $accountId The account id.
	 * @param string $uid       The acting user.
	 *
	 * @return array{account?: array<string, mixed>, error?: string}
	 */
	private function connectableAccount(string $accountId, string $uid): array {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return ['error' => 'That account does not exist.'];
		}

		if ($this->mayActOn(uid: $uid, account: $account) === false) {
			return ['error' => 'You may not connect this account.'];
		}

		return ['account' => $account];
	}//end connectableAccount()

	/**
	 * The broker's connect parameters every account carries: provider,
	 * scope (personal for a person, else the organisation's), the apps
	 * allowed to use it, and its name.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param string               $network The account's network.
	 *
	 * @return array{provider: string, scope: string, allowedApps: array<int, string>, name: string}
	 */
	private function connectFor(array $account, string $network): array {
		$scope = 'organisation';
		if ((string)($account['kind'] ?? '') === self::KIND_PERSON) {
			$scope = 'personal';
		}

		return [
			'provider' => $this->registry->providerFor(network: $network),
			'scope' => $scope,
			'allowedApps' => [AppIdentity::APP_ID],
			'name' => trim((string)($account['displayName'] ?? $account['handle'] ?? $network)),
		];
	}//end connectFor()

	/**
	 * The connect parameters that are present only when the account carries
	 * them: its own scopes, its own server, a tenant's own client id, and the
	 * credential a reconnect re-authorises.
	 *
	 * Naming the credential is what makes a reconnect a RECONNECT: the broker
	 * overrides that id in place, so every account and every scheduled post
	 * pointing at it keeps working.
	 *
	 * @param array<string, mixed> $account The account.
	 *
	 * @return array<string, mixed> The fields that apply.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	private function optionalConnectFields(array $account): array {
		$out = [];

		$scopes = ($account['scopes'] ?? []);
		if (is_array($scopes) === true && $scopes !== []) {
			$out['scopes'] = array_values(array_map('strval', $scopes));
		}

		foreach (['instanceBaseUrl' => 'instanceBaseUrl', 'clientId' => 'clientId', 'credentialRef' => 'credentialId'] as $from => $to) {
			$value = trim((string)($account[$from] ?? ''));
			if ($value !== '') {
				$out[$to] = $value;
			}
		}

		return $out;
	}//end optionalConnectFields()

	/**
	 * Record the credential a completed connection produced.
	 *
	 * EXACTLY ONE FIELD is taken from the payload, and even that one is
	 * verified against the broker before it is written. A payload carrying a
	 * token, a refresh token or a client secret changes nothing at all.
	 *
	 * @param string $accountId The account.
	 * @param string $uid The caller, who must own the credential too.
	 * @param array<string, mixed> $payload The client's payload.
	 *
	 * @return array{error?: string, account?: array<string, mixed>} The updated account, or an error.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	#[Override]
	public function attachCredential(string $accountId, string $uid, array $payload): array {
		$found = $this->connectableAccount(accountId: $accountId, uid: $uid);
		if (isset($found['error']) === true) {
			return $found;
		}

		return $this->attachedCredential(account: $found['account'], request: ['accountId' => $accountId, 'uid' => $uid, 'payload' => $payload]);
	}//end attachCredential()

	/**
	 * Resolve and check the credential of a completed connection, then save it on the account.
	 *
	 * @param array<string, mixed>                                             $account The account as read.
	 * @param array{accountId: string, uid: string, payload: array<string, mixed>} $request The account id, the caller and the client's payload.
	 *
	 * @return array{error?: string, account?: array<string, mixed>} The updated account, or an error.
	 */
	private function attachedCredential(array $account, array $request): array {
		$provider = $this->registry->providerFor(network: (string)($account['network'] ?? ''));
		$credential = $this->resolveCredential(payload: $request['payload'], owner: ['provider' => $provider, 'uid' => $request['uid']]);
		$refusal = $this->credentialRefusal(credential: $credential, uid: $request['uid']);
		if ($refusal !== null) {
			return ['error' => $refusal];
		}

		return $this->savedConnection(accountId: $request['accountId'], update: $this->withCredential(account: $account, credential: $credential));
	}//end attachedCredential()

	/**
	 * Save the account with its credential; the saved account, or the refusal.
	 *
	 * @param string               $accountId The account id.
	 * @param array<string, mixed> $update    The account with its credential.
	 *
	 * @return array{account?: array<string, mixed>, error?: string}
	 */
	private function savedConnection(string $accountId, array $update): array {
		$saved = $this->store->save(schemaSlug: $this->schema(), payload: $update, id: $accountId);
		if ($saved === null) {
			return ['error' => 'The connection could not be saved.'];
		}

		return ['account' => $saved];
	}//end savedConnection()

	/**
	 * Why a resolved credential may not be attached: none was found, or it
	 * belongs to somebody else and the user is no administrator; null when it may.
	 *
	 * @param array<string, mixed>|null $credential The resolved credential.
	 * @param string                    $uid        The acting user.
	 *
	 * @return string|null
	 */
	private function credentialRefusal(?array $credential, string $uid): ?string {
		if ($credential === null) {
			return 'No connection was found for this account. Start the connection again.';
		}

		if ($this->isOwnerOrAdmin(credential: $credential, uid: $uid) === false) {
			return 'That connection belongs to somebody else.';
		}

		return null;
	}//end credentialRefusal()

	/**
	 * Whether the user owns the credential, or is an administrator (asked
	 * only when the user is not the owner).
	 *
	 * @param array<string, mixed> $credential The credential.
	 * @param string               $uid        The acting user.
	 *
	 * @return bool
	 */
	private function isOwnerOrAdmin(array $credential, string $uid): bool {
		return (string)($credential['owner'] ?? '') === $uid || $this->groupManager->isAdmin($uid) === true;
	}//end isOwnerOrAdmin()

	/**
	 * Revoke a connection: clear the reference, disable the row, keep the history.
	 *
	 * The row is disabled rather than deleted on purpose. Every publication
	 * that already went out names this account, and deleting it would leave
	 * those pointing at nothing.
	 *
	 * @param string $accountId The account.
	 * @param string $uid The caller.
	 *
	 * @return array{error?: string, account?: array<string, mixed>} The updated account, or an error.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	#[Override]
	public function revoke(string $accountId, string $uid): array {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return ['error' => 'That account does not exist.'];
		}

		if ($this->mayActOn(uid: $uid, account: $account) === false) {
			return ['error' => 'You may not revoke this account.'];
		}

		$update = $account;
		$update['credentialRef'] = '';
		$update['status'] = self::STATUS_DISABLED;
		$update['statusReason'] = 'The connection was revoked.';
		$update['active'] = false;
		$update['expiresAt'] = '';

		$saved = $this->store->save(schemaSlug: $this->schema(), payload: $update, id: $accountId);
		if ($saved === null) {
			return ['error' => 'The connection could not be revoked.'];
		}

		return ['account' => $saved];
	}//end revoke()

	/**
	 * Mark an account as needing a reconnect, with the reason that produced it.
	 *
	 * Called by the publishing and metrics paths when the broker reports the
	 * grant is gone, which is the one failure a retry cannot mend.
	 *
	 * @param string $accountId The account.
	 * @param string $reason Why it needs reconnecting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
	 */
	public function markRelinkNeeded(string $accountId, string $reason): void {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return;
		}

		if ((string)($account['status'] ?? '') === self::STATUS_RELINK_NEEDED) {
			// Already known. Notifying again on every scheduled post would turn
			// one dead grant into a stream of identical notifications.
			return;
		}

		$this->store->save(
			schemaSlug: $this->schema(),
			payload: self::withStatus(account: $account, status: self::STATUS_RELINK_NEEDED, reason: $reason),
			id: $accountId
		);
		$this->notifyRelink(accountId: $accountId, account: $account);
	}//end markRelinkNeeded()

	/**
	 * Tell the account's owner it needs a relink; nobody without an owner.
	 *
	 * @param string               $accountId The account id.
	 * @param array<string, mixed> $account   The account.
	 *
	 * @return void
	 */
	private function notifyRelink(string $accountId, array $account): void {
		$owner = trim((string)($account['ownerUserId'] ?? ''));
		if ($owner === '') {
			return;
		}

		$this->notifications->sendNotification(
			userId: $owner,
			subject: self::SUBJECT_RELINK_NEEDED,
			parameters: $this->relinkParameters(account: $account),
			objectType: 'socialAccount',
			objectId: $accountId,
		);
	}//end notifyRelink()

	/**
	 * The relink notification's parameters: the account's handle, network and title.
	 *
	 * @param array<string, mixed> $account The account.
	 *
	 * @return array{handle: string, network: string, title: string}
	 */
	private function relinkParameters(array $account): array {
		return [
			'handle' => (string)($account['handle'] ?? ''),
			'network' => (string)($account['network'] ?? ''),
			'title' => (string)($account['displayName'] ?? $account['handle'] ?? ''),
		];
	}//end relinkParameters()

	/**
	 * Record a freshly read follower count.
	 *
	 * @param string $accountId The account.
	 * @param int $followers The count the network reported.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/social-metrics/spec.md#requirement-every-publications-numbers-are-pulled-daily-and-normalised
	 */
	public function recordFollowerCount(string $accountId, int $followers): void {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return;
		}

		$account['followerCount'] = max(0, $followers);
		$account['followerCountAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$this->store->save(schemaSlug: $this->schema(), payload: $account, id: $accountId);
	}//end recordFollowerCount()

	/**
	 * Store whether the account's inbox can be read, apart from its posting status.
	 *
	 * Reading messages and posting are separate grants at Meta, so a refused
	 * inbox read must not mark an account that posts fine as broken. `status`
	 * and `statusReason` are left as they are; only `messagingStatus` and
	 * `messagingStatusReason` change, and only when they differ.
	 *
	 * @param string $accountId The account.
	 * @param string $status    `receiving`, or the gateway's failure code.
	 * @param string $reason    Why, when it is a refusal; '' otherwise.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-ticket-intake/spec.md#scenario-a-page-without-messaging-permission-says-so
	 */
	public function recordMessagingStatus(string $accountId, string $status, string $reason): void {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return;
		}

		if ((string)($account['messagingStatus'] ?? '') === $status && (string)($account['messagingStatusReason'] ?? '') === $reason) {
			return;
		}

		$account['messagingStatus'] = $status;
		$account['messagingStatusReason'] = $reason;
		$this->store->save(schemaSlug: $this->schema(), payload: $account, id: $accountId);
	}//end recordMessagingStatus()

	/**
	 * Re-read one account's status from the broker and store what it says.
	 *
	 * The broker is the authority on whether a grant still works, so this
	 * mirrors rather than decides. An account with no credential is left alone.
	 *
	 * @param string $accountId The account.
	 *
	 * @return array<string, mixed>|null The updated account, or null.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	#[Override]
	public function syncStatus(string $accountId): ?array {
		$account = $this->getAccount(accountId: $accountId);
		if ($account === null) {
			return null;
		}

		$ref = trim((string)($account['credentialRef'] ?? ''));
		if ($ref === '') {
			return $account;
		}

		$status = $this->credentials->status(credentialRef: $ref);
		if ($status === '' || $status === (string)($account['status'] ?? '')) {
			return $account;
		}

		return $this->store->save(
			schemaSlug: $this->schema(),
			payload: self::withStatus(account: $account, status: $status, reason: ''),
			id: $accountId
		);
	}//end syncStatus()

	/**
	 * The schema slug, honouring an app-config override.
	 *
	 * @return string The schema slug.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	public function schema(): string {
		return $this->store->schemaSlug(configKey: self::SCHEMA_CONFIG_KEY, default: self::SCHEMA);
	}//end schema()

	/**
	 * The account as it looks once a credential is attached to it.
	 *
	 * Exactly one value comes from the CLIENT (the credential id, and only
	 * after the broker confirmed it). Everything else is copied from what the
	 * broker itself says about that credential, so a payload carrying a token,
	 * a handle or a status of its own changes nothing.
	 *
	 * @param array<string, mixed> $account The account as read.
	 * @param array<string, mixed> $credential The broker's own metadata.
	 *
	 * @return array<string, mixed> The account to store.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	private function withCredential(array $account, array $credential): array {
		$account['credentialRef'] = (string)($credential['id'] ?? '');
		$account['status'] = (string)($credential['status'] ?? self::STATUS_ACTIVE);
		$account['statusReason'] = '';
		$account['connectedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$account['expiresAt'] = (string)($credential['expiresAt'] ?? '');
		$account['active'] = true;

		$identity = [
			'accountId' => 'externalAccountId',
			'accountHandle' => 'handle',
			'accountDisplayName' => 'displayName',
		];
		foreach ($identity as $from => $to) {
			$value = trim((string)($credential[$from] ?? ''));
			if ($value !== '') {
				$account[$to] = $value;
			}
		}

		$scopes = ($credential['scopes'] ?? null);
		if (is_array($scopes) === true) {
			$account['scopes'] = array_values(array_map('strval', $scopes));
		}

		return $account;
	}//end withCredential()

	/**
	 * The credential a completed connection produced: the one the client named
	 * when it named one, otherwise the newest this user connected for that
	 * provider.
	 *
	 * @param array<string, mixed>              $payload The client's payload.
	 * @param array{provider: string, uid: string} $owner   The broker provider and the caller.
	 *
	 * @return array<string, mixed>|null The credential metadata, or null.
	 */
	private function resolveCredential(array $payload, array $owner): ?array {
		$named = trim((string)($payload['credentialRef'] ?? ''));
		if ($named !== '') {
			return $this->credentials->read(credentialRef: $named);
		}

		return $this->credentials->findLatest(provider: $owner['provider'], ownerUid: $owner['uid']);
	}//end resolveCredential()

	/**
	 * An account with a status and its reason set, ready to save.
	 *
	 * @param array<string, mixed> $account The account as read.
	 * @param string $status The status to store.
	 * @param string $reason The reason to store.
	 *
	 * @return array<string, mixed> The account with the status set.
	 */
	private static function withStatus(array $account, string $status, string $reason): array {
		$account['status'] = $status;
		$account['statusReason'] = $reason;

		return $account;
	}//end withStatus()
}//end class
