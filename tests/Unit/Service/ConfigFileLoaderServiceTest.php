<?php

/**
 * Unit tests for ConfigFileLoaderService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteria;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ConfigFileLoaderService.
 */
class ConfigFileLoaderServiceTest extends TestCase {
	/**
	 * The service under test.
	 *
	 * @var ConfigFileLoaderService
	 */
	private ConfigFileLoaderService $service;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$this->service = new ConfigFileLoaderService(appManager: $appManager);
	}//end setUp()

	/**
	 * Test ensureSourceType adds x-openregister if missing.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypeAddsIfMissing(): void {
		$data = ['key' => 'value'];
		$result = $this->service->ensureSourceType($data);

		$this->assertSame(expected: 'local', actual: $result['x-openregister']['sourceType']);
	}//end testEnsureSourceTypeAddsIfMissing()

	/**
	 * Test ensureSourceType preserves existing sourceType.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypePreservesExisting(): void {
		$data = ['x-openregister' => ['sourceType' => 'remote']];
		$result = $this->service->ensureSourceType($data);

		$this->assertSame(expected: 'remote', actual: $result['x-openregister']['sourceType']);
	}//end testEnsureSourceTypePreservesExisting()

	/**
	 * Test ensureSourceType adds sourceType when x-openregister exists but no sourceType.
	 *
	 * @return void
	 */
	public function testEnsureSourceTypeAddsSourceTypeToExisting(): void {
		$data = ['x-openregister' => ['other' => 'val']];
		$result = $this->service->ensureSourceType($data);

		$this->assertSame(expected: 'local', actual: $result['x-openregister']['sourceType']);
		$this->assertSame(expected: 'val', actual: $result['x-openregister']['other']);
	}//end testEnsureSourceTypeAddsSourceTypeToExisting()

	/**
	 * Test loadConfigurationFile throws on missing file.
	 *
	 * @return void
	 */
	public function testLoadConfigurationFileThrowsOnMissingFile(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn('/nonexistent/path');

		$service = new ConfigFileLoaderService(appManager: $appManager);

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'Configuration file not found');

		$service->loadConfigurationFile();
	}//end testLoadConfigurationFileThrowsOnMissingFile()

	/**
	 * Build a fake app root with a monolith register file and optional
	 * fragments, returning a service whose app path resolves to it.
	 *
	 * @param array $monolith The monolith register data.
	 * @param array<string,array> $fragments Map of fragment filename => data.
	 *
	 * @return ConfigFileLoaderService The service bound to the fake app root.
	 */
	private function serviceWithFixture(array $monolith, array $fragments): ConfigFileLoaderService {
		$root = sys_get_temp_dir() . '/pq-cfl-' . uniqid('', true);
		mkdir($root . '/lib/Settings/register.d', 0777, true);
		file_put_contents($root . '/lib/Settings/pipelinq_register.json', json_encode($monolith));
		foreach ($fragments as $name => $data) {
			file_put_contents($root . '/lib/Settings/register.d/' . $name, json_encode($data));
		}

		$this->tempRoots[] = $root;

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn($root);

		return new ConfigFileLoaderService(appManager: $appManager, appConfig: $this->appConfig);
	}//end serviceWithFixture()

	/**
	 * The app config the fixture service reads, null for none.
	 *
	 * @var IAppConfig|null
	 */
	private ?IAppConfig $appConfig = null;

	/**
	 * A stored criteria set replaces the shipped score expression on import.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function testTheStoredLeadScoreCriteriaSurviveAnImport(): void {
		$set = (new LeadScoreCriteria())->defaults();
		$set['criteria'][0]['enabled'] = false;
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn((string) json_encode($set));

		$monolith = ['components' => ['schemas' => ['lead' => ['configuration' => ['x-openregister-calculations' => [
			'qualificationScore' => ['type' => 'integer', 'materialise' => true, 'description' => 'shipped', 'expression' => ['+' => [1]]],
		]]]]]];
		$result = $this->serviceWithFixture(monolith: $monolith, fragments: [])->loadConfigurationFile();

		$calculation = $result['components']['schemas']['lead']['configuration']['x-openregister-calculations']['qualificationScore'];
		$this->assertSame(expected: (new LeadScoreCriteria())->expression(set: $set), actual: $calculation['expression']);
		$this->assertSame(expected: 'shipped', actual: $calculation['description']);
	}//end testTheStoredLeadScoreCriteriaSurviveAnImport()

	/**
	 * Without a stored set the shipped expression stays.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function testWithoutStoredCriteriaTheShippedExpressionStays(): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturn('');

		$monolith = ['components' => ['schemas' => ['lead' => ['configuration' => ['x-openregister-calculations' => [
			'qualificationScore' => ['expression' => ['+' => [1]]],
		]]]]]];
		$result = $this->serviceWithFixture(monolith: $monolith, fragments: [])->loadConfigurationFile();

		$this->assertSame(
			expected: ['+' => [1]],
			actual: $result['components']['schemas']['lead']['configuration']['x-openregister-calculations']['qualificationScore']['expression']
		);
	}//end testWithoutStoredCriteriaTheShippedExpressionStays()

	/**
	 * A re-import keeps the custom client fields an admin stored; a shipped
	 * property is never replaced by one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function testTheStoredClientFieldsSurviveAnImport(): void {
		$fields = [
			['key' => 'contractnummer', 'label' => 'Contractnummer', 'type' => 'text', 'maxLength' => 50],
			['key' => 'name', 'label' => 'Name', 'type' => 'number'],
		];
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnMap([
			['pipelinq', 'lead_score_criteria', '', ''],
			['pipelinq', 'client_custom_fields', '', (string) json_encode($fields)],
		]);

		$monolith = ['components' => ['schemas' => ['client' => ['properties' => ['name' => ['type' => 'string']]]]]];
		$result = $this->serviceWithFixture(monolith: $monolith, fragments: [])->loadConfigurationFile();

		$properties = $result['components']['schemas']['client']['properties'];
		$this->assertSame(expected: ['type' => 'string', 'title' => 'Contractnummer', 'maxLength' => 50], actual: $properties['contractnummer']);
		$this->assertSame(expected: ['type' => 'string'], actual: $properties['name']);
	}//end testTheStoredClientFieldsSurviveAnImport()

	/**
	 * Temp roots to clean up after the test.
	 *
	 * @var array<int, string>
	 */
	private array $tempRoots = [];

	/**
	 * Tear down: remove temp fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->tempRoots as $root) {
			if (is_dir($root) === true) {
				$files = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
					\RecursiveIteratorIterator::CHILD_FIRST
				);
				foreach ($files as $file) {
					$file->isDir() === true ? rmdir($file->getPathname()) : unlink($file->getPathname());
				}

				rmdir($root);
			}
		}

		$this->tempRoots = [];
	}//end tearDown()

	/**
	 * A fragment's components.objects[] MUST be unioned with the monolith's,
	 * not replace it (ADR-037). This is the core seed-membership guarantee:
	 * without it, a portal fragment with its own (or empty) objects list would
	 * silently drop every monolith seed object.
	 *
	 * @return void
	 */
	public function testFragmentObjectsAreUnionedNotReplaced(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => [
				'objects' => [
					['slug' => 'base-a'],
					['slug' => 'base-b'],
				],
			],
		];
		$fragment = [
			'components' => [
				'objects' => [
					['slug' => 'frag-c'],
				],
			],
		];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['40-portal.json' => $fragment])
			->loadConfigurationFile();

		$slugs = array_column($result['components']['objects'], 'slug');
		$this->assertContains(needle: 'base-a', haystack: $slugs, message: 'monolith seed objects must survive the merge');
		$this->assertContains(needle: 'base-b', haystack: $slugs);
		$this->assertContains(needle: 'frag-c', haystack: $slugs, message: 'fragment seed objects must be appended');
		$this->assertCount(expectedCount: 3, haystack: $slugs);
	}//end testFragmentObjectsAreUnionedNotReplaced()

	/**
	 * An empty fragment objects[] MUST NOT wipe the monolith objects (the exact
	 * footgun the portal fragment carries with "objects": []).
	 *
	 * @return void
	 */
	public function testEmptyFragmentObjectsDoesNotWipeMonolith(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => ['objects' => [['slug' => 'keep-me']]],
		];
		$fragment = ['components' => ['objects' => []]];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['40-portal.json' => $fragment])
			->loadConfigurationFile();

		$this->assertCount(expectedCount: 1, haystack: $result['components']['objects']);
		$this->assertSame(expected: 'keep-me', actual: $result['components']['objects'][0]['slug']);
	}//end testEmptyFragmentObjectsDoesNotWipeMonolith()

	/**
	 * Duplicate seed objects (same content) MUST be deduplicated on union.
	 *
	 * @return void
	 */
	public function testUnionDeduplicatesIdenticalObjects(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => ['objects' => [['slug' => 'a', 'x' => 1]]],
		];
		$fragment = [
			'components' => ['objects' => [['x' => 1, 'slug' => 'a'], ['slug' => 'b']]],
		];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['40-portal.json' => $fragment])
			->loadConfigurationFile();

		$slugs = array_column($result['components']['objects'], 'slug');
		$this->assertSame(expected: ['a', 'b'], actual: $slugs, message: 'identical object (key order irrelevant) must not duplicate');
	}//end testUnionDeduplicatesIdenticalObjects()

	/**
	 * A new register added by a fragment must appear alongside the monolith
	 * register (object-key merge), and a fragment that extends an existing
	 * register's schemas[] membership must union, not replace it.
	 *
	 * @return void
	 */
	public function testRegisterSchemasMembershipIsUnioned(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => [
				'registers' => [
					'pipelinq' => ['slug' => 'pipelinq', 'schemas' => ['client', 'contact']],
				],
			],
		];
		$fragment = [
			'components' => [
				'registers' => [
					'pipelinq' => ['slug' => 'pipelinq', 'schemas' => ['request']],
					'pipelinq-portal' => ['slug' => 'pipelinq-portal', 'schemas' => ['crmPortalAccount']],
				],
			],
		];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['40-portal.json' => $fragment])
			->loadConfigurationFile();
		$registers = $result['components']['registers'];

		$this->assertArrayHasKey(key: 'pipelinq-portal', array: $registers, message: 'new register must be added');
		$this->assertSame(
			expected: ['client', 'contact', 'request'],
			actual: $registers['pipelinq']['schemas'],
			message: 'existing register schemas[] membership must union, not replace'
		);
	}//end testRegisterSchemasMembershipIsUnioned()

	/**
	 * End-to-end #396 guard: the forecast fragment re-declares
	 * `lead.configuration` (to add `x-pipelinq-forecast-lifecycle`) and the
	 * loaded, fully-merged config MUST still carry the base's
	 * `x-openregister-mcp` block — otherwise OpenRegister never derives the
	 * `pipelinq.lead.search/get` tools. Exercises the real
	 * loadConfigurationFile() path (deep-merge of monolith + fragment), the
	 * exact shape ConfigurationService imports.
	 *
	 * @return void
	 */
	public function testForecastFragmentPreservesLeadMcpAnnotation(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => [
				'schemas' => [
					'lead' => [
						'slug' => 'lead',
						'version' => '1.3.0',
						'configuration' => [
							'x-openregister-mcp' => [
								'enabled' => true,
								'tools' => [
									'search' => ['scope' => 'read', 'filters' => ['status', 'stage', 'client']],
									'get' => ['scope' => 'read'],
								],
							],
						],
					],
				],
			],
		];
		// Mirrors lib/Settings/register.d/50-forecast.json: extends
		// lead.configuration with a pipelinq-namespaced lifecycle key.
		$fragment = [
			'components' => [
				'schemas' => [
					'lead' => [
						'slug' => 'lead',
						'configuration' => [
							'x-pipelinq-forecast-lifecycle' => ['field' => 'forecast_category'],
						],
					],
				],
			],
		];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['50-forecast.json' => $fragment])
			->loadConfigurationFile();
		$leadConf = $result['components']['schemas']['lead']['configuration'];

		$this->assertArrayHasKey(
			key: 'x-openregister-mcp',
			array: $leadConf,
			message: 'lead x-openregister-mcp must survive the forecast fragment merge (pipelinq#396)'
		);
		$this->assertArrayHasKey(key: 'x-pipelinq-forecast-lifecycle', array: $leadConf);
		$this->assertSame(
			expected: ['status', 'stage', 'client'],
			actual: $leadConf['x-openregister-mcp']['tools']['search']['filters']
		);
	}//end testForecastFragmentPreservesLeadMcpAnnotation()

	/**
	 * Non-additive list values (e.g. a schema enum) MUST still be replaced by
	 * the fragment, preserving the default ADR-037 list semantics.
	 *
	 * @return void
	 */
	public function testNonAdditiveListsAreStillReplaced(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => [
				'schemas' => [
					'thing' => ['properties' => ['status' => ['enum' => ['old']]]],
				],
			],
		];
		$fragment = [
			'components' => [
				'schemas' => [
					'thing' => ['properties' => ['status' => ['enum' => ['new1', 'new2']]]],
				],
			],
		];

		$result = $this->serviceWithFixture(monolith: $monolith, fragments: ['40-portal.json' => $fragment])
			->loadConfigurationFile();

		$this->assertSame(
			expected: ['new1', 'new2'],
			actual: $result['components']['schemas']['thing']['properties']['status']['enum'],
			message: 'a normal list value must be replaced, not unioned'
		);
	}//end testNonAdditiveListsAreStillReplaced()
	/**
	 * Build a fake app root whose fragment files hold raw text, so unreadable
	 * JSON and non-object fragments can be written.
	 *
	 * @param array                $monolith  The monolith register data.
	 * @param array<string,string> $fragments Map of fragment filename => raw content.
	 *
	 * @return ConfigFileLoaderService The service bound to the fake app root.
	 */
	private function serviceWithRawFragments(array $monolith, array $fragments): ConfigFileLoaderService {
		$service = $this->serviceWithFixture(monolith: $monolith, fragments: []);
		$root = end($this->tempRoots);
		foreach ($fragments as $name => $content) {
			file_put_contents($root . '/lib/Settings/register.d/' . $name, $content);
		}

		return $service;
	}//end serviceWithRawFragments()

	/**
	 * Without a fragment directory, or with an empty one, the monolith is
	 * returned unchanged, version included.
	 *
	 * @return void
	 */
	public function testNoFragmentsLeavesTheMonolithUnchanged(): void {
		$monolith = ['info' => ['version' => '2.0.0'], 'components' => ['objects' => [1]]];
		$this->assertSame(expected: $monolith, actual: $this->serviceWithFixture(monolith: $monolith, fragments: [])->loadConfigurationFile());

		$service = $this->serviceWithFixture(monolith: $monolith, fragments: []);
		rmdir(end($this->tempRoots) . '/lib/Settings/register.d');
		$this->assertSame(expected: $monolith, actual: $service->loadConfigurationFile());

		$service = $this->serviceWithRawFragments(monolith: $monolith, fragments: ['10-notes.txt' => '{"a":1}']);
		$this->assertSame(expected: $monolith, actual: $service->loadConfigurationFile());
	}//end testNoFragmentsLeavesTheMonolithUnchanged()

	/**
	 * Fragments merge in file-name order and fold a hash of their content
	 * into the version; a fragment that is not an object is skipped and
	 * leaves no trace in the hash.
	 *
	 * @return void
	 */
	public function testFragmentsMergeInNameOrderAndStampTheVersion(): void {
		$second = '{"a":"second","c":3}';
		$first = '{"a":"first","b":2}';
		$service = $this->serviceWithRawFragments(
			monolith: ['info' => ['version' => '1.2.3']],
			fragments: ['20-b.json' => $second, '15-scalar.json' => '5', '10-a.json' => $first]
		);

		$result = $service->loadConfigurationFile();

		$this->assertSame(expected: 'second', actual: $result['a']);
		$this->assertSame(expected: 2, actual: $result['b']);
		$this->assertSame(expected: 3, actual: $result['c']);
		$this->assertSame(expected: '1.2.3+frag.' . substr(hash('sha256', $first . $second), 0, 8), actual: $result['info']['version']);
	}//end testFragmentsMergeInNameOrderAndStampTheVersion()

	/**
	 * A monolith without version, or whose info is not an object, gets a
	 * fresh info block carrying only the stamped version.
	 *
	 * @return void
	 */
	public function testVersionStampWithoutAnInfoBlock(): void {
		$fragment = '{"x":1}';
		$hash = substr(hash('sha256', $fragment), 0, 8);

		$result = $this->serviceWithRawFragments(monolith: [], fragments: ['10-x.json' => $fragment])->loadConfigurationFile();
		$this->assertSame(expected: ['version' => '0.0.0+frag.' . $hash], actual: $result['info']);

		$result = $this->serviceWithRawFragments(monolith: ['info' => 'flat'], fragments: ['10-x.json' => $fragment])->loadConfigurationFile();
		$this->assertSame(expected: ['version' => '0.0.0+frag.' . $hash], actual: $result['info']);
	}//end testVersionStampWithoutAnInfoBlock()

	/**
	 * A fragment that is not valid JSON stops the load with its file name.
	 *
	 * @return void
	 */
	public function testInvalidFragmentJsonThrows(): void {
		$service = $this->serviceWithRawFragments(monolith: [], fragments: ['10-ok.json' => '{"a":1}', '20-bad.json' => '{"a":']);
		$root = end($this->tempRoots);

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid JSON in register fragment ' . $root . '/lib/Settings/register.d/20-bad.json: Syntax error');
		$service->loadConfigurationFile();
	}//end testInvalidFragmentJsonThrows()

	/**
	 * An empty fragment object keeps a populated base object, an empty list
	 * over an empty base replaces it, and a list over an object replaces it.
	 *
	 * @return void
	 */
	public function testEmptyAndMixedShapesMerge(): void {
		$monolith = [
			'keep' => ['a' => 1],
			'emptyBase' => [],
			'shape' => ['a' => 1],
			'scalar' => 'x',
			'nested' => ['inner' => ['b' => 1, 'list' => [1, 2]]],
		];
		$fragment = '{"keep":{},"emptyBase":[],"shape":[1,2],"scalar":{"now":"object"},"nested":{"inner":{"list":[3],"c":2}},"fresh":{}}';

		$result = $this->serviceWithRawFragments(monolith: $monolith, fragments: ['10-x.json' => $fragment])->loadConfigurationFile();

		$this->assertSame(expected: ['a' => 1], actual: $result['keep']);
		$this->assertSame(expected: [], actual: $result['emptyBase']);
		$this->assertSame(expected: [1, 2], actual: $result['shape']);
		$this->assertSame(expected: ['now' => 'object'], actual: $result['scalar']);
		$this->assertSame(expected: ['b' => 1, 'list' => [3], 'c' => 2], actual: $result['nested']['inner']);
		$this->assertSame(expected: [], actual: $result['fresh']);
	}//end testEmptyAndMixedShapesMerge()
	/**
	 * A fragment that adds verbs to a schema's tools map keeps the base's verbs
	 * (mcp-full-action-coverage: client gains create/update, leadProduct gains
	 * update/delete, from register.d), and a fragment that adds a whole block
	 * to a schema that had none (contact, crmTask) lands it intact.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-crm-crud-tools-are-declared-on-the-schema-not-hand-coded
	 */
	public function testFragmentVerbsAreAddedToTheBaseToolsMap(): void {
		$monolith = [
			'info' => ['version' => '1.0.0'],
			'components' => [
				'schemas' => [
					'client' => [
						'slug' => 'client',
						'configuration' => [
							'x-openregister-mcp' => [
								'enabled' => true,
								'tools' => [
									'search' => ['scope' => 'read', 'readOnlyHint' => true],
									'get' => ['scope' => 'read', 'readOnlyHint' => true],
								],
							],
						],
					],
					'contact' => ['slug' => 'contact', 'configuration' => ['x-other' => ['kept' => true]]],
				],
			],
		];
		$fragment = [
			'components' => [
				'schemas' => [
					'client' => [
						'slug' => 'client',
						'configuration' => [
							'x-openregister-mcp' => [
								'tools' => [
									'create' => ['scope' => 'create'],
									'update' => ['scope' => 'update'],
								],
							],
						],
					],
					'contact' => [
						'slug' => 'contact',
						'configuration' => [
							'x-openregister-mcp' => [
								'enabled' => true,
								'tools' => ['search' => ['scope' => 'read', 'filters' => ['client']]],
							],
						],
					],
				],
			],
		];

		$schemas = $this->serviceWithFixture(monolith: $monolith, fragments: ['99-mcp.json' => $fragment])
			->loadConfigurationFile()['components']['schemas'];

		$client = $schemas['client']['configuration']['x-openregister-mcp'];
		$this->assertTrue(condition: $client['enabled'], message: 'the base enabled flag survives');
		$this->assertSame(expected: ['search', 'get', 'create', 'update'], actual: array_keys($client['tools']));
		$this->assertTrue(condition: $client['tools']['search']['readOnlyHint'], message: 'the base verb config is untouched');

		$contact = $schemas['contact']['configuration'];
		$this->assertSame(expected: ['client'], actual: $contact['x-openregister-mcp']['tools']['search']['filters']);
		$this->assertSame(expected: ['kept' => true], actual: $contact['x-other'], message: 'the sibling configuration key survives');
	}//end testFragmentVerbsAreAddedToTheBaseToolsMap()
}//end class
