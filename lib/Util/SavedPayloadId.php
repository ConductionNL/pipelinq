<?php

/**
 * Pipelinq SavedPayloadId.
 *
 * The object id of a saved OpenRegister payload.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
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

namespace OCA\Pipelinq\Util;

/**
 * Reads uuid, id or slug from a payload, then from its @self block.
 *
 * @spec exclude result-shape plumbing shared by register writers, no behavioural spec surface.
 */
trait SavedPayloadId {

	/**
	 * Extract the object id from a saved payload.
	 *
	 * @param array<string, mixed> $payload Payload.
	 *
	 * @return string Id (uuid / id / slug) or empty.
	 *
	 * @spec exclude result-shape plumbing shared by register writers, no behavioural spec surface.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Flat fallback chain over candidate
	 *  id keys; each branch is an independent early return.
	 */
	private function extractId(array $payload): string {
		$id = $this->firstScalarId(source: $payload);
		if ($id !== '') {
			return $id;
		}

		$self = ($payload['@self'] ?? null);
		if (is_array($self) === true) {
			return $this->firstScalarId(source: $self);
		}

		return '';
	}//end extractId()

	/**
	 * The first non-empty scalar of uuid, id and slug.
	 *
	 * @param array<mixed> $source A payload or its `@self` block.
	 *
	 * @return string The id, or an empty string.
	 */
	private function firstScalarId(array $source): string {
		foreach (['uuid', 'id', 'slug'] as $key) {
			$text = $this->scalarText(value: ($source[$key] ?? null));
			if ($text !== '') {
				return $text;
			}
		}

		return '';
	}//end firstScalarId()

	/**
	 * A scalar as text; anything else is an empty string.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string
	 */
	private function scalarText(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end scalarText()
}//end trait

