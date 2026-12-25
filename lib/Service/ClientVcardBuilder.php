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
		$lines = array_merge(
			['BEGIN:VCARD', 'VERSION:4.0'],
			$this->identityLines(client: $client),
			$this->contactLines(client: $client),
			['END:VCARD']
		);

		return implode("\r\n", $lines)."\r\n";
	}//end build()

	/**
	 * KIND and FN, and for an organisation ORG: a person is an individual,
	 * everything else an organisation.
	 *
	 * @param array<string, mixed> $client The client.
	 *
	 * @return array<int, string>
	 */
	private function identityLines(array $client): array {
		$name = $this->text(value: $client['name'] ?? '');
		if (($client['type'] ?? '') === 'person') {
			return ['KIND:individual', 'FN:'.$name];
		}

		return ['KIND:org', 'FN:'.$name, 'ORG:'.$name];
	}//end identityLines()

	/**
	 * EMAIL, TEL, ADR and URL, each only when the client has it.
	 *
	 * @param array<string, mixed> $client The client.
	 *
	 * @return array<int, string>
	 */
	private function contactLines(array $client): array {
		$lines = [];
		foreach (['email' => 'EMAIL:%s', 'phone' => 'TEL:%s', 'address' => 'ADR:;;%s;;;;'] as $field => $format) {
			$value = $this->text(value: $client[$field] ?? '');
			if ($value !== '') {
				$lines[] = sprintf($format, $value);
			}
		}

		$website = trim((string)($client['website'] ?? ''));
		if ($website !== '') {
			$lines[] = 'URL:'.str_replace(["\r", "\n"], '', $website);
		}

		return $lines;
	}//end contactLines()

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
