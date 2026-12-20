<?php

/**
 * Pipelinq ObjectIdentities.
 *
 * Every identity an OpenRegister object answers to.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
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
 * @spec openspec/specs/marketing-articles/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * The identities a reference to an object may use (uuid, id, slug, at the
 * top level or under `@self`), as the article usage listener and the article
 * move both match references by them. Pure; no state.
 *
 * @spec openspec/specs/marketing-articles/spec.md
 */
final class ObjectIdentities {

	/**
	 * Every identity an object answers to: uuid, id and slug, at the top level and under `@self`.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<int, string> Non-empty identities, each once, in that order.
	 *
	 * @spec openspec/specs/marketing-articles/spec.md
	 */
	public static function all(array $object): array {
		$sources = [$object, self::selfOf(object: $object)];
		$out     = [];
		foreach (['uuid', 'id', 'slug'] as $key) {
			foreach ($sources as $source) {
				$value = ($source[$key] ?? null);
				if (is_scalar($value) === true && (string)$value !== '') {
					$out[] = (string)$value;
				}
			}
		}

		return array_values(array_unique($out));
	}//end all()

	/**
	 * An object's `@self` block, or an empty array when it has none.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function selfOf(array $object): array {
		$self = ($object['@self'] ?? []);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfOf()
}//end class
