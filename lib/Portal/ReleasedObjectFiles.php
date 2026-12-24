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
		if ($objectId === '' || $this->container === null) {
			return [];
		}

		try {
			$files = $this->container->get(self::FILE_SERVICE)->getFiles(object: $objectId, sharedFilesOnly: true);
		} catch (Throwable) {
			return [];
		}

		$entries = [];
		foreach ((array) $files as $file) {
			$entry = $this->entryOf(file: $file, schema: $schema, objectId: $objectId);
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}

		usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

		return $entries;
	}//end forObject()

	/**
	 * One file as a documents entry, titled by its name without the
	 * extension and dated by its last change; null for anything but a file.
	 *
	 * @param mixed  $file     A node OpenRegister listed.
	 * @param string $schema   The schema slug of the object.
	 * @param string $objectId The object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function entryOf(mixed $file, string $schema, string $objectId): ?array {
		if (is_object($file) === false || method_exists($file, 'getMimetype') === false) {
			return null;
		}

		try {
			$fileId = (string) $file->getId();
			$name   = (string) $file->getName();
			$title  = pathinfo($name, PATHINFO_FILENAME);
			if ($title === '') {
				$title = $name;
			}

			$entry = [
				'id' => $fileId,
				'title' => $title,
				'kind' => 'document',
				'date' => date('Y-m-d', (int) $file->getMTime()),
				'file' => [
					'register' => self::REGISTER,
					'schema' => $schema,
					'id' => $objectId,
					'fileId' => $fileId,
				],
				'mimeType' => (string) $file->getMimetype(),
				'size' => (int) $file->getSize(),
			];
		} catch (Throwable) {
			return null;
		}

		if ($fileId === '' || $name === '') {
			return null;
		}

		return $entry;
	}//end entryOf()
}//end class
