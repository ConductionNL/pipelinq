<?php

/**
 * The quote line an agent builds from chat: a create tool on the lead line schema whose total
 * OpenRegister calculates.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#scenario-build-a-quote-line-from-chat
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Mcp;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class LeadProductQuoteLineSurfaceTest extends TestCase {

	/**
	 * The leadProduct schema as OpenRegister receives it, every fragment merged in.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function leadProductSchema(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$schemas = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'];

		return $schemas['leadProduct'];
	}//end leadProductSchema()

	/**
	 * The create tool takes the lead, product, quantity and unit price, and tells the agent not to send a total.
	 *
	 * @return void
	 */
	public function testTheCreateToolBuildsALineFromTheResolvedFieldsAndWarnsAgainstATotal(): void {
		$schema = $this->leadProductSchema();
		$create = $schema['configuration']['x-openregister-mcp']['tools']['create'];

		$this->assertSame(expected: 'create', actual: $create['scope']);
		$this->assertSame(expected: 'instance', actual: $create['reach']);
		$this->assertStringContainsString(needle: 'Do NOT send `total`', haystack: $create['description']);
		foreach (['lead', 'product', 'quantity', 'unitPrice'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $schema['properties'], message: $field);
		}
		foreach (['lead', 'product', 'quantity'] as $field) {
			$this->assertContains(needle: $field, haystack: $schema['required'], message: $field);
		}
	}//end testTheCreateToolBuildsALineFromTheResolvedFieldsAndWarnsAgainstATotal()

	/**
	 * The total is a calculated, materialised, read-only field built from quantity and unit price.
	 *
	 * @return void
	 */
	public function testTheTotalIsCalculatedByOpenRegisterAndNotWritable(): void {
		$schema = $this->leadProductSchema();
		$total = $schema['configuration']['x-openregister-calculations']['total'];

		$this->assertTrue(condition: $total['materialise'], message: 'the stored line carries the calculated total');
		$this->assertTrue(condition: $schema['properties']['total']['readOnly'], message: 'a supplied total is not accepted');
		$expression = json_encode(value: $total['expression']);
		$this->assertStringContainsString(needle: '{"prop":"quantity"}', haystack: $expression);
		$this->assertStringContainsString(needle: '{"prop":"unitPrice"}', haystack: $expression);
	}//end testTheTotalIsCalculatedByOpenRegisterAndNotWritable()

}//end class
