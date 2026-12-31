<?php

/**
 * The derived lead reads carry the register's own calculated fields.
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
 * Reads the merged register and proves that the lead get and search tools are
 * derived from a schema that declares qualificationScore (materialised on save),
 * weightedValue and winProbability (evaluated on read), which the provider hands
 * on as OpenRegister computes them.
 *
 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#scenario-derived-reads-carry-the-declarative-lead-calculations
 */
#[CoversNothing]
class LeadDerivedReadCalculationsTest extends TestCase {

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
	 * Both derived reads exist and the schema declares the three calculations.
	 *
	 * @return void
	 */
	public function testTheDerivedLeadReadsAreBackedByTheDeclaredCalculations(): void {
		$schema = $this->leadSchema();
		$mcp = ($schema['configuration']['x-openregister-mcp'] ?? ($schema['x-openregister-mcp'] ?? []));
		$calculations = $schema['configuration']['x-openregister-calculations'];

		$this->assertArrayHasKey(key: 'get', array: $mcp['tools']);
		$this->assertArrayHasKey(key: 'search', array: $mcp['tools']);

		foreach (['qualificationScore', 'weightedValue', 'winProbability'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $calculations, message: $field);
			$this->assertArrayHasKey(key: 'expression', array: $calculations[$field], message: "$field has no expression");
		}
	}//end testTheDerivedLeadReadsAreBackedByTheDeclaredCalculations()

	/**
	 * qualificationScore is stored on save; the other two are worked out on every read.
	 *
	 * @return void
	 */
	public function testQualificationScoreIsMaterialisedAndTheOtherTwoAreEvaluatedOnRead(): void {
		$calculations = $this->leadSchema()['configuration']['x-openregister-calculations'];

		$this->assertTrue(condition: $calculations['qualificationScore']['materialise']);
		$this->assertFalse(condition: $calculations['weightedValue']['materialise']);
		$this->assertFalse(condition: $calculations['winProbability']['materialise']);
	}//end testQualificationScoreIsMaterialisedAndTheOtherTwoAreEvaluatedOnRead()
}//end class
