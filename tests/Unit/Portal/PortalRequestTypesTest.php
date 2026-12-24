<?php

/**
 * Tests for PortalRequestTypes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-a-client-request-names-its-type-and-the-fields-of-that-type
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalRequestTypes;
use PHPUnit\Framework\TestCase;

/**
 * The request types and their choice lists.
 */
class PortalRequestTypesTest extends TestCase {
	/**
	 * The request type field offers the four standard types, without escapes.
	 *
	 * @return void
	 */
	public function testTheRequestActionOffersTheFourTypes(): void {
		$this->assertContains(needle: 'requestType', haystack: PortalRequestTypes::fields());

		$values = array_column(array: PortalRequestTypes::optionsProviders()['requestType']['options'], column_key: 'value');
		$this->assertSame(expected: ['bug', 'storing', 'vraag', 'aanvraag'], actual: $values);
	}//end testTheRequestActionOffersTheFourTypes()

	/**
	 * Every per-type choice list ends with Anders and N.v.t.
	 *
	 * @return void
	 */
	public function testEveryChoiceListEndsWithAndersAndNvt(): void {
		$providers = PortalRequestTypes::optionsProviders();
		foreach (['affectedApp', 'topic', 'appToInstall'] as $field) {
			$this->assertSame(expected: 'static', actual: $providers[$field]['type']);
			$last = array_slice(array: $providers[$field]['options'], offset: -2);
			$this->assertSame(
				expected: [['value' => 'anders', 'label' => 'Anders'], ['value' => 'nvt', 'label' => 'N.v.t.']],
				actual: $last,
				message: "{$field} ends with Anders and N.v.t."
			);
		}

		$apps = array_column(array: $providers['affectedApp']['options'], column_key: 'value');
		$this->assertContains(needle: 'opencatalogi', haystack: $apps);
		$this->assertNotContains(needle: 'werkplek', haystack: $apps);
	}//end testEveryChoiceListEndsWithAndersAndNvt()

	/**
	 * Every field a type asks for is a field of the action, with a label.
	 *
	 * @return void
	 */
	public function testEveryTypeFieldIsWhitelistedAndLabelled(): void {
		$configs = PortalRequestTypes::fieldConfigs();
		foreach (PortalRequestTypes::TYPE_FIELDS as $type => $fields) {
			$this->assertArrayHasKey(key: $type, array: PortalRequestTypes::TYPES);
			foreach ($fields as $field) {
				$this->assertContains(needle: $field, haystack: PortalRequestTypes::fields());
				$this->assertArrayHasKey(key: 'label', array: $configs[$field]);
			}
		}
	}//end testEveryTypeFieldIsWhitelistedAndLabelled()

	/**
	 * A field only some types ask for shows only for those types; the
	 * environment, which every type asks for, always shows.
	 *
	 * @return void
	 */
	public function testATypeFieldShowsOnlyForItsTypes(): void {
		$configs = PortalRequestTypes::fieldConfigs();

		$this->assertSame(
			expected: ['field' => 'requestType', 'op' => 'in', 'value' => ['bug', 'storing']],
			actual: $configs['affectedApp']['visibleWhen']
		);
		$this->assertSame(expected: ['vraag'], actual: $configs['topic']['visibleWhen']['value']);
		$this->assertSame(expected: ['aanvraag'], actual: $configs['appToInstall']['visibleWhen']['value']);
		$this->assertArrayNotHasKey(key: 'visibleWhen', array: $configs['environment']);
		$this->assertArrayNotHasKey(key: 'visibleWhen', array: $configs['requestType']);
	}//end testATypeFieldShowsOnlyForItsTypes()

	/**
	 * The environment is picked from the client's own stackiq environments,
	 * by id (the uuid the ticket stores), labelled with the host.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-request-types/specs/portal-contribution/spec.md#requirement-the-environment-is-picked-from-the-clients-own-environments
	 */
	public function testTheEnvironmentIsPickedFromTheClientsOwnEnvironments(): void {
		$this->assertSame(
			expected: [
				'type' => 'collection',
				'register' => 'stackiq',
				'schema' => 'clientEnvironment',
				'labelField' => 'host',
				'valueField' => 'id',
				'descriptionField' => 'packageName',
			],
			actual: PortalRequestTypes::optionsProviders()['environment']
		);
		$this->assertContains(needle: 'environment', haystack: PortalRequestTypes::fields());
	}//end testTheEnvironmentIsPickedFromTheClientsOwnEnvironments()
}//end class
