<?php

/**
 * Pipelinq FullExportAttachedFiles.
 *
 * Copies the files attached to exported objects into the export archive.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Export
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Export;

use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Names each attached file safely and adds it under `files/<object id>/`.
 *
 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
 */
class FullExportAttachedFiles {

	/**
	 * A new, empty archive at the path, overwriting what is there.
	 *
	 * @param string $path Where the archive is written.
	 *
	 * @return ZipArchive The open archive.
	 *
	 * @throws RuntimeException When the archive cannot be created.
	 *
	 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
	 */
	public function openArchive(string $path): ZipArchive {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException('The export archive could not be created.');
		}

		return $zip;
	}//end openArchive()

	/**
	 * Copy every object's attached files into the archive under its identifier.
	 *
	 * @param ZipArchive                                                           $zip    The archive.
	 * @param array{reader: object, slug: string, rows: list<array<string, mixed>>} $schema OpenRegister's object file reader, the
	 *   schema slug (for the error message) and the schema's objects.
	 *
	 * @return int The number of files copied.
	 *
	 * @throws RuntimeException When an object's files cannot be read.
	 *
	 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
	 */
	public function addAll(ZipArchive $zip, array $schema): int {
		['reader' => $reader, 'slug' => $slug, 'rows' => $rows] = $schema;
		$count = 0;
		foreach ($rows as $row) {
			$objectId = $this->objectIdOf(row: $row);
			if ($objectId === '') {
				continue;
			}

			$count += $this->addObjectFiles(zip: $zip, source: ['reader' => $reader, 'slug' => $slug, 'id' => $objectId]);
		}

		return $count;
	}//end addAll()

	/**
	 * Copy one object's attached files into the archive under its identifier.
	 *
	 * @param ZipArchive                                      $zip    The archive.
	 * @param array{reader: object, slug: string, id: string} $source OpenRegister's object file reader, the schema slug
	 *   (for the error message) and the object's identifier, safe as a directory name.
	 *
	 * @return int The number of files copied.
	 *
	 * @throws RuntimeException When the object's files cannot be read.
	 */
	private function addObjectFiles(ZipArchive $zip, array $source): int {
		try {
			return $this->copyObjectFiles(zip: $zip, source: $source);
		} catch (Throwable $e) {
			$what = 'The attached files of ' . $source['slug'] . ' object ' . $source['id'];
			throw new RuntimeException($what . ' could not be read: ' . $e->getMessage(), 0, $e);
		}
	}//end addObjectFiles()

	/**
	 * Copy one object's files into the archive; a file without a usable name is skipped.
	 *
	 * @param ZipArchive                                      $zip    The archive.
	 * @param array{reader: object, slug: string, id: string} $source The file reader and the object's identifier.
	 *
	 * @return int The number of files copied.
	 */
	private function copyObjectFiles(ZipArchive $zip, array $source): int {
		$count = 0;
		foreach ($source['reader']->getObjectFiles(objectUuid: $source['id']) as $file) {
			$name = $this->archiveFileName(file: $file);
			if ($name === '') {
				continue;
			}

			$zip->addFromString('files/' . $source['id'] . '/' . $name, (string) $file->getContent());
			$count++;
		}

		return $count;
	}//end copyObjectFiles()

	/**
	 * A file's name without its directories, or '' when that leaves an empty name, `.` or `..`.
	 *
	 * @param object $file The attached file.
	 *
	 * @return string The name.
	 */
	private function archiveFileName(object $file): string {
		$name = basename(str_replace('\\', '/', (string) $file->getName()));
		if (in_array($name, ['', '.', '..'], true) === true) {
			return '';
		}

		return $name;
	}//end archiveFileName()

	/**
	 * An object's identifier as OpenRegister serialises it, safe as a directory name.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string The identifier, or '' when it has none usable.
	 */
	private function objectIdOf(array $row): string {
		$id = $this->rawObjectId(row: $row);
		if (preg_match('/^[A-Za-z0-9._-]+$/', $id) !== 1 || trim($id, '.') === '') {
			return '';
		}

		return $id;
	}//end objectIdOf()

	/**
	 * The first scalar identifier an object carries: `@self.id`, then `uuid`, then `id`.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string The identifier as found, or '' when there is none.
	 */
	private function rawObjectId(array $row): string {
		$self = $row['@self'] ?? [];
		$selfId = null;
		if (is_array($self) === true) {
			$selfId = ($self['id'] ?? null);
		}

		$candidates = [$selfId, ($row['uuid'] ?? null), ($row['id'] ?? null)];
		foreach ($candidates as $candidate) {
			if (is_scalar($candidate) === true && (string) $candidate !== '') {
				return (string) $candidate;
			}
		}

		return '';
	}//end rawObjectId()
}//end class
