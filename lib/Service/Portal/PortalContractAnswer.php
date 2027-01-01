<?php

/**
 * Pipelinq PortalContractAnswer.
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

/**
 * A client's answer to a contract that waits for its signature: who answers,
 * on which contract, and the words given (the signer's name, or the reason
 * of a refusal).
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
final class PortalContractAnswer {

	/**
	 * Constructor.
	 *
	 * @param string $clientRef  The client reference signed into portaliq's assertion.
	 * @param string $contractId The contract.
	 * @param string $text       The signer's name, or the reason of a refusal.
	 * @param bool   $confirmed  Whether the signing confirmation was ticked.
	 * @param string $subjectRef The portal subject of the assertion, or '' when it names none.
	 */
	public function __construct(
		public readonly string $clientRef,
		public readonly string $contractId,
		public readonly string $text,
		public readonly bool $confirmed,
		public readonly string $subjectRef = '',
	) {
	}//end __construct()
}//end class
