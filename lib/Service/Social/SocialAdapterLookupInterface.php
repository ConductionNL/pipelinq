<?php

/**
 * Pipelinq SocialAdapterLookupInterface.
 *
 * The adapter that answers for one network. Publishing, metrics and the
 * advocacy deep link need only this, not the readiness of every network.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-each-networks-request-is-shaped-as-that-network-documents-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Social;

/**
 * Finds the adapter for a network.
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-each-networks-request-is-shaped-as-that-network-documents-it
 */
interface SocialAdapterLookupInterface {
	/**
	 * The adapter for one network, or null when the network is unknown.
	 *
	 * @param string $network The network name.
	 *
	 * @return SocialNetworkAdapter|null The adapter, or null.
	 *
	 * @spec openspec/specs/social-posts/spec.md#requirement-each-networks-request-is-shaped-as-that-network-documents-it
	 */
	public function forNetwork(string $network): ?SocialNetworkAdapter;
}//end interface
