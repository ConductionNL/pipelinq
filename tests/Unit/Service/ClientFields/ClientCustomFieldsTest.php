<?php

/**
 * Tests for ClientCustomFields.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ClientFields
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

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\Service\ClientFields\ClientCustomFields;
use PHPUnit\Framework\TestCase;

/**
 * The field rules.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
final class ClientCustomFieldsTest extends TestCase {

	/**
	 * A label makes a camelCase ASCII key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testALabelMakesItsKey(): void {
		$rules = new ClientCustomFields();
		$this->assertSame(expected: 'contractnummer', actual: $rules->keyOf(label: 'Contractnummer'));
		$this->assertSame(expected: 'contractVerloopt', actual: $rules->keyOf(label: 'Contract verloopt'));
		$this->assertSame(expected: 'oudId', actual: $rules->keyOf(label: 'Oud ID'));
		$this->assertSame(expected: 'eenTweeDrie', actual: $rules->keyOf(label: 'Één - twee / drie'));
		$this->assertSame(expected: 'jaar', actual: $rules->keyOf(label: '2026 jaar'));
		$this->assertSame(expected: '', actual: $rules->keyOf(label: '!!!'));
	}//end testALabelMakesItsKey()

	/**
	 * The refusals name what is wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testRefusals(): void {
		$rules = new ClientCustomFields();
		$this->assertNull(actual: $rules->refusal(data: ['label' => 'Contractnummer', 'type' => 'text', 'maxLength' => 50]));
		$this->assertNull(actual: $rules->refusal(data: ['label' => 'Contractnummer', 'type' => 'text', 'maxLength' => '']));
		$this->assertNull(actual: $rules->refusal(data: ['label' => 'Contract verloopt', 'type' => 'date']));
		$this->assertNull(actual: $rules->refusal(data: ['label' => 'Medewerkers', 'type' => 'number']));
		$this->assertNull(actual: $rules->refusal(data: ['label' => 'Niveau', 'type' => 'choice', 'options' => 'Brons, Zilver']));

		$refused = [
			['label', ['label' => '  ', 'type' => 'text']],
			['label', ['label' => str_repeat('a', 81), 'type' => 'text']],
			['label', ['label' => '123', 'type' => 'text']],
			['type', ['label' => 'A', 'type' => 'file']],
			['1 to 1000', ['label' => 'A', 'type' => 'text', 'maxLength' => 0]],
			['1 to 1000', ['label' => 'A', 'type' => 'text', 'maxLength' => 1001]],
			['1 to 1000', ['label' => 'A', 'type' => 'text', 'maxLength' => '5.5']],
			['2 to 50', ['label' => 'A', 'type' => 'choice', 'options' => 'Een']],
			['only once', ['label' => 'A', 'type' => 'choice', 'options' => ['Een', 'een']]],
			['80', ['label' => 'A', 'type' => 'choice', 'options' => ['Een', str_repeat('b', 81)]]],
		];
		foreach ($refused as [$needle, $data]) {
			$this->assertStringContainsString(needle: $needle, haystack: (string) $rules->refusal(data: $data));
		}
	}//end testRefusals()

	/**
	 * Each type becomes its schema property; a choice is facetable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testEachTypeBecomesItsProperty(): void {
		$rules = new ClientCustomFields();
		$text = $rules->normalise(data: ['label' => ' Contractnummer ', 'type' => 'text', 'maxLength' => '50']);
		$this->assertSame(expected: ['key' => 'contractnummer', 'label' => 'Contractnummer', 'type' => 'text', 'maxLength' => 50], actual: $text);
		$this->assertSame(expected: ['type' => 'string', 'title' => 'Contractnummer', 'maxLength' => 50], actual: $rules->property(field: $text));

		$choice = $rules->normalise(data: ['label' => 'Accountniveau', 'type' => 'choice', 'options' => 'Brons, Zilver, ,Goud']);
		$this->assertSame(
			expected: ['type' => 'string', 'title' => 'Accountniveau', 'enum' => ['Brons', 'Zilver', 'Goud'], 'facetable' => true],
			actual: $rules->property(field: $choice)
		);

		$date = $rules->normalise(data: ['label' => 'Contract verloopt', 'type' => 'date', 'maxLength' => 9]);
		$this->assertArrayNotHasKey(key: 'maxLength', array: $date);
		$this->assertSame(expected: ['type' => 'string', 'title' => 'Contract verloopt', 'format' => 'date'], actual: $rules->property(field: $date));

		$number = $rules->normalise(data: ['label' => 'Medewerkers', 'type' => 'number']);
		$this->assertSame(expected: ['type' => 'number', 'title' => 'Medewerkers'], actual: $rules->property(field: $number));

		$merged = $rules->withFields(properties: ['name' => ['type' => 'string']], fields: [$number]);
		$this->assertSame(expected: ['name', 'medewerkers'], actual: array_keys($merged));
	}//end testEachTypeBecomesItsProperty()

	/**
	 * A stored list keeps each field's key; a broken value or row is dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testTheStoredListKeepsItsKeys(): void {
		$rules = new ClientCustomFields();
		$this->assertSame(expected: [], actual: $rules->fromStored(stored: ''));
		$this->assertSame(expected: [], actual: $rules->fromStored(stored: '{broken'));

		$stored = (string) json_encode([
			['key' => 'oudId', 'label' => 'Legacy ID', 'type' => 'text'],
			['label' => 'Kapot', 'type' => 'file'],
			'nonsense',
		]);
		$this->assertSame(
			expected: [['key' => 'oudId', 'label' => 'Legacy ID', 'type' => 'text']],
			actual: $rules->fromStored(stored: $stored)
		);
	}//end testTheStoredListKeepsItsKeys()

	/**
	 * A stored row whose key is empty or not a string gets the key its label makes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testAnEmptyStoredKeyFallsBackToTheLabel(): void {
		$rules  = new ClientCustomFields();
		$stored = (string) json_encode([
			['key' => '', 'label' => 'Legacy ID', 'type' => 'text'],
			['key' => 7, 'label' => 'Branche code', 'type' => 'text'],
		]);

		$this->assertSame(
			expected: [
				['key' => $rules->keyOf(label: 'Legacy ID'), 'label' => 'Legacy ID', 'type' => 'text'],
				['key' => $rules->keyOf(label: 'Branche code'), 'label' => 'Branche code', 'type' => 'text'],
			],
			actual: $rules->fromStored(stored: $stored)
		);
	}//end testAnEmptyStoredKeyFallsBackToTheLabel()

	/**
	 * Options come from a comma list or an array, trimmed and without empties;
	 * anything else gives none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testTheOptions(): void {
		$rules = new ClientCustomFields();
		$this->assertSame(expected: ['Goud', 'Zilver'], actual: $rules->options(value: ' Goud, ,Zilver '));
		$this->assertSame(expected: ['A', '1'], actual: $rules->options(value: ['A', '', 1]));
		$this->assertSame(expected: [], actual: $rules->options(value: 42));
		$this->assertSame(expected: [], actual: $rules->options(value: null));
	}//end testTheOptions()
}//end class
