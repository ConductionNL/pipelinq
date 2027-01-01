<?php

/**
 * The client schema accepts only a person or an organisation.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/client-management/spec.md#scenario-fail-to-create-a-client-with-invalid-type
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The register as the import composes it requires a client type and lists the two it allows.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class ClientTypeSchemaTest extends TestCase {

	/**
	 * The client schema as the import composes it.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function clientSchema(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$schema = ($register['components']['schemas']['client'] ?? null);
		$this->assertIsArray($schema, 'The client schema was not read.');

		return $schema;
	}//end clientSchema()

	/**
	 * A client must name its type, and only person and organization are allowed values.
	 *
	 * @return void
	 */
	public function testAClientTypeIsRequiredAndIsEitherPersonOrOrganization(): void {
		$schema = $this->clientSchema();

		$this->assertContains('type', $schema['required'], 'a client without a type is refused');
		$this->assertSame('string', $schema['properties']['type']['type']);
		$this->assertSame(['person', 'organization'], $schema['properties']['type']['enum'], 'a type such as government is not in the list');
	}//end testAClientTypeIsRequiredAndIsEitherPersonOrOrganization()
}//end class
