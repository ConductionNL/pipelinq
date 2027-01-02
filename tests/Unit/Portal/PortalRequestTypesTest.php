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
	 * Each type is a card with the board's label and a line under it.
	 *
	 * @return void
	 */
	public function testEachTypeIsACardWithItsLine(): void {
		$options = PortalRequestTypes::optionsProviders()['requestType']['options'];

		$this->assertSame(
			expected: ['Bug melden', 'Storing melden', 'Vraag stellen', 'App of omgeving aanvragen'],
			actual: array_column(array: $options, column_key: 'label')
		);
		$this->assertSame(expected: 'Iets werkt anders dan het hoort.', actual: $options[0]['description']);
		$this->assertSame(expected: 'Een app erbij, een omgeving of meer ruimte.', actual: $options[3]['description']);
	}//end testEachTypeIsACardWithItsLine()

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
	 * The type is drawn as a radio card group, the per-type lists as choice pills.
	 *
	 * @return void
	 */
	public function testTheTypeIsACardGroupAndTheListsArePills(): void {
		$configs = PortalRequestTypes::fieldConfigs();

		$this->assertSame(expected: 'choices', actual: $configs['requestType']['widget']);
		foreach (['environment', 'affectedApp', 'topic', 'appToInstall'] as $field) {
			$this->assertSame(expected: 'pills', actual: $configs[$field]['widget'], message: $field);
		}
	}//end testTheTypeIsACardGroupAndTheListsArePills()

	/**
	 * The environment is one of the client's own stackiq environments, then anders and nvt.
	 *
	 * @return void
	 */
	public function testTheEnvironmentComesFromTheClientsEnvironments(): void {
		$configs = PortalRequestTypes::fieldConfigs();

		$this->assertSame(
			expected: [
				'app' => 'stackiq',
				'collection' => 'clientEnvironments',
				'value' => 'id',
				'label' => 'host',
				'extra' => [['value' => 'anders', 'label' => 'Anders'], ['value' => 'nvt', 'label' => 'N.v.t.']],
			],
			actual: $configs['environment']['optionsFrom']
		);
	}//end testTheEnvironmentComesFromTheClientsEnvironments()

	/**
	 * The type, environment and app ask in the words of board PtTicketNew.
	 *
	 * @return void
	 */
	public function testTheFieldsAskInTheBoardsWords(): void {
		$configs = PortalRequestTypes::fieldConfigs();

		$this->assertSame(expected: 'Soort ticket', actual: $configs['requestType']['label']);
		$this->assertSame(expected: 'Waar gebeurde het?', actual: $configs['environment']['label']);
		$this->assertSame(expected: 'In welke app?', actual: $configs['affectedApp']['label']);
		$this->assertSame(
			expected: [['when' => ['field' => 'requestType', 'op' => 'in', 'value' => ['bug', 'storing']], 'label' => 'Wat ging er mis?']],
			actual: PortalRequestTypes::descriptionLabels()
		);
	}//end testTheFieldsAskInTheBoardsWords()

	/**
	 * The app follows the chosen environment's apps, then anders and nvt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-app-follows-the-chosen-environment
	 */
	public function testTheAppFollowsTheChosenEnvironment(): void {
		$from = PortalRequestTypes::fieldConfigs()['affectedApp']['optionsFrom'];

		$this->assertSame(expected: 'clientEnvironments', actual: $from['collection']);
		$this->assertSame(expected: 'apps', actual: $from['list']);
		$this->assertSame(expected: 'environment', actual: $from['dependsOn']);
		$this->assertSame(expected: ['name', 'name'], actual: [$from['value'], $from['label']]);
		$this->assertSame(
			expected: [['value' => 'anders', 'label' => 'Anders'], ['value' => 'nvt', 'label' => 'N.v.t.']],
			actual: $from['extra']
		);
		$this->assertArrayHasKey(key: 'affectedApp', array: PortalRequestTypes::optionsProviders());
	}//end testTheAppFollowsTheChosenEnvironment()

	/**
	 * A bug or an outage asks when and how many people; an application its wanted start.
	 *
	 * @return void
	 */
	public function testABugAsksWhenAndHowManyAndAnApplicationItsStart(): void {
		$configs = PortalRequestTypes::fieldConfigs();
		foreach (['noticedAt', 'impactScope', 'desiredStart'] as $field) {
			$this->assertContains(needle: $field, haystack: PortalRequestTypes::fields());
		}

		$this->assertSame(expected: ['bug', 'storing'], actual: $configs['noticedAt']['visibleWhen']['value']);
		$this->assertSame(expected: ['bug', 'storing'], actual: $configs['impactScope']['visibleWhen']['value']);
		$this->assertSame(expected: ['aanvraag'], actual: $configs['desiredStart']['visibleWhen']['value']);
		$this->assertSame(expected: 'datetime', actual: $configs['noticedAt']['input']);
		$this->assertSame(expected: 'date', actual: $configs['desiredStart']['input']);
		$this->assertSame(expected: 'pills', actual: $configs['impactScope']['widget']);

		$options = PortalRequestTypes::optionsProviders()['impactScope']['options'];
		$this->assertSame(
			expected: ['alleenIk', 'enkelen', 'iedereen', 'nvt'],
			actual: array_column(array: $options, column_key: 'value')
		);
	}//end testABugAsksWhenAndHowManyAndAnApplicationItsStart()

	/**
	 * An application for an environment asks for the organisation, the package,
	 * the number of users, the address and the data location (pipelinq#7019).
	 *
	 * @return void
	 */
	public function testAnEnvironmentRequestAsksForItsFiveDetails(): void {
		$configs = PortalRequestTypes::fieldConfigs();
		$five = ['organisationName', 'package', 'userCount', 'requestedAddress', 'dataLocation'];
		foreach ($five as $field) {
			$this->assertContains(needle: $field, haystack: PortalRequestTypes::fields());
			$this->assertContains(needle: $field, haystack: PortalRequestTypes::TYPE_FIELDS['aanvraag']);
			$this->assertSame(
				expected: ['field' => 'requestType', 'op' => 'in', 'value' => ['aanvraag']],
				actual: $configs[$field]['visibleWhen'],
				message: "{$field} shows for an application only"
			);
			$this->assertArrayNotHasKey(key: 'required', array: $configs[$field], message: "{$field} stays optional");
		}

		$this->assertSame(expected: 'Pakket', actual: $configs['package']['label']);
		$this->assertSame(expected: 'Aantal gebruikers', actual: $configs['userCount']['label']);
		$this->assertSame(expected: 'number', actual: $configs['userCount']['input']);
		$this->assertSame(expected: 'pills', actual: $configs['package']['widget']);
		$this->assertSame(expected: 'pills', actual: $configs['dataLocation']['widget']);
		$this->assertArrayNotHasKey(key: 'widget', array: $configs['organisationName']);
	}//end testAnEnvironmentRequestAsksForItsFiveDetails()

	/**
	 * A bug, an outage or a question never asks for the environment details.
	 *
	 * @return void
	 */
	public function testOtherTypesDoNotAskForTheEnvironmentDetails(): void {
		foreach (['bug', 'storing', 'vraag'] as $type) {
			foreach (['organisationName', 'package', 'userCount', 'requestedAddress', 'dataLocation'] as $field) {
				$this->assertNotContains(needle: $field, haystack: PortalRequestTypes::TYPE_FIELDS[$type]);
			}
		}
	}//end testOtherTypesDoNotAskForTheEnvironmentDetails()

	/**
	 * The package and the data location are choices, each ending with Anders and N.v.t.
	 *
	 * @return void
	 */
	public function testThePackageAndTheDataLocationAreChoices(): void {
		$providers = PortalRequestTypes::optionsProviders();

		$this->assertSame(expected: 'static', actual: $providers['package']['type']);
		$this->assertSame(
			expected: ['start', 'gemeente', 'gemeentePlus', 'anders', 'nvt'],
			actual: array_column(array: $providers['package']['options'], column_key: 'value')
		);
		$this->assertSame(
			expected: ['nl', 'eu', 'anders', 'nvt'],
			actual: array_column(array: $providers['dataLocation']['options'], column_key: 'value')
		);
		$this->assertSame(expected: 'Nederland', actual: $providers['dataLocation']['options'][0]['label']);
		$this->assertArrayNotHasKey(key: 'userCount', array: $providers);
	}//end testThePackageAndTheDataLocationAreChoices()
}//end class
