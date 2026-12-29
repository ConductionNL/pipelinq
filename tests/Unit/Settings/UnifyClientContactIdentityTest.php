<?php

/**
 * The client and the contact take their identity from the Nextcloud contact.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.conduction.nl
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The composed register keeps the unified identity model.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
class UnifyClientContactIdentityTest extends TestCase {

	/**
	 * The composed register's schemas.
	 *
	 * @return array<string, mixed>
	 */
	private function schemas(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$schemas  = ($register['components']['schemas'] ?? null);
		$this->assertIsArray(actual: $schemas, message: 'The register schemas were not read.');

		return $schemas;
	}//end schemas()

	/**
	 * Both schemas require the contacts uid and flag the identity fields they
	 * mirror from the Nextcloud contact; the CRM fields stay on the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function testClientAndContactRequireTheContactsUidAndFlagTheirMirrors(): void {
		$schemas = $this->schemas();

		foreach (['client' => ['name', 'email', 'phone', 'address', 'website'], 'contact' => ['name', 'email', 'phone']] as $slug => $mirrors) {
			$this->assertContains(needle: 'contactsUid', haystack: $schemas[$slug]['required'], message: $slug.' requires the contacts uid');
			foreach ($mirrors as $field) {
				$this->assertTrue(
					condition: ($schemas[$slug]['properties'][$field]['x-pipelinq-denormalised'] ?? false),
					message: $slug.'.'.$field.' is flagged as a mirror of the contact'
				);
			}
		}

		foreach (['type', 'industry', 'notes'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $schemas['client']['properties'], message: 'client keeps '.$field);
			$property = $schemas['client']['properties'][$field];
			$this->assertArrayNotHasKey(key: 'x-pipelinq-denormalised', array: $property, message: 'client.'.$field.' stays authoritative');
		}

		foreach (['role', 'client', 'marketingConsent', 'doNotContact', 'verifiedBSN'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $schemas['contact']['properties'], message: 'contact keeps '.$field);
			$property = $schemas['contact']['properties'][$field];
			$this->assertArrayNotHasKey(key: 'x-pipelinq-denormalised', array: $property, message: 'contact.'.$field.' stays authoritative');
		}

		foreach (['party', 'customer', 'person'] as $second) {
			$this->assertArrayNotHasKey(key: $second, array: $schemas, message: 'no second '.$second.' schema exists');
		}
	}//end testClientAndContactRequireTheContactsUidAndFlagTheirMirrors()

	/**
	 * The client carries the account relationship attributes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function testClientExposesTheAccountRelationshipAttributes(): void {
		$properties = $this->schemas()['client']['properties'];

		foreach (['lifecycleStage', 'segment', 'accountOwner', 'accountStatus'] as $field) {
			$this->assertArrayHasKey(key: $field, array: $properties, message: 'client exposes '.$field);
		}

		$this->assertSame(expected: 'user', actual: $properties['accountOwner']['format']);
		foreach (['active', 'inactive', 'blocked'] as $status) {
			$this->assertContains(needle: $status, haystack: $properties['accountStatus']['enum']);
		}
	}//end testClientExposesTheAccountRelationshipAttributes()
}//end class
