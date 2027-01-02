<?php

/**
 * The words of the statements a client ticks or signs to accept a quote.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The statements stored on an accepted quote, in the words shown to the client.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
final class PortalQuoteStatements {
	/**
	 * The statements the client ticks, by field, in the words on the form;
	 * stored in these words on the accepted quote.
	 *
	 * @var array<string, string>
	 */
	public const TICKED = [
		'statementRead' => 'Ik heb de offerte gelezen en de prijs is me duidelijk.',
		'statementTerms' => 'Ik ga akkoord met de algemene voorwaarden.',
		'statementPayment' => 'Ik ga akkoord met de betaaltermijnen in de offerte.',
	];

	/**
	 * The one statement the client ticks when signing in the portal, in the
	 * words of portaliq's sign dialog (board conduction/PtContractSign).
	 *
	 * @var string
	 */
	public const SIGNED = 'Ik heb dit document gelezen en ik onderteken het.';
}//end class
