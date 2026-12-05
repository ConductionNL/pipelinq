<?php

/**
 * Pipelinq SftpExportAdapter.
 *
 * Export sink adapter for SFTP. Writes the file onto the server of the
 * destination's Integriq source through Integriq's remote-file client
 * ({@see RemoteFileDelivery}), and surfaces the remote file path as the
 * destination acknowledgement.
 *
 * @category Adapter
 * @package  OCA\Pipelinq\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-008-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Adapter;

use Override;

/**
 * SFTP export sink adapter.
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-008-01
 */
class SftpExportAdapter extends AbstractOpenConnectorSink {
	/**
	 * The destination type slug.
	 *
	 * @return string The type ('sftp').
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-destination-configuration-and-validation-req-bie-001
	 */
	public function getType(): string {
		return 'sftp';
	}//end getType()

	/**
	 * Surface the remote file path as the acknowledgement.
	 *
	 * @param array<string, mixed> $result The transfer result metadata.
	 *
	 * @return string The remote path.
	 */
	protected function acknowledge(array $result): string {
		return (string)($result['remotePath'] ?? $result['path'] ?? '');
	}//end acknowledge()

	/**
	 * Whether the destination's SFTP server answers.
	 *
	 * @param array<string, mixed> $credentials Not read: Integriq reads the password or key from the credential broker.
	 * @param array<string, mixed> $destination The destination, naming its source.
	 *
	 * @return bool True when its root folder can be listed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The sink contract passes the credentials; the broker holds them here.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	#[Override]
	protected function probe(array $credentials, array $destination): bool {
		return $this->delivery()->reachable(destination: $destination);
	}//end probe()

	/**
	 * Write the file onto the destination's SFTP server.
	 *
	 * @param array<string, mixed> $credentials Not read: Integriq reads the password or key from the credential broker.
	 * @param array<string, mixed> $destination The destination, naming its source.
	 * @param string               $remotePath  The file's path under the source's root path.
	 * @param string               $contents    The bytes.
	 *
	 * @return array<string, mixed> `{remotePath}`.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The sink contract passes the credentials; the broker holds them here.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	#[Override]
	protected function transfer(array $credentials, array $destination, string $remotePath, string $contents): array {
		return $this->delivery()->deliver(destination: $destination, remotePath: $remotePath, contents: $contents);
	}//end transfer()

	/**
	 * The delivery over Integriq's remote-file client.
	 *
	 * @return RemoteFileDelivery
	 */
	private function delivery(): RemoteFileDelivery {
		return new RemoteFileDelivery(container: $this->container);
	}//end delivery()
}//end class
