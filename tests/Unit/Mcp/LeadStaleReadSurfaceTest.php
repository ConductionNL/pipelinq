<?php

/**
 * The stale-lead question is answered by a read-only tool over the declarative calculations.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Mcp;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped register, merged with its fragments, and proves that
 * "which of my leads went stale" needs no write grant: the lead search tool is
 * a read-scope, read-only tool that can filter on status, and the lead schema
 * itself declares the calculated fields OpenRegister materialises on read.
 *
 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#scenario-which-of-my-leads-went-stale-this-month
 */
#[CoversNothing]
class LeadStaleReadSurfaceTest extends TestCase {

	/**
	 * The calculated fields the derived lead reads keep exposing.
	 *
	 * @var list<string>
	 */
	private const CALCULATIONS = ['daysSinceActivity', 'daysInStage', 'weightedValue', 'winProbability', 'qualificationScore'];

	/**
	 * The merged lead schema.
	 *
	 * @return array<string, mixed>
	 */
	private function leadSchema(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$schemas = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'];

		return $schemas['lead'];
	}//end leadSchema()

	/**
	 * The lead search tool answers the question with a read grant alone.
	 *
	 * @return void
	 */
	public function testLeadSearchNeedsOnlyAReadGrantAndFiltersOnStatus(): void {
		$schema = $this->leadSchema();
		$block = ($schema['configuration']['x-openregister-mcp'] ?? ($schema['x-openregister-mcp'] ?? []));
		$search = $block['tools']['search'];

		$this->assertSame(expected: 'read', actual: $search['scope']);
		$this->assertSame(expected: 'user', actual: $search['reach']);
		$this->assertTrue(condition: $search['readOnlyHint']);
		$this->assertContains(needle: 'status', haystack: $search['filters']);
		$this->assertSame(expected: ['search', 'get'], actual: array_keys($block['tools']), message: 'no write verb on the derived lead reads');
	}//end testLeadSearchNeedsOnlyAReadGrantAndFiltersOnStatus()

	/**
	 * The lead schema declares each calculated field, and staleness is computed on read.
	 *
	 * @return void
	 */
	public function testLeadSchemaDeclaresTheCalculationsAndStalenessIsNotMaterialised(): void {
		$calculations = $this->leadSchema()['configuration']['x-openregister-calculations'];

		foreach (self::CALCULATIONS as $field) {
			$this->assertArrayHasKey(key: $field, array: $calculations, message: $field);
			$this->assertArrayHasKey(key: 'expression', array: $calculations[$field], message: "$field has no expression");
		}

		$this->assertFalse(condition: $calculations['daysSinceActivity']['materialise'], message: 'staleness must be fresh on read');
		$this->assertSame(expected: 'integer', actual: $calculations['daysSinceActivity']['type']);
		$this->assertSame(expected: '@self.updated', actual: $calculations['daysSinceActivity']['expression']['dateDiff']['from']['prop']);
	}//end testLeadSchemaDeclaresTheCalculationsAndStalenessIsNotMaterialised()
}//end class
