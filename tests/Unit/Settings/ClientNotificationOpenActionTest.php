<?php

/**
 * Unit tests for the Open action of the client-changed notification: the rule tells the account owner, its primary
 * action opens the record's detail page, and the app has a detail page for a client.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/notifications/spec.md#scenario-open-a-changed-client
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The register fragments and the manifest are read as JSON; the notification itself is sent by OpenRegister.
 */
class ClientNotificationOpenActionTest extends TestCase {

	/**
	 * A JSON file of the app, decoded.
	 *
	 * @param string $relativePath Path from the app root.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function json(string $relativePath): array {
		$path = __DIR__ . '/../../../' . $relativePath;
		$this->assertFileExists(filename: $path);
		$decoded = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		$this->assertIsArray(actual: $decoded);

		return $decoded;
	}//end json()

	/**
	 * The owner of the client is told about a change and the primary action opens the record.
	 *
	 * @return void
	 */
	public function testTheOwnerIsToldAndTheOpenActionOpensTheRecord(): void {
		$rules = $this->json(relativePath: 'lib/Settings/register.d/98-update-notifications.json');
		$rule  = $rules['components']['schemas']['client']['x-openregister-notifications']['clientUpdated'];
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'accountOwner']], actual: $rule['recipients']);
		$this->assertSame(expected: 'Client changed: {{name}}', actual: $rule['subject']['en']);

		$actions = $this->json(relativePath: 'lib/Settings/register.d/99-zz-notification-open-action.json');
		$open    = $actions['components']['schemas']['client']['x-openregister-notifications']['clientUpdated']['actions'];
		$this->assertCount(expectedCount: 1, haystack: $open);
		$this->assertSame(expected: 'Open', actual: $open[0]['label']['en']);
		$this->assertSame(expected: 'Openen', actual: $open[0]['label']['nl']);
		$this->assertTrue(condition: $open[0]['primary']);
		$this->assertSame(expected: 'object-detail', actual: $open[0]['target']['kind']);
	}//end testTheOwnerIsToldAndTheOpenActionOpensTheRecord()

	/**
	 * An object-detail target lands on a page the app declares for a client record.
	 *
	 * @return void
	 */
	public function testTheAppHasADetailPageForAClient(): void {
		$pages = $this->json(relativePath: 'src/manifest.json')['pages'];
		$details = array_filter(
			array: $pages,
			callback: static fn (array $page): bool => ($page['type'] ?? '') === 'detail'
				&& ($page['config']['schema'] ?? '') === 'client'
		);

		$this->assertNotEmpty(actual: $details);
		$routes = array_column(array: $details, column_key: 'route');
		$this->assertContains(needle: '/clients/:id', haystack: $routes);
	}//end testTheAppHasADetailPageForAClient()
}//end class
