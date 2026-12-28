<?php

/**
 * Unit tests for ClientCustomFieldStore.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The app-config side of the custom client fields.
 */
#[CoversClass(ClientCustomFieldStore::class)]
final class ClientCustomFieldStoreTest extends TestCase {

	/**
	 * The fields are read from and written to the `client_custom_fields` key of the app, re-indexed and unescaped.
	 *
	 * @return void
	 */
	public function testTheFieldsRoundTripThroughTheAppConfig(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->expects($this->once())->method('setValueString')
			->with('pipelinq', 'client_custom_fields', '[{"key":"kvk","label":"Zaak / één"}]');
		$appConfig->method('getValueString')->with('pipelinq', 'client_custom_fields', '')->willReturn('[{"key":"kvk"}]');
		$store = new ClientCustomFieldStore(appConfig: $appConfig);

		$store->write(fields: [3 => ['key' => 'kvk', 'label' => 'Zaak / één']]);

		$this->assertSame(expected: '[{"key":"kvk"}]', actual: $store->read());
	}//end testTheFieldsRoundTripThroughTheAppConfig()

	/**
	 * The client schema id is the app's `client_schema` setting, empty until configured.
	 *
	 * @return void
	 */
	public function testTheClientSchemaIdIsTheConfiguredSetting(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->with('pipelinq', 'client_schema', '')->willReturn('3');

		$this->assertSame(expected: '3', actual: (new ClientCustomFieldStore(appConfig: $appConfig))->clientSchemaId());
	}//end testTheClientSchemaIdIsTheConfiguredSetting()
}//end class
