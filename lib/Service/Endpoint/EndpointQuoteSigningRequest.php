<?php

/**
 * What a client asks of their own quote in the portal's sign dialog.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Endpoint;

/**
 * The client and quote from the verified assertion and the body, plus what
 * the dialog sent: the signer, the consent ticked, or a decline reason.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */
final class EndpointQuoteSigningRequest {

	/**
	 * Constructor.
	 *
	 * @param string $clientRef The client the assertion names.
	 * @param string $quoteId   The quote.
	 * @param string $subject   The portal subject who signs (the assertion's `sub`).
	 * @param bool   $consent   Whether the client ticked that they read and sign it.
	 * @param string $reason    Why the client declines.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $consent is data (the box the client ticked), not a behaviour switch.
	 */
	public function __construct(
		public readonly string $clientRef,
		public readonly string $quoteId,
		public readonly string $subject='',
		public readonly bool $consent=false,
		public readonly string $reason='',
	) {
	}//end __construct()
}//end class
