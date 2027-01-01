<?php

/**
 * Pipelinq ProspectClientForm.
 *
 * The client form a prospect becomes when it is added as a client.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Builds the organisation form that the contact-first create takes from one
 * prospect: its trade name, its street and place as the address, and its KVK
 * number and SBI description as the notes. The same fields the list view sent
 * from the browser, so adding a prospect can move behind a server route.
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
 */
class ProspectClientForm {

	/**
	 * The client form for a prospect.
	 *
	 * @param array<string, mixed> $prospect    The prospect.
	 * @param string               $unknownName The name to use when the prospect has no trade name.
	 *
	 * @return array{name: string, type: string, address: string, notes: string}
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
	 */
	public static function fromProspect(array $prospect, string $unknownName): array {
		$address = (array)($prospect['address'] ?? []);
		$name    = trim((string)($prospect['tradeName'] ?? ''));

		if ($name === '') {
			$name = $unknownName;
		}

		return [
			'name'    => $name,
			'type'    => 'organization',
			'address' => self::joined(parts: [(string)($address['street'] ?? ''), (string)($address['city'] ?? '')], glue: ', '),
			'notes'   => self::notesOf(prospect: $prospect),
		];
	}//end fromProspect()

	/**
	 * The notes of the new client: its KVK number and industry.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 *
	 * @return string
	 */
	private static function notesOf(array $prospect): string {
		$notes = [];
		$kvk   = trim((string)($prospect['kvkNumber'] ?? ''));
		if ($kvk !== '') {
			$notes[] = 'KVK: '.$kvk;
		}

		$notes[] = trim((string)($prospect['sbiDescription'] ?? ''));

		return self::joined(parts: $notes, glue: ' | ');
	}//end notesOf()

	/**
	 * The non-empty parts, joined.
	 *
	 * @param array<int, string> $parts The parts.
	 * @param string             $glue  What goes between them.
	 *
	 * @return string
	 */
	private static function joined(array $parts, string $glue): string {
		$kept = array_filter(
			array: array_map(callback: 'trim', array: $parts),
			callback: static fn (string $part): bool => $part !== ''
		);

		return implode(separator: $glue, array: $kept);
	}//end joined()
}//end class
