<?php

/**
 * Pipelinq ClientVcardBuilder.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Writes one client as an RFC 6350 vCard (version 4.0).
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */
class ClientVcardBuilder {
	/**
	 * The vCard text for a client's data: FN, EMAIL, TEL, ADR and URL when filled.
	 *
	 * @param array<string, mixed> $client The client's object data.
	 *
	 * @return string The vCard, CRLF line ends.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-client-export
	 */
	public function build(array $client): string {
		$name = $this->text(value: $client['name'] ?? '');
		$isPerson = ($client['type'] ?? '') === 'person';
		$lines = ['BEGIN:VCARD', 'VERSION:4.0', 'KIND:org', 'FN:'.$name];
		if ($isPerson === true) {
			$lines[2] = 'KIND:individual';
		}

		if ($isPerson === false) {
			$lines[] = 'ORG:'.$name;
		}

		foreach (['email' => 'EMAIL', 'phone' => 'TEL'] as $field => $property) {
			$value = $this->text(value: $client[$field] ?? '');
			if ($value !== '') {
				$lines[] = $property.':'.$value;
			}
		}

		$address = $this->text(value: $client['address'] ?? '');
		if ($address !== '') {
			$lines[] = 'ADR:;;'.$address.';;;;';
		}

		$website = trim((string)($client['website'] ?? ''));
		if ($website !== '') {
			$lines[] = 'URL:'.str_replace(["\r", "\n"], '', $website);
		}

		$lines[] = 'END:VCARD';

		return implode("\r\n", $lines)."\r\n";
	}//end build()

	/**
	 * A value escaped for a vCard text property.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string The escaped text.
	 */
	private function text(mixed $value): string {
		$text = '';
		if (is_scalar($value) === true) {
			$text = trim((string)$value);
		}

		$text = str_replace(['\\', ';', ','], ['\\\\', '\\;', '\\,'], $text);

		return str_replace(["\r\n", "\r", "\n"], '\\n', $text);
	}//end text()
}//end class
