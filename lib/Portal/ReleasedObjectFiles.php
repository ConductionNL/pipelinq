<?php

/**
 * Pipelinq ReleasedObjectFiles.
 *
 * The released files on one OpenRegister object, as portaliq's documents entries.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-downloads-the-papers-of-its-own-contract-on-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The released (shared) files on one object of the pipelinq register, each
 * shaped as portaliq's documents entry. portaliq calls a `documents` provider
 * only after it proved the object belongs to the signed-in client, and serves
 * the download itself from the entry's `file` reference.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-downloads-the-papers-of-its-own-contract-on-the-portal
 */
final class ReleasedObjectFiles {
	/**
	 * OpenRegister's file service.
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * The register every object here lives in.
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Hands out OpenRegister's file service.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The released files on one object, oldest first, each as
	 * `{id, title, kind, date, file, mimeType, size}`. Empty when OpenRegister
	 * is not there, the object has no folder or a read fails.
	 *
	 * @param string $schema   The schema slug of the object.
	 * @param string $objectId The object, already proven to be the client's.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-downloads-the-papers-of-its-own-contract-on-the-portal
	 */
	public function forObject(string $schema, string $objectId): array {
		$entries = [];
		foreach ($this->sharedFiles(objectId: $objectId) as $file) {
			$entry = $this->entryOf(file: $file, owner: ['schema' => $schema, 'id' => $objectId]);
			// A node without an id or a name is no file to offer.
			if ($entry !== null && $entry['id'] !== '' && $entry['title'] !== '') {
				$entries[] = $entry;
			}
		}

		usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

		return $entries;
	}//end forObject()

	/**
	 * The shared files OpenRegister lists on one object; empty without
	 * OpenRegister, without an id or when the read fails.
	 *
	 * @param string $objectId The object.
	 *
	 * @return array<int|string, mixed>
	 */
	private function sharedFiles(string $objectId): array {
		if ($objectId === '' || $this->container === null) {
			return [];
		}

		try {
			return (array) $this->container->get(self::FILE_SERVICE)->getFiles(object: $objectId, sharedFilesOnly: true);
		} catch (Throwable) {
			return [];
		}
	}//end sharedFiles()

	/**
	 * One file as a documents entry; null for anything but a file node or
	 * a node whose getters fail.
	 *
	 * @param mixed                             $file  A node OpenRegister listed.
	 * @param array{schema: string, id: string} $owner The object the file hangs on: its schema slug and id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function entryOf(mixed $file, array $owner): ?array {
		if (is_object($file) === false || method_exists($file, 'getMimetype') === false) {
			return null;
		}

		try {
			$entry = $this->describe(file: $file, owner: $owner);
		} catch (Throwable) {
			return null;
		}

		return $entry;
	}//end entryOf()

	/**
	 * The entry of one file node, titled by its name without the extension
	 * and dated by its last change.
	 *
	 * @param object                            $file  A file node.
	 * @param array{schema: string, id: string} $owner The object the file hangs on: its schema slug and id.
	 *
	 * @return array<string, mixed>
	 */
	private function describe(object $file, array $owner): array {
		$fileId = (string) $file->getId();

		return [
			'id' => $fileId,
			'title' => self::titleOf(name: (string) $file->getName()),
			'kind' => 'document',
			'date' => date('Y-m-d', (int) $file->getMTime()),
			'file' => ['register' => self::REGISTER, 'schema' => $owner['schema'], 'id' => $owner['id'], 'fileId' => $fileId],
			'mimeType' => (string) $file->getMimetype(),
			'size' => (int) $file->getSize(),
		];
	}//end describe()

	/**
	 * A file's name without its extension, or the whole name when that leaves nothing (a dot-file).
	 *
	 * @param string $name The file name.
	 *
	 * @return string
	 */
	private static function titleOf(string $name): string {
		$title = pathinfo($name, PATHINFO_FILENAME);
		if ($title === '') {
			return $name;
		}

		return $title;
	}//end titleOf()
}//end class
