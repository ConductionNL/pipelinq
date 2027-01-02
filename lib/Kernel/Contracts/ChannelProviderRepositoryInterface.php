<?php

/**
 * Contract of ChannelProviderRepository
 *
 * The public surface of ChannelProviderRepository that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Contract of ChannelProviderRepository.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ChannelProviderRepositoryInterface {

	/**
	 * Load one provider row by id, under the caller's RBAC.
	 *
	 * @param string $id Provider UUID / slug.
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function findById(string $id): ?array;
	/**
	 * Every active provider of the given kind, sorted by priority.
	 *
	 * @param string $kind `whatsapp-cloud-api` / `whatsapp-bsp` / `sms`.
	 *
	 * @return array<int, array<string, mixed>> Provider rows.
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function listActive(string $kind): array;

	/**
	 * Load one provider row by id as the system, for a signed inbound webhook.
	 *
	 * @param string $id Provider UUID / slug.
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function findByIdForWebhook(string $id): ?array;

	/**
	 * First active row matching kind + vendor.
	 *
	 * @param string $kind   Provider kind.
	 * @param string $vendor Vendor key (twilio / messagebird / ...).
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function findByVendor(string $kind, string $vendor): ?array;
}//end interface
