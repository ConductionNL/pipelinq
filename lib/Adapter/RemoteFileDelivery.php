<?php

/**
 * Pipelinq RemoteFileDelivery.
 *
 * Writes an export file onto the SFTP or FTPS server an Integriq source
 * names. Integriq's remote-file client holds the connection rules: the host
 * must pass its egress guard, the host key must match the pinned one, and the
 * password or key comes from OpenRegister's credential broker. Pipelinq only
 * hands it the destination's source and the file.
 *
 * Integriq's CallService has no file upload, which is what every archive sink
 * asked for before, so no export ever reached an SFTP server.
 *
 * @category Adapter
 * @package  OCA\Pipelinq\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Adapter;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Support\FleetAppServices;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * One export file onto the server of an Integriq SFTP or FTPS source.
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
 */
class RemoteFileDelivery {

	/**
	 * Integriq's remote-file client, relative to the app's namespace root.
	 *
	 * @var string
	 */
	public const CLIENT = 'Service\\Adapter\\DataInfra\\RemoteFiles\\RemoteFileClient';

	/**
	 * OpenRegister's object service, resolved by name at run time.
	 *
	 * @var string
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The schema Integriq's sources live in.
	 *
	 * @var string
	 */
	private const SOURCE_SCHEMA = 'source';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves Integriq's client, OpenRegister's object service and the source register.
	 */
	public function __construct(
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Write the file onto the destination's server, under the source's root path.
	 *
	 * @param array<string, mixed> $destination The destination, naming its source as `connectorSourceId`.
	 * @param string               $remotePath  The file's path, relative to the source's root path.
	 * @param string               $contents    The bytes.
	 *
	 * @return array{remotePath: string} Where it was written.
	 *
	 * @throws RuntimeException When the source, Integriq or the server refuses.
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	public function deliver(array $destination, string $remotePath, string $contents): array {
		$source = $this->source(destination: $destination);
		$client = $this->client();

		$stream = fopen('php://temp', 'r+');
		if ($stream === false) {
			throw new RuntimeException('The export file could not be buffered.');
		}

		try {
			fwrite($stream, $contents);
			rewind($stream);
			$client->deliver($source, $remotePath, $stream);
		} catch (Throwable $e) {
			throw new RuntimeException('The export file could not be written to the server: ' . $e->getMessage(), 0, $e);
		} finally {
			fclose($stream);
		}

		return ['remotePath' => $remotePath];
	}//end deliver()

	/**
	 * Whether the destination's server answers: its root folder can be listed.
	 *
	 * @param array<string, mixed> $destination The destination.
	 *
	 * @return bool True when the folder could be listed.
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#requirement-every-service-conversation-can-be-copied-to-an-outside-archive
	 */
	public function reachable(array $destination): bool {
		try {
			$this->client()->listFiles($this->source(destination: $destination), '');
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end reachable()

	/**
	 * The destination's source, read unrendered so its configuration is whole,
	 * and without access checks, because the export runs as the system account.
	 *
	 * @param array<string, mixed> $destination The destination.
	 *
	 * @return array<string, mixed> The source.
	 *
	 * @throws RuntimeException When it names none, or it cannot be read.
	 */
	private function source(array $destination): array {
		$sourceId = trim((string)($destination['connectorSourceId'] ?? ''));
		if ($sourceId === '') {
			throw new RuntimeException('The destination names no source: pick the SFTP source it writes to.');
		}

		$register = $this->container->get(ConnectorSourceRegister::class)->slugOrNull(
			operation: 'RemoteFileDelivery.source',
			sourceId: $sourceId
		);
		if ($register === null) {
			throw new RuntimeException('Integriq\'s source register is not on this instance.');
		}

		return $this->readSource(sourceId: $sourceId, register: $register);
	}//end source()

	/**
	 * Read the source object by id as the system account.
	 *
	 * @param string $sourceId The source id.
	 * @param string $register The register slug holding the sources.
	 *
	 * @return array<string, mixed> The source.
	 *
	 * @throws RuntimeException When it cannot be read.
	 */
	private function readSource(string $sourceId, string $register): array {
		// A system read: an export runs in the background as Pipelinq's system
		// account, which the source's own access rules do not name. The source
		// is the one an administrator chose for this destination, and it holds
		// no secret: the password or key stays in the credential broker, whose
		// own checks (owner or organisation, allowed apps) still apply.
		$source = $this->container->get(self::OBJECT_SERVICE)->find(
			id: $sourceId,
			options: new ObjectFindOptions(register: $register, schema: self::SOURCE_SCHEMA, render: false),
			_rbac: false,
			_multitenancy: false
		);
		if (is_object($source) === true && method_exists($source, 'jsonSerialize') === true) {
			$source = $source->jsonSerialize();
		}

		if (is_array($source) === false) {
			throw new RuntimeException('The source ' . $sourceId . ' could not be read.');
		}

		return $source;
	}//end readSource()

	/**
	 * Integriq's remote-file client.
	 *
	 * @return object The client.
	 *
	 * @throws RuntimeException When Integriq is not installed or has no such client.
	 */
	private function client(): object {
		$client = FleetAppServices::getService(container: $this->container, canonical: 'integriq', relative: self::CLIENT);
		if ($client === null || method_exists($client, 'deliver') === false) {
			throw new RuntimeException('Integriq\'s remote-file client is not available, so no file can be written to an SFTP server.');
		}

		return $client;
	}//end client()
}//end class
