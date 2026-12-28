<?php

/**
 * Tests for the validation rules the client schema declares in the register: the rules
 * OpenRegister enforces when a client is created or updated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-management/spec.md
 */
class ClientSchemaConstraintsTest extends TestCase {

	/**
	 * The client schema as the register file ships it.
	 *
	 * @return array<string, mixed>
	 */
	private function clientSchema(): array {
		$register = json_decode(
			json: (string)file_get_contents(filename: dirname(path: __DIR__, levels: 3) . '/lib/Settings/pipelinq_register.json'),
			associative: true,
		);

		return $register['components']['schemas']['client'];
	}//end clientSchema()

	/**
	 * A client needs a name and a type.
	 *
	 * @return void
	 */
	public function testNameAndTypeAreRequired(): void {
		$this->assertEqualsCanonicalizing(expected: ['name', 'type'], actual: $this->clientSchema()['required']);
	}//end testNameAndTypeAreRequired()

	/**
	 * A name is one to 255 characters, so an empty or 256-character name is refused.
	 *
	 * @return void
	 */
	public function testNameIsOneToTwoHundredFiftyFiveCharacters(): void {
		$name = $this->clientSchema()['properties']['name'];

		$this->assertSame(expected: 'string', actual: $name['type']);
		$this->assertSame(expected: 1, actual: $name['minLength']);
		$this->assertSame(expected: 255, actual: $name['maxLength']);
	}//end testNameIsOneToTwoHundredFiftyFiveCharacters()

	/**
	 * The type is person or organization and nothing else, a person unless said otherwise.
	 *
	 * @return void
	 */
	public function testTypeIsPersonOrOrganization(): void {
		$type = $this->clientSchema()['properties']['type'];

		$this->assertSame(expected: ['person', 'organization'], actual: $type['enum']);
		$this->assertSame(expected: 'person', actual: $type['default']);
	}//end testTypeIsPersonOrOrganization()

	/**
	 * The e-mail address and the website are checked by format.
	 *
	 * @return void
	 */
	public function testEmailAndWebsiteAreFormatChecked(): void {
		$properties = $this->clientSchema()['properties'];

		$this->assertSame(expected: 'email', actual: $properties['email']['format']);
		$this->assertSame(expected: 'uri', actual: $properties['website']['format']);
	}//end testEmailAndWebsiteAreFormatChecked()
}//end class
