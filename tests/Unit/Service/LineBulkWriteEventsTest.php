<?php

/**
 * Lines saved in bulk reach the totals listener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The quote and lead form save their lines through OpenRegister's bulk save,
 * which fires object events only for a schema with fireEventsOnBulkWrites on.
 * LineTotalsListener listens to those events, so both line schemas must
 * switch it on in the merged register, next to the configuration they keep.
 */
class LineBulkWriteEventsTest extends TestCase {

	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * Both line schemas fire the save events on a bulk write, and keep their other configuration.
	 *
	 * @return void
	 */
	public function testBothLineSchemasFireTheirEventsOnABulkWrite(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(realpath(self::APP_ROOT));

		$schemas = ((new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'] ?? []);

		foreach (['salesQuoteLine', 'leadProduct'] as $slug) {
			$this->assertArrayHasKey(key: $slug, array: $schemas);
			$this->assertTrue(
				condition: ($schemas[$slug]['configuration']['fireEventsOnBulkWrites'] ?? null) === true,
				message: $slug . ' saves its lines in bulk without events, so the parent totals stay stale'
			);
		}

		// The deep merge kept what the earlier fragments configured on the lead line.
		$this->assertSame(expected: '{{ product }}', actual: $schemas['leadProduct']['configuration']['objectNameField'] ?? null);
		$this->assertArrayHasKey(key: 'x-openregister-mcp', array: $schemas['leadProduct']['configuration']);
		$this->assertSame(expected: '1.6.0', actual: $schemas['leadProduct']['version'] ?? null);
		// A floor, not a pin: a later fragment (quote-delete-cascade, 1.4.0) may raise it again.
		$this->assertTrue(
			condition: version_compare((string) ($schemas['salesQuoteLine']['version'] ?? '0'), '1.3.0', '>='),
			message: 'salesQuoteLine must stay at 1.3.0 or later so an upgrade re-imports the bulk-events flag'
		);

		// LineRollUp patches the lead's calculatedValue; OpenRegister refuses a readOnly property in a patch.
		$this->assertFalse(condition: (bool)($schemas['lead']['properties']['calculatedValue']['readOnly'] ?? false));
		$this->assertSame(expected: 'number', actual: $schemas['lead']['properties']['calculatedValue']['type'] ?? null);
		// A floor, not a pin: a later lead fragment (lead-closed-at, 1.17.0) raises it again.
		$this->assertTrue(
			condition: version_compare((string) ($schemas['lead']['version'] ?? '0'), '1.16.0', '>='),
			message: 'lead must stay at 1.16.0 or later so an upgrade re-imports the line events'
		);
	}//end testBothLineSchemasFireTheirEventsOnABulkWrite()
}//end class
