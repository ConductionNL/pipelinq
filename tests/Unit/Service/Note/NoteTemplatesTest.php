<?php

/**
 * NoteTemplates: the shipped and the configured note templates.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Note
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Note;

use OCA\Pipelinq\Service\Note\NoteTemplates;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The shipped list serves while nothing is configured, a configured list
 * replaces it (an empty one too), and a record kind gets its own and the
 * generic templates.
 */
#[CoversClass(\OCA\Pipelinq\Service\Note\NoteTemplates::class)]
class NoteTemplatesTest extends TestCase {

	/**
	 * The templates over a stored value.
	 *
	 * @param string $stored The app-config value.
	 *
	 * @return NoteTemplates The service.
	 */
	private function templates(string $stored): NoteTemplates {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === NoteTemplates::CONFIG_KEY ? $stored : $default)
		);

		return new NoteTemplates(appConfig: $appConfig);
	}//end templates()

	/**
	 * Nothing configured: the board's five templates.
	 *
	 * @return void
	 */
	public function testTheShippedTemplatesServeWhileNothingIsConfigured(): void {
		$names = array_column(array: $this->templates(stored: '')->forScope(scope: ''), column_key: 'name');

		$this->assertSame(['Eerste contact', 'Terugbelgesprek', 'Klachtafhandeling', 'Kwalificatiegesprek', 'Voorstel verstuurd'], $names);
	}//end testTheShippedTemplatesServeWhileNothingIsConfigured()

	/**
	 * A lead gets the generic and the lead templates, a client the generic and the client ones.
	 *
	 * @return void
	 */
	public function testARecordKindGetsItsOwnAndTheGenericTemplates(): void {
		$templates = $this->templates(stored: '');

		$this->assertSame(
			['eerste-contact', 'terugbelgesprek', 'kwalificatiegesprek', 'voorstel-verstuurd'],
			array_column(array: $templates->forScope(scope: 'lead'), column_key: 'id')
		);
		$this->assertSame(
			['eerste-contact', 'terugbelgesprek', 'klachtafhandeling'],
			array_column(array: $templates->forScope(scope: 'client'), column_key: 'id')
		);
	}//end testARecordKindGetsItsOwnAndTheGenericTemplates()

	/**
	 * The five shipped templates carry the record kind and note kind the spec names.
	 *
	 * @return void
	 */
	public function testTheShippedTemplatesCarryTheirScopeAndKind(): void {
		$shipped = [];
		foreach ($this->templates(stored: '')->forScope(scope: '') as $template) {
			$shipped[$template['name']] = [$template['for'], $template['kind']];
		}

		$this->assertSame(
			[
				'Eerste contact' => ['all', 'call'],
				'Terugbelgesprek' => ['all', 'call'],
				'Klachtafhandeling' => ['client', 'note'],
				'Kwalificatiegesprek' => ['lead', 'call'],
				'Voorstel verstuurd' => ['lead', 'email'],
			],
			$shipped
		);
	}//end testTheShippedTemplatesCarryTheirScopeAndKind()

	/**
	 * A configured list replaces the shipped one; an empty list means no templates.
	 *
	 * @return void
	 */
	public function testAConfiguredListReplacesTheShippedOne(): void {
		$list = '[{"id":"a","name":"Afspraak","for":"lead","kind":"meeting","body":"Op [datum]."}]';

		$this->assertSame(
			[['id' => 'a', 'name' => 'Afspraak', 'for' => 'lead', 'kind' => 'meeting', 'body' => 'Op [datum].']],
			$this->templates(stored: $list)->forScope(scope: 'lead')
		);
		$this->assertSame([], $this->templates(stored: $list)->forScope(scope: 'client'));
		$this->assertSame([], $this->templates(stored: '[]')->forScope(scope: 'lead'));
	}//end testAConfiguredListReplacesTheShippedOne()

	/**
	 * An unreadable stored value serves the shipped list rather than nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableValueServesTheShippedList(): void {
		$this->assertCount(5, $this->templates(stored: '{nope')->forScope(scope: ''));
	}//end testAnUnreadableValueServesTheShippedList()

	/**
	 * Only a list of complete templates with unique ids may be stored.
	 *
	 * @return void
	 */
	public function testOnlyAListOfCompleteTemplatesIsStorable(): void {
		$this->assertTrue(NoteTemplates::isStorable(raw: '[]'));
		$this->assertTrue(NoteTemplates::isStorable(raw: (string) json_encode(value: NoteTemplates::DEFAULTS)));
		$this->assertFalse(NoteTemplates::isStorable(raw: '{"id":"a"}'));
		$this->assertFalse(NoteTemplates::isStorable(raw: '["a template as plain text"]'));
		$this->assertFalse(NoteTemplates::isStorable(raw: '[{"id":"a","name":"A","for":"lead","kind":"call","body":" "}]'));
		$this->assertFalse(NoteTemplates::isStorable(raw: '[{"id":"a","name":"A","for":"case","kind":"call","body":"x"}]'));
		$this->assertFalse(NoteTemplates::isStorable(raw: '[{"id":"a","name":"A","for":"lead","kind":"fax","body":"x"}]'));
		$this->assertFalse(
			NoteTemplates::isStorable(raw: '[{"id":"a","name":"A","for":"all","kind":"call","body":"x"},{"id":"a","name":"B","for":"all","kind":"call","body":"y"}]')
		);
	}//end testOnlyAListOfCompleteTemplatesIsStorable()
}//end class
