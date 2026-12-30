<?php

/**
 * What the client and contact schemas declare for the create and edit forms.
 *
 * The forms are drawn from the register, so the language default, the help text
 * and the read-only flags a user meets in them are declared there. These tests
 * read the schemas the way OpenRegister receives them (the monolith with its
 * fragments laid over it). The dialogs themselves are not rendered here.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-forms/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

class ClientFormsDeclarationTest extends TestCase {

	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * The properties of a schema as OpenRegister receives them: the monolith with every fragment laid over it.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(string $slug): array {
		$files = glob(self::APP_ROOT . '/lib/Settings/register.d/*.json');
		sort($files);
		array_unshift($files, self::APP_ROOT . '/lib/Settings/pipelinq_register.json');

		$merged = [];
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			$schema  = ($decoded['components']['schemas'][$slug] ?? null);
			if (is_array($schema) === true) {
				$merged = array_replace_recursive($merged, ($schema['properties'] ?? []));
			}
		}

		$this->assertNotSame([], $merged, 'Positive control: the ' . $slug . ' schema was found.');

		return $merged;
	}//end properties()

	/**
	 * Neither schema fills `language` by default, so a client in English never carries `nl`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-forms/spec.md#scenario-new-client-in-english
	 */
	public function testNeitherSchemaDefaultsTheLanguage(): void {
		foreach (['client', 'contact'] as $slug) {
			$properties = $this->properties(slug: $slug);
			$this->assertArrayHasKey('language', $properties);
			$this->assertArrayNotHasKey('default', $properties['language'], $slug . ' language has no default.');
			$this->assertArrayHasKey('correspondenceLanguage', $properties);
			$this->assertArrayNotHasKey('default', $properties['correspondenceLanguage'], $slug . ' correspondence language has no default.');
		}
	}//end testNeitherSchemaDefaultsTheLanguage()

	/**
	 * The contact form's client field shows plain help, not the technical description.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-forms/spec.md#scenario-create-contact
	 */
	public function testTheContactClientFieldShowsPlainHelp(): void {
		$client = $this->properties(slug: 'contact')['client'];

		$this->assertSame('The client this person works for.', $client['description']);
		$this->assertStringNotContainsString('UUID reference', (string)$client['description']);
	}//end testTheContactClientFieldShowsPlainHelp()

	/**
	 * Name, email and phone are not read-only, so OpenRegister accepts a change from the Edit dialog.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-forms/spec.md#scenario-change-a-clients-phone
	 */
	public function testNameEmailAndPhoneCanBeWritten(): void {
		foreach (['client', 'contact'] as $slug) {
			$properties = $this->properties(slug: $slug);
			foreach (['name', 'email', 'phone'] as $field) {
				$this->assertArrayHasKey($field, $properties);
				$this->assertNotTrue(($properties[$field]['readOnly'] ?? false), $slug . ' ' . $field . ' is writable.');
			}
		}
	}//end testNameEmailAndPhoneCanBeWritten()
}//end class
