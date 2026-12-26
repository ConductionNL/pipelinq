<?php

/**
 * A quote line is named after itself, not after its uuid.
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
 * The browser tests of 12 Dec 2026 found quote line rows titled with the line's
 * uuid: salesQuoteLine had no objectNameField and no property OpenRegister's
 * name fallback finds. The merged register must keep a name template on it.
 */
class QuoteLineNameTest extends TestCase {

	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * The merged salesQuoteLine schema names a line after its name, product or description.
	 *
	 * @return void
	 */
	public function testAQuoteLineIsNamedAfterItselfNotItsUuid(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(realpath(self::APP_ROOT));

		$schemas = ((new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'] ?? []);

		$this->assertArrayHasKey(key: 'salesQuoteLine', array: $schemas);
		$template = (string) ($schemas['salesQuoteLine']['configuration']['objectNameField'] ?? '');
		$this->assertNotSame(
			expected: '',
			actual: $template,
			message: 'salesQuoteLine has no objectNameField, so its rows show the line uuid as their title'
		);

		foreach (['name', 'product', 'description'] as $field) {
			$this->assertStringContainsString(
				needle: $field,
				haystack: $template,
				message: 'the quote line name falls back through name, product and description; ' . $field . ' is missing'
			);
		}
	}//end testAQuoteLineIsNamedAfterItselfNotItsUuid()
}//end class
