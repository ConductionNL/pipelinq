<?php

/**
 * Pipelinq PortalUploads.
 *
 * The files an endpoint action portaliq forwards carries, as a list.
 *
 * @category Util
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

/**
 * Flattens what `IRequest::getUploadedFile()` answers (one upload, or PHP's
 * parallel-array shape for `files[]`) into a list of upload descriptors.
 * Entries without a temporary file are left out.
 *
 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
final class PortalUploads {
	/**
	 * The keys of one upload descriptor.
	 *
	 * @var array<int, string>
	 */
	private const KEYS = ['name', 'type', 'tmp_name', 'error', 'size'];

	/**
	 * The uploads as a list, at most `$keep` of them.
	 *
	 * @param mixed $uploaded What `IRequest::getUploadedFile()` answered.
	 * @param int   $keep     The most entries kept.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public static function listOf(mixed $uploaded, int $keep): array {
		if (is_array($uploaded) === false || array_key_exists('tmp_name', $uploaded) === false) {
			return [];
		}

		if (is_array($uploaded['tmp_name']) === false) {
			$uploaded = self::asParallel(upload: $uploaded);
		}

		$list = [];
		foreach (array_keys($uploaded['tmp_name']) as $index) {
			$entry = self::entryAt(uploaded: $uploaded, index: $index);
			if (self::hasFile(entry: $entry) === true) {
				$list[] = $entry;
			}
		}

		return array_slice($list, 0, $keep);
	}//end listOf()

	/**
	 * One upload as PHP's parallel arrays of one entry.
	 *
	 * @param array<string, mixed> $upload The upload.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function asParallel(array $upload): array {
		$parallel = [];
		foreach (self::KEYS as $key) {
			$parallel[$key] = [($upload[$key] ?? null)];
		}

		return $parallel;
	}//end asParallel()

	/**
	 * One upload out of PHP's parallel arrays.
	 *
	 * @param array<string, mixed> $uploaded The parallel arrays.
	 * @param int|string           $index    The upload's index.
	 *
	 * @return array<string, mixed>
	 */
	private static function entryAt(array $uploaded, int|string $index): array {
		$entry = [];
		foreach (self::KEYS as $key) {
			$entry[$key] = null;
			if (is_array($uploaded[$key] ?? null) === true) {
				$entry[$key] = ($uploaded[$key][$index] ?? null);
			}
		}

		return $entry;
	}//end entryAt()

	/**
	 * Whether an upload names a temporary file.
	 *
	 * @param array<string, mixed> $entry The upload.
	 *
	 * @return bool
	 */
	private static function hasFile(array $entry): bool {
		return is_string($entry['tmp_name'] ?? null) === true && $entry['tmp_name'] !== '';
	}//end hasFile()
}//end class
