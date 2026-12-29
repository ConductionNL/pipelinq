<?php

/**
 * Unit tests: the Dutch AVG/DSAR policy pack is configuration data.
 *
 * pipelinq supplies the Dutch jurisdiction for OpenRegister's DSAR case engine
 * as one dsarPolicyPack object in a register fragment. These tests read the
 * pack as the loader merges it into the register descriptor and check every
 * value the case engine resolves from it: deadlines, escalation tiers, denial
 * grounds, retention windows, intake channels, placeholders and the two seam
 * selectors. Resolving those values on a live case is OpenRegister's engine;
 * what pipelinq owns, and what these tests pin, is the data it hands over.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class AvgNlPolicyPackTest extends TestCase {
	/**
	 * The properties of OpenRegister's released dsarPolicyPack schema and their JSON types.
	 *
	 * @var array<string, string>
	 */
	private const SCHEMA_PROPERTIES = [
		'name'                      => 'string',
		'jurisdiction'              => 'string',
		'deadlineDurationDays'      => 'integer',
		'extensionDurationDays'     => 'integer',
		'escalationTiers'           => 'array',
		'intakeChannels'            => 'array',
		'roleMapping'               => 'object',
		'templates'                 => 'object',
		'denialGrounds'             => 'array',
		'retentionWindows'          => 'array',
		'privacyOfficerGroup'       => 'string',
		'dpiaDetection'             => 'object',
		'identityVerifyProvider'    => 'string',
		'regulatorEscalateProvider' => 'string',
	];

	/**
	 * The pack object as the loader seeds it.
	 *
	 * @var array<string, mixed>
	 */
	private array $pack;

	/**
	 * The app's root directory.
	 *
	 * @var string
	 */
	private string $appPath;

	/**
	 * Load the merged register descriptor and find the NL pack in its seed objects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = dirname(__DIR__, 3);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appPath);

		$config = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$packs  = array_values(array_filter(
			($config['components']['objects'] ?? []),
			static fn (array $object): bool => (($object['@self']['slug'] ?? '') === 'pack-nl-pipelinq')
		));

		$this->assertCount(1, $packs, 'the register seeds exactly one NL policy pack');
		$this->pack = $packs[0];
	}//end setUp()

	/**
	 * The pack is a plain object on OpenRegister's register, and no PHP class holds its values.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-the-nl-pack-is-stored-as-declarative-config-data
	 *
	 * @return void
	 */
	public function testThePackIsDeclarativeConfigData(): void {
		$this->assertSame(
			['register' => 'dsar-policy-packs', 'schema' => 'dsarPolicyPack', 'slug' => 'pack-nl-pipelinq'],
			$this->pack['@self']
		);
		$this->assertSame('nl', $this->pack['jurisdiction']);

		$php = $this->libPhpSources();
		foreach (array_keys($php) as $path) {
			$this->assertDoesNotMatchRegularExpression('#(PolicyService|PolicyPack\w*|Policy(Entity|Mapper))\.php$#', $path, $path . ' is a PHP policy class; the pack is data');
		}

		foreach ($this->pack['denialGrounds'] as $ground) {
			foreach ($php as $path => $source) {
				$this->assertStringNotContainsString($ground['label'], $source, $path . ' hard-codes the pack value "' . $ground['label'] . '"');
			}
		}
	}//end testThePackIsDeclarativeConfigData()

	/**
	 * Every key is a property of OpenRegister's dsarPolicyPack schema, with its type.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-the-pack-conforms-to-ors-dsarpolicypack-schema
	 *
	 * @return void
	 */
	public function testThePackConformsToTheDsarPolicyPackSchema(): void {
		$values = $this->pack;
		unset($values['@self']);

		$this->assertArrayHasKey('jurisdiction', $values, 'jurisdiction is the schema\'s one required property');
		foreach ($values as $key => $value) {
			$this->assertArrayHasKey($key, self::SCHEMA_PROPERTIES, $key . ' is not a dsarPolicyPack property, so the import would reject or drop it');
			$this->assertSame(self::SCHEMA_PROPERTIES[$key], self::jsonType(value: $value), $key . ' has the wrong type');
		}

		foreach ($values['escalationTiers'] as $tier) {
			$this->assertSame(['tier', 'offsetDays'], array_keys($tier));
			$this->assertIsInt($tier['offsetDays']);
		}

		foreach ($values['retentionWindows'] as $window) {
			$this->assertSame(['key', 'durationMonths'], array_keys($window));
			$this->assertGreaterThanOrEqual(1, $window['durationMonths'], 'the schema requires at least one month');
		}

		foreach ($values['intakeChannels'] as $channel) {
			$this->assertLessThanOrEqual(64, strlen($channel));
		}
	}//end testThePackConformsToTheDsarPolicyPackSchema()

	/**
	 * The art-12 deadlines and the reminder, escalation and breach boundaries are pack data.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-case-deadlines-resolve-from-the-nl-pack
	 *
	 * @return void
	 */
	public function testDeadlinesAndEscalationTiersComeFromThePack(): void {
		$this->assertSame(30, $this->pack['deadlineDurationDays']);
		$this->assertSame(60, $this->pack['extensionDurationDays']);
		$this->assertSame(
			[
				['tier' => 'reminder', 'offsetDays' => -7],
				['tier' => 'escalation', 'offsetDays' => -3],
				['tier' => 'breach', 'offsetDays' => 0],
			],
			$this->pack['escalationTiers'],
			'the case engine resolves the boundary by position, so the order is part of the data'
		);
	}//end testDeadlinesAndEscalationTiersComeFromThePack()

	/**
	 * Each denial ground carries a key, a Dutch label and a statutory citation.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-a-denial-ground-shows-dutch-label-and-citation-from-the-pack
	 *
	 * @return void
	 */
	public function testDenialGroundsCarryDutchLabelsAndCitations(): void {
		$keys = [];
		foreach ($this->pack['denialGrounds'] as $ground) {
			$this->assertSame(['key', 'label', 'citation'], array_keys($ground));
			$this->assertNotSame('', trim($ground['label']));
			$this->assertMatchesRegularExpression('/^AVG art\. \d+/', $ground['citation'], $ground['key'] . ' needs a statutory citation');
			$keys[] = $ground['key'];
		}

		$this->assertSame(['manifestly-unfounded', 'third-party-rights', 'legal-obligation', 'national-security'], $keys);
		$this->assertSame('Kennelijk ongegrond of buitensporig verzoek', $this->pack['denialGrounds'][0]['label']);
		$this->assertSame('AVG art. 12 lid 5', $this->pack['denialGrounds'][0]['citation']);
	}//end testDenialGroundsCarryDutchLabelsAndCitations()

	/**
	 * The named retention windows and the NL intake channels are pack data.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-retention-windows-and-intake-channels-resolve-from-the-pack
	 *
	 * @return void
	 */
	public function testRetentionWindowsAndIntakeChannelsComeFromThePack(): void {
		$windows = array_column($this->pack['retentionWindows'], 'durationMonths', 'key');
		$this->assertSame(['standard' => 12, 'boekhoudplicht' => 84, 'rvig' => 60], $windows);
		$this->assertSame(['handmatig', 'email', 'balie', 'post', 'webformulier'], $this->pack['intakeChannels']);
	}//end testRetentionWindowsAndIntakeChannelsComeFromThePack()

	/**
	 * The seam selectors name the providers pipelinq registers, and every reference is a placeholder.
	 *
	 * @spec openspec/specs/avg-nl-policy-pack/spec.md#scenario-seam-selectors-name-pipelinqs-registered-providers-with-safe-placeholders
	 *
	 * @return void
	 */
	public function testSeamSelectorsNameRegisteredProvidersAndReferencesArePlaceholders(): void {
		$this->assertSame(PipelinqBsnIdentityVerifyProvider::PROVIDER_ID, $this->pack['identityVerifyProvider']);
		$this->assertSame(PipelinqApRegulatorEscalateProvider::PROVIDER_ID, $this->pack['regulatorEscalateProvider']);

		$this->assertSame(['dpo', 'fg', 'handler'], array_keys($this->pack['roleMapping']));
		foreach ($this->pack['roleMapping'] as $role => $reference) {
			$this->assertSame('<role-id>', $reference, 'role ' . $role . ' must be a placeholder');
		}

		$this->assertSame(['acknowledgement', 'denial', 'extension'], array_keys($this->pack['templates']));
		foreach ($this->pack['templates'] as $template => $reference) {
			$this->assertSame('<template-id>', $reference, 'template ' . $template . ' must be a reference placeholder, not a letter body');
		}

		$json = (string)json_encode($this->pack);
		$this->assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', str_replace('00000000-0000-0000-0000-000000000000', '', $json), 'only the nil UUID may appear as an id');
		$this->assertDoesNotMatchRegularExpression('/(sk|pk|ghp|xox[bp])[-_][A-Za-z0-9]{12,}|[A-Za-z0-9+\/]{32,}={0,2}/', $json, 'no token-shaped value may ship in the pack');
	}//end testSeamSelectorsNameRegisteredProvidersAndReferencesArePlaceholders()

	/**
	 * The JSON type of a decoded value.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function jsonType(mixed $value): string {
		if (is_array($value) === true) {
			return (array_is_list($value) === true ? 'array' : 'object');
		}

		return match (true) {
			is_int($value)    => 'integer',
			is_string($value) => 'string',
			default           => get_debug_type($value),
		};
	}//end jsonType()

	/**
	 * Every PHP file under lib/, by path relative to the app root.
	 *
	 * @return array<string, string>
	 */
	private function libPhpSources(): array {
		$sources = [];
		$files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->appPath . '/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php') {
				$path           = substr($file->getPathname(), strlen($this->appPath) + 1);
				$sources[$path] = (string)file_get_contents($file->getPathname());
			}
		}

		$this->assertNotEmpty($sources);
		return $sources;
	}//end libPhpSources()
}//end class
