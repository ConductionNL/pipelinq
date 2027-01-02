<?php

/**
 * Pipelinq ClientCustomFields.
 *
 * The rules of the custom client fields an admin keeps on Algemeen >
 * Eigen klantvelden (board PqAdmin): what a field holds, what is refused,
 * and the client schema property each field becomes in OpenRegister.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ClientFields;

use OCA\Pipelinq\Kernel\AppIdentity;

/**
 * Pure rules: no storage, no OpenRegister.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
class ClientCustomFields {

	/**
	 * The app config the list and the client schema are read from.
	 *
	 * @var string
	 */
	public const APP = AppIdentity::APP_ID;

	/**
	 * The app-config key holding the fields as JSON.
	 *
	 * @var string
	 */
	public const KEY = 'client_custom_fields';

	/**
	 * The types a field can have.
	 *
	 * @var string[]
	 */
	public const TYPES = ['text', 'choice', 'date', 'number'];

	/**
	 * The longest label.
	 *
	 * @var integer
	 */
	private const MAX_LABEL = 80;

	/**
	 * The largest maximum length of a text field.
	 *
	 * @var integer
	 */
	private const MAX_LENGTH = 1000;

	/**
	 * The fewest and most options of a choice.
	 *
	 * @var integer[]
	 */
	private const OPTION_COUNT = [2, 50];

	/**
	 * The longest option.
	 *
	 * @var integer
	 */
	private const MAX_OPTION = 80;

	/**
	 * The stored fields; a broken or absent value reads as none.
	 *
	 * @param string $stored The app-config value.
	 *
	 * @return array<int, array<string, mixed>> The fields, each normalised.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function fromStored(string $stored): array {
		$decoded = json_decode($stored, true);
		if (is_array($decoded) === false) {
			return [];
		}

		$fields = [];
		foreach (array_filter($decoded, 'is_array') as $row) {
			if ($this->refusal(data: $row) !== null) {
				continue;
			}

			// The key it was stored under is kept when it is a non-empty string.
			$storedKey = array_filter(['key' => ($row['key'] ?? null)], static fn (mixed $key): bool => is_string($key) === true && $key !== '');
			$fields[]  = array_merge($this->normalise(data: $row), $storedKey);
		}

		return $fields;
	}//end fromStored()

	/**
	 * The key a label makes: camelCase ASCII letters and digits, starting with a letter.
	 *
	 * @param string $label The label.
	 *
	 * @return string The key; empty when the label holds no letter.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function keyOf(string $label): string {
		$ascii = $this->ascii(text: $label);
		$words = preg_split('/[^A-Za-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);
		$key = '';
		if ($words === false) {
			$words = [];
		}

		foreach ($words as $word) {
			$key .= ucfirst(strtolower($word));
		}

		return lcfirst((string) preg_replace('/^[0-9]+/', '', $key));
	}//end keyOf()

	/**
	 * Why a submitted field is refused, or null when it is fine.
	 *
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return string|null The reason, in English; the page translates it.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function refusal(array $data): ?string {
		if ($this->labelIsValid(label: trim((string) ($data['label'] ?? ''))) === false) {
			return 'Give the field a label of at most 80 characters with at least one letter.';
		}

		$type = ($data['type'] ?? '');
		if (in_array($type, self::TYPES, true) === false) {
			return 'Choose a type: text, choice, date or number.';
		}

		if ($type === 'text') {
			return $this->lengthRefusal(maxLength: ($data['maxLength'] ?? null));
		}

		if ($type === 'choice') {
			return $this->optionsRefusal(options: $this->options(value: ($data['options'] ?? null)));
		}

		return null;
	}//end refusal()

	/**
	 * Whether a label is short enough and yields a key.
	 *
	 * @param string $label The trimmed label.
	 *
	 * @return bool True when the label is acceptable.
	 */
	private function labelIsValid(string $label): bool {
		return $label !== '' && mb_strlen($label) <= self::MAX_LABEL && $this->keyOf(label: $label) !== '';
	}//end labelIsValid()

	/**
	 * The field as stored: label, key from the label, type, and the type's details.
	 *
	 * @param array<string, mixed> $data A field that passed refusal().
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function normalise(array $data): array {
		$label = trim((string) $data['label']);
		$field = ['key' => $this->keyOf(label: $label), 'label' => $label, 'type' => (string) $data['type']];
		if ($field['type'] === 'text' && $this->isBlank(value: ($data['maxLength'] ?? null)) === false) {
			$field['maxLength'] = (int) $data['maxLength'];
		}

		if ($field['type'] === 'choice') {
			$field['options'] = $this->options(value: $data['options']);
		}

		return $field;
	}//end normalise()

	/**
	 * The client schema property a field becomes.
	 *
	 * @param array<string, mixed> $field A stored field.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function property(array $field): array {
		$property = ['type' => 'string', 'title' => (string) $field['label']];
		switch ($field['type']) {
			case 'number':
				$property['type'] = 'number';
				break;
			case 'date':
				$property['format'] = 'date';
				break;
			case 'choice':
				$property['enum'] = array_values((array) ($field['options'] ?? []));
				$property['facetable'] = true;
				break;
			default:
				if (isset($field['maxLength']) === true) {
					$property['maxLength'] = (int) $field['maxLength'];
				}
		}

		return $property;
	}//end property()

	/**
	 * The client schema properties with the fields in them; a field replaces
	 * the property of its key.
	 *
	 * @param array<string, mixed>             $properties The schema's properties.
	 * @param array<int, array<string, mixed>> $fields     The stored fields.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function withFields(array $properties, array $fields): array {
		foreach ($fields as $field) {
			$properties[(string) $field['key']] = $this->property(field: $field);
		}

		return $properties;
	}//end withFields()

	/**
	 * The options of a choice: a list, or one text separated by commas; trimmed, empties dropped.
	 *
	 * @param mixed $value The submitted options.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function options(mixed $value): array {
		if (is_string($value) === true) {
			$value = explode(',', $value);
		}

		if (is_array($value) === false) {
			return [];
		}

		$options = [];
		foreach ($value as $option) {
			$option = trim((string) $option);
			if ($option !== '') {
				$options[] = $option;
			}
		}

		return $options;
	}//end options()

	/**
	 * Why a maximum length is refused, or null.
	 *
	 * @param mixed $maxLength The submitted maximum length; empty means none.
	 *
	 * @return string|null
	 */
	private function lengthRefusal(mixed $maxLength): ?string {
		if ($this->isBlank(value: $maxLength) === true) {
			return null;
		}

		if (preg_match('/^[0-9]+$/', trim((string) $maxLength)) !== 1 || (int) $maxLength < 1 || (int) $maxLength > self::MAX_LENGTH) {
			return 'The maximum length is a whole number from 1 to 1000.';
		}

		return null;
	}//end lengthRefusal()

	/**
	 * Why the options of a choice are refused, or null.
	 *
	 * @param string[] $options The options.
	 *
	 * @return string|null
	 */
	private function optionsRefusal(array $options): ?string {
		if (count($options) < self::OPTION_COUNT[0] || count($options) > self::OPTION_COUNT[1]) {
			return 'A choice has 2 to 50 options, separated by commas.';
		}

		$seen = [];
		foreach ($options as $option) {
			$refusal = $this->optionRefusal(option: $option, seen: $seen);
			if ($refusal !== null) {
				return $refusal;
			}

			$seen[mb_strtolower($option)] = true;
		}

		return null;
	}//end optionsRefusal()

	/**
	 * Why one option of a choice is refused: too long, or already given (case ignored); or null.
	 *
	 * @param string              $option The option.
	 * @param array<string, true> $seen   The options before it, lower-cased.
	 *
	 * @return string|null
	 */
	private function optionRefusal(string $option, array $seen): ?string {
		if (mb_strlen($option) > self::MAX_OPTION) {
			return 'An option has at most 80 characters.';
		}

		if (isset($seen[mb_strtolower($option)]) === true) {
			return 'Each option may appear only once.';
		}

		return null;
	}//end optionRefusal()

	/**
	 * Whether a value is absent or empty text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isBlank(mixed $value): bool {
		return $value === null || (is_string($value) === true && trim($value) === '');
	}//end isBlank()

	/**
	 * Text with accents taken off, so "Één" makes "een".
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function ascii(string $text): string {
		$normalised = $text;
		if (function_exists('normalizer_normalize') === true) {
			$normalised = normalizer_normalize($text, \Normalizer::FORM_D);
		}

		return (string) preg_replace('/\p{Mn}+/u', '', (string) $normalised);
	}//end ascii()
}//end class
