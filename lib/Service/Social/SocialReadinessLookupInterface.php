<?php

/**
 * Pipelinq SocialReadinessLookupInterface.
 *
 * How ready each network is and which broker provider it connects through,
 * for the social accounts page and its connect flow.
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
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Social;

/**
 * The readiness and broker provider of each network, beside its adapter.
 *
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
 */
interface SocialReadinessLookupInterface extends SocialAdapterLookupInterface {
	/**
	 * How ready every network is, keyed by network, for the accounts page.
	 *
	 * @return array<string, array{state: string, reason: string}> The readiness per network.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
	 */
	public function readiness(): array;

	/**
	 * How ready one network is, and why.
	 *
	 * @param string $network The network name.
	 *
	 * @return array{state: string, reason: string} The readiness and its reason.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
	 */
	public function readinessFor(string $network): array;

	/**
	 * The broker provider a network connects through, for the connect flow.
	 *
	 * @param string $network The network name.
	 *
	 * @return string The provider identifier, or an empty string.
	 *
	 * @spec openspec/specs/social-accounts/spec.md#requirement-a-connected-account-stores-a-reference-never-a-token
	 */
	public function providerFor(string $network): string;
}//end interface
