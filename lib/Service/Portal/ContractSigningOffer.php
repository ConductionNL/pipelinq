<?php

/**
 * Pipelinq ContractSigningOffer.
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
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Service\Handover\SemanticHandover;

/**
 * Makes a contract ready for the client's signature: it waits for it, and each
 * named signer who has a portal account carries that account's `subjectRef`.
 *
 * The caller has already proven the employee may act on the contract.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
class ContractSigningOffer {

	/**
	 * The schema key of a contract.
	 *
	 * @var string
	 */
	private const CONTRACT = 'salesContract';

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader    $contracts Writes the contract.
	 * @param PortalSubjectDirectory $subjects Finds a signer's portal subject.
	 * @param SemanticHandover       $handover Loads a contract and checks the employee may act on it.
	 */
	public function __construct(
		private readonly MainRegisterReader $contracts,
		private readonly PortalSubjectDirectory $subjects,
		private readonly SemanticHandover $handover,
	) {
	}//end __construct()

	/**
	 * Offer a contract for signing on behalf of an employee who may act on it.
	 *
	 * Authorisation comes before any state is revealed: a stranger learns nothing about the contract.
	 *
	 * @param string $uid The employee.
	 * @param string $id  The contract's id.
	 *
	 * @return array{status: string, id?: string, bound?: int}
	 *         `not-found`, `forbidden`, or the outcome of offer().
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
	 */
	public function offerAs(string $uid, string $id): array {
		$contract = $this->handover->loadContract(id: $id);
		if ($contract === null) {
			return ['status' => 'not-found'];
		}

		if ($this->handover->mayActOnContract(uid: $uid, contract: $contract) === false) {
			return ['status' => 'forbidden'];
		}

		return $this->offer(id: $id, contract: $contract);
	}//end offerAs()

	/**
	 * Offer a contract for signing.
	 *
	 * @param string               $id       The contract's id.
	 * @param array<string, mixed> $contract The contract as stored.
	 *
	 * @return array{status: string, id?: string, bound?: int}
	 *         `offered`, `signed` (already signed) or `no_client` (no client to sign for).
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
	 */
	public function offer(string $id, array $contract): array {
		$client = (string)($contract['clientRef'] ?? '');
		if ($client === '') {
			return ['status' => 'no_client'];
		}

		if (($contract['signatureStatus'] ?? '') === 'signed') {
			return ['status' => 'signed'];
		}

		[$signers, $bound] = $this->bound(client: $client, signers: array_values(array_filter((array)($contract['signers'] ?? []), 'is_array')));
		$contract['signers']         = $signers;
		$contract['signatureStatus'] = 'awaiting';
		unset($contract['refusedAt'], $contract['refusalReason']);
		$this->contracts->save(schemaKey: self::CONTRACT, data: $contract, id: $id);

		return ['status' => 'offered', 'id' => $id, 'bound' => $bound];
	}//end offer()

	/**
	 * The signers, each unbound waiting signer carrying the subject of the account that bears their name.
	 *
	 * @param string                           $client  The client.
	 * @param array<int, array<string, mixed>> $signers The contract's signers.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: int} The signers and how many were bound now.
	 */
	private function bound(string $client, array $signers): array {
		$bound = 0;
		foreach ($signers as $index => $signer) {
			if ((string)($signer['subjectRef'] ?? '') !== '' || ($signer['state'] ?? 'waiting') === 'signed') {
				continue;
			}

			$subject = $this->subjects->subjectOf(clientRef: $client, name: (string)($signer['name'] ?? ''));
			if ($subject !== '') {
				$signers[$index]['subjectRef'] = $subject;
				$bound++;
			}
		}

		return [$signers, $bound];
	}//end bound()
}//end class
