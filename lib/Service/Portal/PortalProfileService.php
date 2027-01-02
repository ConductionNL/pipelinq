<?php

/**
 * Pipelinq PortalProfileService.
 *
 * Lets a portal user view and update their own profile (display name, phone,
 * address, locale, and — for B2B — job title), with every changed field landing
 * in the audit trail as {fieldName, previousValue, newValue}. Email changes are
 * never applied immediately: a verification token is emailed to the new address
 * and only a confirmed token swaps the login email, so an attacker cannot take
 * an account over by changing its email (ADR-005, REQ-007).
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
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-007
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalProfileServiceInterface;
use Override;
use OCP\IL10N;

/**
 * Portal profile read/update with audit and email verification.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Aggregates the profile-update
 *  collaborators (repository, tokens, mail, audit, l10n).
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalProfileService implements PortalProfileServiceInterface {
	/**
	 * Schema slug for accounts.
	 *
	 * @var string
	 */
	private const SCHEMA = 'crmPortalAccount';

	/**
	 * Plain editable fields (applied directly).
	 *
	 * @var array<int, string>
	 */
	private const EDITABLE = ['displayName', 'phone', 'locale', 'address', 'jobTitle'];

	/**
	 * Email-verification token TTL in minutes.
	 *
	 * @var int
	 */
	private const EMAIL_TTL_MINUTES = 30;

	/**
	 * Constructor.
	 *
	 * @param PortalObjectRepository $repository The portal object repository.
	 * @param PortalTokenService $tokens The token service.
	 * @param PortalMailService $mail The mail service.
	 * @param PortalAuditService $audit The audit service.
	 * @param IL10N $l10n The localisation service.
	 */
	public function __construct(
		private PortalObjectRepository $repository,
		private PortalTokenService $tokens,
		private PortalMailService $mail,
		private PortalAuditService $audit,
		private IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The current account's safe profile view (no secrets).
	 *
	 * @param array<string, mixed> $account The account record.
	 *
	 * @return array<string, mixed> The safe profile.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function present(array $account): array {
		return [
			'id' => $this->repository->idOf(object: $account),
			'email' => ($account['email'] ?? null),
			'pendingEmail' => ($account['pendingEmail'] ?? null),
			'displayName' => ($account['displayName'] ?? null),
			'phone' => ($account['phone'] ?? null),
			'address' => ($account['address'] ?? null),
			'locale' => ($account['locale'] ?? 'nl'),
			'jobTitle' => ($account['jobTitle'] ?? null),
			'accountType' => ($account['accountType'] ?? 'b2c'),
		];
	}//end present()

	/**
	 * Apply a set of profile changes, auditing each changed field, and starting
	 * an email-verification flow when the email changes.
	 *
	 * @param array<string, mixed> $account The account record.
	 * @param string $tenantId The tenant id.
	 * @param array<string, mixed> $changes The requested changes.
	 *
	 * @return array<string, mixed> The updated safe profile.
	 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-007
	 */
	#[Override]
	public function update(array $account, string $tenantId, array $changes): array {
		$edit = ['accountId' => (string)$this->repository->idOf(object: $account), 'tenantId' => $tenantId, 'changes' => $changes];
		$account = $this->withChanges(account: $account, edit: $edit);

		$saved = $this->repository->save(self::SCHEMA, $account, $edit['accountId']);
		return $this->present(account: $saved);
	}//end update()

	/**
	 * The account with the changes applied, each changed field audited, and an email change staged.
	 *
	 * @param array<string, mixed>                                                   $account The account record.
	 * @param array{accountId: string, tenantId: string, changes: array<string, mixed>} $edit    The account id, the tenant id
	 *   and the requested changes.
	 *
	 * @return array<string, mixed> The account record to save.
	 */
	private function withChanges(array $account, array $edit): array {
		['accountId' => $accountId, 'tenantId' => $tenantId, 'changes' => $changes] = $edit;
		foreach ($this->changedFields(account: $account, changes: $changes) as $field => [$old, $new]) {
			$account[$field] = $new;
			$details = ['fieldName' => $field, 'previousValue' => $old, 'newValue' => $new];
			$this->audit->log(
				event: new PortalAuditEvent(
					accountId: $accountId,
					tenantId: $tenantId,
					eventType: 'profile-update',
					outcome: 'success',
					details: $details
				)
			);
		}

		if (array_key_exists('email', $changes) === true) {
			$this->startEmailChange(account: $account, edit: ['accountId' => $accountId, 'tenantId' => $tenantId, 'newEmail' => (string)$changes['email']]);
		}

		return $account;
	}//end withChanges()

	/**
	 * The editable fields the changes actually change, in field order, each
	 * with its old and new value.
	 *
	 * @param array<string, mixed> $account The account.
	 * @param array<string, mixed> $changes The requested changes.
	 *
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	private function changedFields(array $account, array $changes): array {
		$changed = [];
		foreach (self::EDITABLE as $field) {
			if (array_key_exists($field, $changes) === true && ($account[$field] ?? null) !== $changes[$field]) {
				$changed[$field] = [($account[$field] ?? null), $changes[$field]];
			}
		}

		return $changed;
	}//end changedFields()

	/**
	 * Verify a pending email change with a token, swapping it into place.
	 *
	 * @param string $token The plaintext verification token.
	 * @param string $tenantId The tenant id.
	 *
	 * @return bool True when the email was verified and applied.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function verifyEmail(string $token, string $tenantId): bool {
		$account = $this->accountForEmailToken(token: $token, tenantId: $tenantId);
		if ($account === null) {
			return false;
		}

		$accountId = (string)$this->repository->idOf(object: $account);
		$verified = $this->asVerified(account: $account);
		$this->repository->save(self::SCHEMA, $verified, $accountId);

		$details = ['newValue' => $verified['email']];
		$this->audit->log(
			event: new PortalAuditEvent(
				accountId: $accountId,
				tenantId: $tenantId,
				eventType: 'email-change',
				outcome: 'success',
				details: $details
			)
		);
		return true;
	}//end verifyEmail()

	/**
	 * The tenant's account the email token belongs to, when the token is
	 * valid and unexpired; null otherwise.
	 *
	 * @param string $token    The plaintext email token.
	 * @param string $tenantId The tenant.
	 *
	 * @return array<string, mixed>|null
	 */
	private function accountForEmailToken(string $token, string $tenantId): ?array {
		$account = $this->repository->findOneBy(
			self::SCHEMA,
			['emailVerifyTokenHash' => $this->tokens->hash(plain: $token), 'tenantId' => $tenantId]
		);
		if ($account === null) {
			return null;
		}

		if ($this->tokens->verify($token, ($account['emailVerifyTokenHash'] ?? null), ($account['emailVerifyExpiresAt'] ?? null)) === false) {
			return null;
		}

		return $account;
	}//end accountForEmailToken()

	/**
	 * The account with its pending address (lower-cased) in place and the
	 * email token cleared.
	 *
	 * @param array<string, mixed> $account The account.
	 *
	 * @return array<string, mixed>
	 */
	private function asVerified(array $account): array {
		$account['email'] = strtolower((string)($account['pendingEmail'] ?? ''));
		$account['pendingEmail'] = null;
		$account['emailVerifyTokenHash'] = null;
		$account['emailVerifyExpiresAt'] = null;

		return $account;
	}//end asVerified()

	/**
	 * Stage an email change: store the pending email + token and send the link.
	 * The login email is left untouched until verification.
	 *
	 * @param array<string, mixed>                                      $account The account record (by reference via return).
	 * @param array{accountId: string, tenantId: string, newEmail: string} $edit    The account id, the tenant id and the
	 *   requested new email.
	 *
	 * @return void
	 */
	private function startEmailChange(array &$account, array $edit): void {
		['accountId' => $accountId, 'tenantId' => $tenantId] = $edit;
		$newEmail = strtolower(trim($edit['newEmail']));
		if ($newEmail === '' || $newEmail === strtolower((string)($account['email'] ?? ''))) {
			return;
		}

		$token = $this->tokens->issue(self::EMAIL_TTL_MINUTES);
		$account['pendingEmail'] = $newEmail;
		$account['emailVerifyTokenHash'] = $token['hash'];
		$account['emailVerifyExpiresAt'] = $token['expiresAt'];

		$this->mailEmailToken(newEmail: $newEmail, plainToken: $token['plain']);
		$details = ['fieldName' => 'email', 'newValue' => $newEmail];
		$this->audit->log(
			event: new PortalAuditEvent(
				accountId: $accountId,
				tenantId: $tenantId,
				eventType: 'profile-update',
				outcome: 'pending-verification',
				details: $details
			)
		);
	}//end startEmailChange()

	/**
	 * Mail the confirmation link for a new address.
	 *
	 * @param string $newEmail   The new address.
	 * @param string $plainToken The plaintext token.
	 *
	 * @return void
	 */
	private function mailEmailToken(string $newEmail, string $plainToken): void {
		$this->mail->sendTokenLink(
			$newEmail,
			[
				'route' => '/index.php/apps/pipelinq/portal/verify-email',
				'token' => $plainToken,
				'subject' => $this->l10n->t('Confirm your new email address'),
				'intro' => $this->l10n->t('Click the link below to confirm this email address for your portal account.'),
			]
		);
	}//end mailEmailToken()
}//end class
