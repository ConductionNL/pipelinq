<?php

/**
 * Pipelinq PortalSessionManager.
 *
 * Owns the lifecycle of portal_session records: creating a session (256-bit
 * token, SHA-256-hashed at rest, one-time plaintext), validating a presented
 * bearer token (existence + not-revoked + not-expired + tenant match),
 * extending the TTL, and revoking. The plaintext token is shown exactly once at
 * login; the store only ever holds its hash, so a database leak cannot recover
 * live tokens (ADR-005, REQ-001).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalSessionManagerInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;

/**
 * Manages portal session tokens.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalSessionManager implements PortalSessionManagerInterface {
	/**
	 * Schema slug for sessions.
	 *
	 * @var string
	 */
	private const SCHEMA = 'crmPortalSession';

	/**
	 * Constructor.
	 *
	 * @param PortalObjectRepository $repository The portal object repository.
	 * @param PortalTokenService $tokens The token service.
	 * @param ITimeFactory $time The time factory.
	 */
	public function __construct(
		private PortalObjectRepository $repository,
		private PortalTokenService $tokens,
		private ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Create a new session for an account and return the plaintext token plus
	 * the persisted session record. The token is never stored in plaintext.
	 *
	 * @param string $accountId The account id.
	 * @param string $tenantId The tenant id.
	 * @param string $ipHash Hash of the client IP.
	 * @param string $userAgentHash Hash of the client user agent.
	 * @param int $ttlHours Session TTL in hours.
	 * @param bool $mfaPending Whether MFA still has to be satisfied.
	 *
	 * @return array{token: string, session: array<string, mixed>} The session material.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $mfaPending is a half-open marker.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function createSession(
		string $accountId,
		string $tenantId,
		string $ipHash,
		string $userAgentHash,
		int $ttlHours = self::DEFAULT_TTL_HOURS,
		bool $mfaPending = false,
	): array {
		$plain = $this->tokens->randomToken();
		$record = ['accountId' => $accountId, 'tenantId' => $tenantId, 'tokenHash' => $this->tokens->hash(plain: $plain)];
		$client = ['ipHash' => $ipHash, 'userAgentHash' => $userAgentHash];

		$session = $this->repository->save(self::SCHEMA, $record + $client + $this->sessionTerms(ttlHours: $ttlHours, mfaPending: $mfaPending));

		return ['token' => $plain, 'session' => $session];
	}//end createSession()

	/**
	 * The expiry, revocation and MFA fields of a new session.
	 *
	 * @param int  $ttlHours   Session TTL in hours.
	 * @param bool $mfaPending Whether MFA still has to be satisfied.
	 *
	 * @return array{expiresAt: string, revoked: false, mfaPending: bool}
	 */
	private function sessionTerms(int $ttlHours, bool $mfaPending): array {
		$expiry = $this->time->getDateTime();
		$expiry->modify('+' . max(1, $ttlHours) . ' hours');

		return ['expiresAt' => $expiry->format(DATE_ATOM), 'revoked' => false, 'mfaPending' => $mfaPending];
	}//end sessionTerms()

	/**
	 * Validate a presented bearer token within a tenant.
	 *
	 * Looks the token up by its hash, then rejects it if revoked, expired,
	 * still MFA-pending, or belonging to a different tenant. Returns the
	 * session record on success, or null on any failure — callers treat null
	 * strictly as "unauthenticated" (no fail-open).
	 *
	 * @param string|null $token The presented plaintext token.
	 * @param string $tenantId The resolved tenant id.
	 *
	 * @return array<string, mixed>|null The valid session, or null.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function validateSession(?string $token, string $tenantId): ?array {
		$session = $this->storedSession(token: $token);
		if ($session === null || $this->isUsable(session: $session, tenantId: $tenantId) === false) {
			return null;
		}

		return $session;
	}//end validateSession()

	/**
	 * The stored session the token's hash names; null for no token.
	 *
	 * @param string|null $token The plaintext token.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storedSession(?string $token): ?array {
		if ($token === null || $token === '') {
			return null;
		}

		return $this->repository->findOneBy(self::SCHEMA, ['tokenHash' => $this->tokens->hash(plain: $token)]);
	}//end storedSession()

	/**
	 * Whether a stored session may be used: open, of this tenant, and not
	 * expired, checked in that order.
	 *
	 * @param array<string, mixed> $session  The stored session.
	 * @param string               $tenantId The tenant asking.
	 *
	 * @return bool
	 */
	private function isUsable(array $session, string $tenantId): bool {
		return $this->isOpen(session: $session) === true
			&& ($session['tenantId'] ?? null) === $tenantId
			&& $this->tokens->isUnexpired(expiresAt: ($session['expiresAt'] ?? null)) === true;
	}//end isUsable()

	/**
	 * Whether a session is neither revoked nor waiting for its second factor
	 * (only a literal true counts for either).
	 *
	 * @param array<string, mixed> $session The stored session.
	 *
	 * @return bool
	 */
	private function isOpen(array $session): bool {
		return ($session['revoked'] ?? false) !== true && ($session['mfaPending'] ?? false) !== true;
	}//end isOpen()

	/*
	 * NO MFA-PENDING CLEARER HERE, AND DELIBERATELY SO.
	 *
	 * `clearMfaPending()` flipped a session from half-open to fully
	 * authenticated. It had no caller, and there is nothing for it to clear:
	 * `PortalAuthService` verifies the TOTP code in `completeMfaStage()` and
	 * only calls `createSession()` afterwards, so no half-open session is ever
	 * created. Giving this method a caller would have introduced the one
	 * primitive that promotes a session past MFA — a widening of the auth
	 * surface, for a state the live flow never enters.
	 */

	/**
	 * Extend a session's TTL from now.
	 *
	 * @param string $sessionId The session id.
	 * @param int $ttlHours New TTL in hours from now.
	 *
	 * @return array<string, mixed>|null The updated session, or null when absent.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function extendSession(string $sessionId, int $ttlHours = self::DEFAULT_TTL_HOURS): ?array {
		$session = $this->repository->find(self::SCHEMA, $sessionId);
		if ($session === null || ($session['revoked'] ?? false) === true) {
			return null;
		}

		$expiry = $this->time->getDateTime();
		$expiry->modify('+' . max(1, $ttlHours) . ' hours');
		$session['expiresAt'] = $expiry->format(DATE_ATOM);

		return $this->repository->save(self::SCHEMA, $session, $sessionId);
	}//end extendSession()

	/**
	 * Extend a session and throw PortalException when the session is absent or
	 * revoked. Controllers use this to surface the not-logged-in failure as a
	 * single uniform error, keeping the auth literal off the controller body.
	 *
	 * @param string $sessionId The session id.
	 * @param int $ttlHours New TTL in hours from now.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws PortalException When the session is absent or revoked.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function extendSessionOrThrow(string $sessionId, int $ttlHours = self::DEFAULT_TTL_HOURS): array {
		$updated = $this->extendSession(sessionId: $sessionId, ttlHours: $ttlHours);
		if ($updated === null) {
			throw new PortalException(
				status: Http::STATUS_UNAUTHORIZED,
				errorCode: 'unauthenticated',
				message: 'Niet ingelogd.'
			);
		}

		return $updated;
	}//end extendSessionOrThrow()

	/**
	 * Revoke a single session.
	 *
	 * @param string $sessionId The session id.
	 * @param string $reason The revocation reason.
	 *
	 * @return void
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function revokeSession(string $sessionId, string $reason): void {
		$session = $this->repository->find(self::SCHEMA, $sessionId);
		if ($session === null) {
			return;
		}

		$session['revoked'] = true;
		$session['revokedAt'] = $this->time->getDateTime()->format(DATE_ATOM);
		$session['revokedReason'] = $reason;
		$this->repository->save(self::SCHEMA, $session, $sessionId);
	}//end revokeSession()

	/**
	 * Revoke every active session of an account (e.g. on account closure).
	 *
	 * @param string $accountId The account id.
	 * @param string $reason The revocation reason.
	 *
	 * @return int The number of sessions revoked.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function revokeAllForAccount(string $accountId, string $reason): int {
		$sessions = $this->repository->findAll(self::SCHEMA, ['accountId' => $accountId]);
		$count = 0;
		foreach ($sessions as $session) {
			if (($session['revoked'] ?? false) === true) {
				continue;
			}

			$id = $this->repository->idOf(object: $session);
			if ($id === null) {
				continue;
			}

			$this->revokeSession(sessionId: $id, reason: $reason);
			$count++;
		}

		return $count;
	}//end revokeAllForAccount()
}//end class
