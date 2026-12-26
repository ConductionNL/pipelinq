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
	 */
	public function __construct(
		private readonly MainRegisterReader $contracts,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Sign the client's own contract: the confirmation ticked and a name.
	 *
	 * @param string $clientRef The client reference signed into the assertion.
	 * @param string $contractId The contract.
	 * @param string $name       The signer's name.
	 * @param bool   $confirmed  Whether the confirmation was ticked.
	 *
	 * @return array{status: string, id?: string, signedAt?: string}
	 *         `signed`, `not_found` (not the client's contract), `not_open` (not waiting) or `incomplete`.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public function sign(string $clientRef, string $contractId, string $name, bool $confirmed): array {
		[$contract, $refusal] = $this->openContract(clientRef: $clientRef, contractId: $contractId);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$name = mb_substr(trim($name), 0, 255);
		if ($confirmed === false || $name === '') {
			return ['status' => 'incomplete'];
		}

		$signedAt = $this->time->getDateTime()->format(DATE_ATOM);
		$contract['signatureStatus'] = 'signed';
		$contract['signedName'] = $name;
		$contract['signedAt'] = $signedAt;
		$contract['signedStatement'] = PortalContractSigning::CONFIRMATION;
		$contract['signers'] = self::withSigned(signers: (array)($contract['signers'] ?? []), name: $name, signedAt: $signedAt);
		$this->contracts->save(schemaKey: self::CONTRACT, data: $contract, id: $contractId);

		return ['status' => 'signed', 'id' => $contractId, 'signedAt' => $signedAt];
	}//end sign()

	/**
	 * Refuse the client's own contract with a reason.
	 *
	 * @param string $clientRef  The client reference signed into the assertion.
	 * @param string $contractId The contract.
	 * @param string $reason     Why the client refuses.
	 *
	 * @return array{status: string, id?: string, refusedAt?: string}
	 *         `refused`, `not_found`, `not_open` or `incomplete`.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	public function refuse(string $clientRef, string $contractId, string $reason): array {
		[$contract, $refusal] = $this->openContract(clientRef: $clientRef, contractId: $contractId);
		if ($refusal !== null) {
			return ['status' => $refusal];
		}

		$reason = mb_substr(trim($reason), 0, 4000);
		if ($reason === '') {
			return ['status' => 'incomplete'];
		}

		$refusedAt = $this->time->getDateTime()->format(DATE_ATOM);
		$contract['signatureStatus'] = 'refused';
		$contract['refusedAt'] = $refusedAt;
		$contract['refusalReason'] = $reason;
		$this->contracts->save(schemaKey: self::CONTRACT, data: $contract, id: $contractId);

		return ['status' => 'refused', 'id' => $contractId, 'refusedAt' => $refusedAt];
	}//end refuse()

	/**
	 * The client's own contract that waits for its signature, or the refusal.
	 *
	 * @param string $clientRef  The client reference signed into the assertion.
	 * @param string $contractId The contract.
	 *
	 * @return array{0: array<string, mixed>, 1: string|null} The contract, and `not_found` or `not_open` when refused.
	 */
	private function openContract(string $clientRef, string $contractId): array {
		$contract = null;
		if ($contractId !== '') {
			$contract = $this->contracts->find(schemaKey: self::CONTRACT, id: $contractId);
		}

		if ($contract === null || $clientRef === '' || (string)($contract['clientRef'] ?? '') !== $clientRef) {
			return [[], 'not_found'];
		}

		if (($contract['signatureStatus'] ?? '') !== PortalContractSigning::AWAITING) {
			return [$contract, 'not_open'];
		}

		return [$contract, null];
	}//end openContract()

	/**
	 * The signer list with this signer signed: a waiting signer of the same
	 * name is marked signed; otherwise the signer is added.
	 *
	 * @param array<int, mixed> $signers  The contract's signers.
	 * @param string            $name     The signer's name.
	 * @param string            $signedAt The moment.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function withSigned(array $signers, string $name, string $signedAt): array {
		$out = [];
		$marked = false;
		foreach ($signers as $signer) {
			if (is_array($signer) === false) {
				continue;
			}

			$waiting = ($signer['state'] ?? 'waiting') === 'waiting';
			if ($marked === false && $waiting === true && mb_strtolower(trim((string)($signer['name'] ?? ''))) === mb_strtolower($name)) {
				$signer['state'] = 'signed';
				$signer['signedAt'] = $signedAt;
				$marked = true;
			}

			$out[] = $signer;
		}

		if ($marked === false) {
			$out[] = ['name' => $name, 'state' => 'signed', 'signedAt' => $signedAt];
		}

		return $out;
	}//end withSigned()
}//end class
