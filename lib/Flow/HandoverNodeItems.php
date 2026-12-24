<?php

/**
 * Pipelinq Handover Node Items
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the hand-over flow nodes share: the record and id of an item, the
 * answer of a hand-over as a step failure, and an item that leaves with a
 * reference written on it.
 *
 * @category Flow
 * @package  OCA\Pipelinq\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use RuntimeException;

/**
 * Item helpers for the hand-over nodes.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */
final class HandoverNodeItems {

	/**
	 * The record an item carries: its `json`, or the item itself.
	 *
	 * @param mixed $item A flow item.
	 *
	 * @return array<string, mixed>
	 */
	public static function record(mixed $item): array {
		if (is_array($item) === false) {
			return [];
		}

		if (is_array($item['json'] ?? null) === true) {
			return $item['json'];
		}

		return $item;
	}//end record()

	/**
	 * The object id of an item: `@self.id`, else `id` or `uuid`.
	 *
	 * @param mixed $item A flow item.
	 *
	 * @return string The id, '' when it has none.
	 */
	public static function itemId(mixed $item): string {
		$record = self::record(item: $item);
		$self   = ($record['@self'] ?? null);
		if (is_array($self) === true && self::scalarId(value: ($self['id'] ?? null)) !== '') {
			return self::scalarId(value: $self['id']);
		}

		foreach (['id', 'uuid'] as $key) {
			if (self::scalarId(value: ($record[$key] ?? null)) !== '') {
				return self::scalarId(value: $record[$key]);
			}
		}

		return '';
	}//end itemId()

	/**
	 * A scalar id as a string, '' when the value is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function scalarId(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end scalarId()

	/**
	 * Fail the step when a hand-over did not succeed, with its reason.
	 *
	 * @param array{status: int, body: array<string, mixed>} $result The hand-over's answer.
	 *
	 * @return array<string, mixed> The answer's body, when it succeeded.
	 *
	 * @throws RuntimeException With the reason, when it did not.
	 */
	public static function succeeded(array $result): array {
		if ($result['status'] < 300) {
			return $result['body'];
		}

		$body   = $result['body'];
		$reason = ($body['message'] ?? $body['reason'] ?? $body['status'] ?? 'failed');
		throw new RuntimeException((string)$reason);
	}//end succeeded()

	/**
	 * The item with fields written on its record.
	 *
	 * @param mixed                $item   The flow item.
	 * @param array<string, mixed> $fields The fields to write.
	 *
	 * @return array<string, mixed>
	 */
	public static function with(mixed $item, array $fields): array {
		$json = array_merge(self::record(item: $item), $fields);
		if (is_array($item) === true && is_array($item['json'] ?? null) === true) {
			return array_merge($item, ['json' => $json]);
		}

		return $json;
	}//end with()
}//end class
