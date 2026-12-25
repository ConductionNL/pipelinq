<?php

/**
 * The crmTask schema the callback inbox stores its tasks in.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-schema-registration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/pipelinq_register.json the way the import does.
 */
class CrmTaskSchemaTest extends TestCase {
	/**
	 * The register file, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function register(): array {
		$data = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/pipelinq_register.json'), true);
		$this->assertIsArray($data);
		return $data;
	}//end register()

	/**
	 * The crmTask schema is an OpenAPI 3.0.0 schema of the pipelinq register,
	 * with its required fields, enums and defaults.
	 *
	 * @spec openspec/specs/callback-management/spec.md#scenario-task-schema-exists-in-register-configuration
	 *
	 * @return void
	 */
	public function testTheTaskSchemaIsRegisteredWithItsCoreFields(): void {
		$data = $this->register();
		$this->assertSame('3.0.0', $data['openapi']);
		$this->assertContains('crmTask', $data['components']['registers']['pipelinq']['schemas']);

		$schema = $data['components']['schemas']['crmTask'];
		$this->assertSame(['subject', 'type'], $schema['required']);

		$props = $schema['properties'];
		$this->assertSame(['callbackRequest', 'followUpTask', 'informationRequest'], $props['type']['enum']);
		$this->assertSame(['open', 'in_progress', 'completed', 'expired'], $props['status']['enum']);
		$this->assertSame('open', $props['status']['default']);
		$this->assertSame(['low', 'normal', 'high'], $props['priority']['enum']);
		$this->assertSame('normal', $props['priority']['default']);
		$this->assertSame('date-time', $props['deadline']['format']);
		$this->assertSame('user', $props['assigneeUserId']['format']);
		$this->assertSame('uuid', $props['clientId']['format']);
		$this->assertSame('uuid', $props['requestId']['format']);
		$this->assertSame('user', $props['createdBy']['format']);
		foreach (['subject', 'description', 'assigneeGroupId', 'contactMomentSummary'] as $name) {
			$this->assertSame('string', $props[$name]['type'], $name);
		}
	}//end testTheTaskSchemaIsRegisteredWithItsCoreFields()

	/**
	 * The callback fields sit on the same schema.
	 *
	 * @spec openspec/specs/callback-management/spec.md#scenario-task-schema-includes-callback-fields
	 *
	 * @return void
	 */
	public function testTheTaskSchemaCarriesTheCallbackFields(): void {
		$props = $this->register()['components']['schemas']['crmTask']['properties'];

		$this->assertSame('string', $props['callbackPhoneNumber']['type']);
		$this->assertSame('string', $props['preferredTimeSlot']['type']);
		$this->assertSame('array', $props['attempts']['type']);
		$this->assertSame('date-time', $props['completedAt']['format']);
		$this->assertSame('string', $props['resultText']['type']);
	}//end testTheTaskSchemaCarriesTheCallbackFields()
}//end class
