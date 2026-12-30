<?php

/**
 * Pipelinq TransportRow.
 *
 * Pure facts about a `mailTransport` row: the legacy row a Blast implies, and its daily cap.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing\Transport;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Builds and reads `mailTransport` rows without touching storage. Used only by
 * MailTransportService.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
 */
final class TransportRow {
	/**
	 * A synthesised `provider`/`sendgrid` transport row reproducing the
	 * pre-existing (pre-mailTransport) send path for a Blast that still
	 * carries `connectorSourceId` directly.
	 *
	 * @param string $connectorSourceId The Blast's legacy `connectorSourceId`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function legacyProvider(string $connectorSourceId): array {
		return [
			'kind' => 'provider',
			'provider' => 'sendgrid',
			'connectorSourceId' => $connectorSourceId,
			'dailyLimit' => 0,
			'sentToday' => 0,
			'active' => true,
		];
	}//end legacyProvider()

	/**
	 * Whether a transport is still under its `dailyLimit`.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return bool True when `dailyLimit` is 0 (no cap) or `sentToday` is below it.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
	 */
	public function underDailyLimit(array $transport): bool {
		$dailyLimit = (int)($transport['dailyLimit'] ?? 0);
		if ($dailyLimit <= 0) {
			return true;
		}

		return (int)($transport['sentToday'] ?? 0) < $dailyLimit;
	}//end underDailyLimit()

	/**
	 * The findAll config that selects the one transport flagged as default.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The mailTransport schema slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function defaultQuery(string $register, string $schema): array {
		return [
			'filters' => [
				'register' => $register,
				'schema' => $schema,
				'default' => true,
			],
			'limit' => 1,
		];
	}//end defaultQuery()

	/**
	 * The find options that scope a lookup to the mailTransport schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The mailTransport schema slug.
	 *
	 * @return ObjectFindOptions
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-blast-selects-its-transport-falling-back-to-the-default
	 */
	public function findOptions(string $register, string $schema): ObjectFindOptions {
		return new ObjectFindOptions(register: $register, schema: $schema);
	}//end findOptions()
}//end class
