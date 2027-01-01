<?php

/**
 * Pipelinq PortalContractSignature.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Portal\PortalContractSigning;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Writes a client's signature on, or refusal of, a contract that waits for
 * it (board conduction/PtContractSign).
 *
 * THE OWNER IS CHECKED HERE, AGAIN. Portaliq proved the contract is the
 * client's through the `clientContracts` scope and the person's
 * administrator role before it forwarded, and signs the client's reference
 * into the assertion; this service reads the contract unscoped (a portal
 * request has no Nextcloud user) and refuses any contract whose `clientRef`
 * is not that reference.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
final class PortalContractSignature {

	/**
	 * The schema key of a contract.
	 *
	 * @var string
	 */
	private const CONTRACT = 'salesContract';

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $contracts Reads and writes the contract, unscoped.
	 * @param ITimeFactory                $time      The clock.
	 * @param ILockingProvider            $locking   Serialises the answers on one contract.
	 */
	public function __construct(
		private readonly MainRegisterReader $contracts,
		private readonly ITimeFactory $time,
		private readonly ILockingProvider $locking,
	) {
	}//end __construct()

	/**
	 * Sign the client's own contract: the confirmation ticked and a name.
	 *
	 * @param PortalContractAnswer $answer The client, the contract, the signer's name and the confirmation.
	 *
	 * @return array{status: string, id?: string, signedAt?: string}
	 *         `signed`, `not_found` (not the client's contract), `not_open` (not waiting) or `incomplete`.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public function sign(PortalContractAnswer $answer): array {
		return $this->underContractLock(answer: $answer, write: fn (): array => $this->signLocked(answer: $answer));
	}//end sign()

	/**
	 * The signing itself, run while the contract's lock is held.
	 *
	 * @param PortalContractAnswer $answer The client, the contract, the signer's name and the confirmation.
	 *
	 * @return array{status: string, id?: string, signedAt?: string}
	 */
	private function signLocked(PortalContractAnswer $answer): array {
		[$contract, $refusal] = $this->openContract(answer: $answer);
		$name    = mb_substr(trim($answer->text), 0, 255);
		$refusal = ($refusal ?? $this->signRefusal(contract: $contract, answer: $answer));
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$signer = ['name' => $name, 'state' => 'signed', 'signedAt' => $this->now()];
		$this->contracts->save(schemaKey: self::CONTRACT, data: self::signed(contract: $contract, signer: $signer), id: $answer->contractId);

		return ['status' => 'signed', 'id' => $answer->contractId, 'signedAt' => $signer['signedAt']];
	}//end signLocked()

	/**
	 * Refuse the client's own contract with a reason.
	 *
	 * @param PortalContractAnswer $answer The client, the contract and the reason.
	 *
	 * @return array{status: string, id?: string, refusedAt?: string}
	 *         `refused`, `not_found`, `not_open` or `incomplete`.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public function refuse(PortalContractAnswer $answer): array {
		return $this->underContractLock(answer: $answer, write: fn (): array => $this->refuseLocked(answer: $answer));
	}//end refuse()

	/**
	 * The refusal itself, run while the contract's lock is held.
	 *
	 * @param PortalContractAnswer $answer The client, the contract and the reason.
	 *
	 * @return array{status: string, id?: string, refusedAt?: string}
	 */
	private function refuseLocked(PortalContractAnswer $answer): array {
		[$contract, $refusal] = $this->openContract(answer: $answer);
		$reason = mb_substr(trim($answer->text), 0, 4000);
		if ($refusal === null && $reason === '') {
			$refusal = 'incomplete';
		}

		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$refusedAt = $this->now();
		$contract  = array_merge($contract, ['signatureStatus' => 'refused', 'refusedAt' => $refusedAt, 'refusalReason' => $reason]);
		$this->contracts->save(schemaKey: self::CONTRACT, data: $contract, id: $answer->contractId);

		return ['status' => 'refused', 'id' => $answer->contractId, 'refusedAt' => $refusedAt];
	}//end refuseLocked()

	/**
	 * Run one read-check-write of a contract while holding its exclusive lock.
	 *
	 * An answer that finds the lock held is answered `not_open`: the other
	 * answer is deciding the contract, so this one cannot also be recorded.
	 *
	 * @param PortalContractAnswer      $answer The client and the contract.
	 * @param callable(): array<string, mixed> $write  The read, check and write.
	 *
	 * @return array<string, mixed> What the write returns, or `not_open`.
	 */
	private function underContractLock(PortalContractAnswer $answer, callable $write): array {
		$key = 'pipelinq/contract-signature/' . $answer->contractId;
		if ($this->tryLock(key: $key) === false) {
			return ['status' => 'not_open'];
		}

		try {
			$result = $write();
		} finally {
			$this->unlock(key: $key);
		}

		return $result;
	}//end underContractLock()

	/**
	 * Take the exclusive lock, or report it is held.
	 *
	 * @param string $key The lock key.
	 *
	 * @return bool True when the lock is now ours.
	 */
	private function tryLock(string $key): bool {
		$taken = true;
		try {
			$this->locking->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException) {
			$taken = false;
		}

		return $taken;
	}//end tryLock()

	/**
	 * Release the exclusive lock.
	 *
	 * @param string $key The lock key.
	 *
	 * @return void
	 */
	private function unlock(string $key): void {
		$this->locking->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
	}//end unlock()

	/**
	 * Why an answer to an open contract cannot sign it, or null.
	 *
	 * `incomplete` without the confirmation or a name; `not_signer` when the typed name is a waiting
	 * signer bound (by `subjectRef`) to another portal subject. A signer without a `subjectRef` is
	 * matched by name alone.
	 *
	 * @param array<string, mixed> $contract The open contract.
	 * @param PortalContractAnswer $answer   The client's answer.
	 *
	 * @return string|null The refusal.
	 */
	private function signRefusal(array $contract, PortalContractAnswer $answer): ?string {
		$name = mb_substr(trim($answer->text), 0, 255);
		if ($answer->confirmed === false || $name === '') {
			return 'incomplete';
		}

		if (self::boundToAnother(signers: (array)($contract['signers'] ?? []), answer: $answer) === true) {
			return 'not_signer';
		}

		return null;
	}//end signRefusal()

	/**
	 * Whether the typed name is a waiting signer bound to another portal subject.
	 *
	 * @param array<int, mixed>    $signers The contract's signers.
	 * @param PortalContractAnswer $answer  The answer: the typed name and the assertion's subject.
	 *
	 * @return bool True when the matched signer's `subjectRef` is set and is not the assertion's.
	 */
	private static function boundToAnother(array $signers, PortalContractAnswer $answer): bool {
		$signers = array_values(array_filter($signers, 'is_array'));
		$index   = self::waitingSigner(signers: $signers, name: mb_substr(trim($answer->text), 0, 255));
		if ($index === null) {
			return false;
		}

		$bound = (string)($signers[$index]['subjectRef'] ?? '');

		return $bound !== '' && $bound !== $answer->subjectRef;
	}//end boundToAnother()

	/**
	 * The client's own contract that waits for its signature, or the refusal.
	 *
	 * @param PortalContractAnswer $answer The client and the contract.
	 *
	 * @return array{0: array<string, mixed>, 1: string|null} The contract, and `not_found` or `not_open` when refused.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function openContract(PortalContractAnswer $answer): array {
		$contract = $this->ownContract(answer: $answer);
		if ($contract === null) {
			return [[], 'not_found'];
		}

		if (($contract['signatureStatus'] ?? '') !== PortalContractSigning::AWAITING) {
			return [$contract, 'not_open'];
		}

		return [$contract, null];
	}//end openContract()

	/**
	 * The contract when it is the client's, else null.
	 *
	 * @param PortalContractAnswer $answer The client and the contract.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function ownContract(PortalContractAnswer $answer): ?array {
		if ($answer->contractId === '' || $answer->clientRef === '') {
			return null;
		}

		$contract = $this->contracts->find(schemaKey: self::CONTRACT, id: $answer->contractId);
		if ((string)($contract['clientRef'] ?? '') !== $answer->clientRef) {
			return null;
		}

		return $contract;
	}//end ownContract()

	/**
	 * The current moment as an ATOM date.
	 *
	 * @return string
	 */
	private function now(): string {
		return $this->time->getDateTime()->format(DATE_ATOM);
	}//end now()

	/**
	 * The contract signed by this signer, in the confirmation's words.
	 *
	 * @param array<string, mixed>                                  $contract The contract.
	 * @param array{name: string, state: string, signedAt: string} $signer   The signer, signed.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private static function signed(array $contract, array $signer): array {
		$contract['signatureStatus'] = 'signed';
		$contract['signedName']      = $signer['name'];
		$contract['signedAt']        = $signer['signedAt'];
		$contract['signedStatement'] = PortalContractSigning::CONFIRMATION;
		$contract['signers']         = self::withSigned(signers: (array)($contract['signers'] ?? []), signer: $signer);

		return $contract;
	}//end signed()

	/**
	 * The signer list with this signer signed: a waiting signer of the same
	 * name is marked signed; otherwise the signer is added.
	 *
	 * @param array<int, mixed>                                     $signers The contract's signers.
	 * @param array{name: string, state: string, signedAt: string} $signer  The signer, signed.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private static function withSigned(array $signers, array $signer): array {
		$signers = array_values(array_filter($signers, 'is_array'));
		$index   = self::waitingSigner(signers: $signers, name: $signer['name']);
		if ($index === null) {
			$signers[] = $signer;
			return $signers;
		}

		$signers[$index]['state']    = 'signed';
		$signers[$index]['signedAt'] = $signer['signedAt'];

		return $signers;
	}//end withSigned()

	/**
	 * The index of the first waiting signer of this name, compared without case, or null.
	 *
	 * @param list<array<string, mixed>> $signers The contract's signers.
	 * @param string                     $name    The signer's name.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private static function waitingSigner(array $signers, string $name): ?int {
		foreach ($signers as $index => $signer) {
			$waiting = ($signer['state'] ?? 'waiting') === 'waiting';
			if ($waiting === true && mb_strtolower(trim((string)($signer['name'] ?? ''))) === mb_strtolower($name)) {
				return $index;
			}
		}

		return null;
	}//end waitingSigner()
}//end class
