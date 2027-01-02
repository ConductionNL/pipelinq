<?php

/**
 * Unit tests: what pipelinq says about itself matches what it ships.
 *
 * The intro page may only claim features the code ships, may not name a
 * third-party product the code does not wire in, and every page that names a
 * Nextcloud version or the OpenRegister requirement must agree with
 * appinfo/info.xml.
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

use OCA\Pipelinq\Controller\ContactmomentController;
use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Quote\QuoteContract;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class BetaAlignmentTest extends TestCase {
	/**
	 * Third-party products a marketing page could name, and what the code needs to contain before it may.
	 *
	 * @var array<string, string>
	 */
	private const THIRD_PARTY_PRODUCTS = [
		'Exact Online' => 'Exact',
		'Twinfield'    => 'Twinfield',
		'AFAS'         => 'Afas',
		'Moneybird'    => 'Moneybird',
		'DocuSign'     => 'DocuSign',
		'Power BI'     => 'PowerBi',
		'Salesforce'   => 'Salesforce',
		'HubSpot'      => 'HubSpot',
	];

	/**
	 * The app's root directory.
	 *
	 * @var string
	 */
	private string $appPath;

	/**
	 * The parsed appinfo/info.xml.
	 *
	 * @var SimpleXMLElement
	 */
	private SimpleXMLElement $info;

	/**
	 * Locate the app and parse its info.xml.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = dirname(__DIR__, 3);
		$this->info    = new SimpleXMLElement((string)file_get_contents($this->appPath . '/appinfo/info.xml'));
	}//end setUp()

	/**
	 * Every feature the intro page lists has a schema or a class that ships it.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-product-page-feature-claim-traced-to-code
	 *
	 * @return void
	 */
	public function testEveryIntroFeatureClaimIsTracedToCode(): void {
		$intro = $this->read(path: 'docs/intro.md');

		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appPath);
		$schemas = ((new ConfigFileLoaderService($appManager))->loadConfigurationFile()['components']['schemas'] ?? []);

		$claims = [
			'lead pipeline'           => fn (): bool => isset($schemas['lead'], $schemas['pipeline']),
			'Clients and contacts'    => fn (): bool => isset($schemas['client'], $schemas['contact']),
			'Quotes that become the contract' => fn (): bool => isset($schemas['salesQuote'], $schemas['salesContract']) && method_exists(QuoteContract::class, 'contractFrom'),
			'Contactmoment logging'   => fn (): bool => in_array('interaction', ($schemas['ticket']['properties']['ticketType']['enum'] ?? []), true)
				&& class_exists(ContactmomentController::class),
			'scheduled CSV'           => fn (): bool => isset($schemas['exportJob']['properties']['scheduleCron'])
				&& ($schemas['exportJob']['properties']['format']['enum'] ?? []) === ['csv', 'parquet', 'jsonl']
				&& class_exists(ExportJobService::class),
		];

		foreach ($claims as $claim => $shipped) {
			$this->assertStringContainsString($claim, (string)preg_replace('/\s+/', ' ', $intro), 'the intro no longer makes the claim "' . $claim . '"; update this test');
			$this->assertTrue($shipped(), 'the intro claims "' . $claim . '" but nothing in lib/ ships it');
		}
	}//end testEveryIntroFeatureClaimIsTracedToCode()

	/**
	 * A third-party product is named on the intro or in the app description only when lib/ or src/ wires it in.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-unverifiable-integration-claim-is-removed
	 *
	 * @return void
	 */
	public function testNoThirdPartyProductIsClaimedWithoutCode(): void {
		$surfaces = $this->read(path: 'docs/intro.md') . "\n" . implode("\n", array_map('strval', $this->info->xpath('/info/description')));
		$code     = $this->sources(dirs: ['lib', 'src'], extensions: ['php', 'js', 'vue', 'ts']);

		foreach (self::THIRD_PARTY_PRODUCTS as $product => $codeName) {
			if (stripos($surfaces, $product) === false) {
				continue;
			}

			$this->assertNotFalse(stripos($code, $codeName), 'a marketing surface names ' . $product . ' but no code in lib/ or src/ wires it in');
		}

		$this->assertNotFalse(stripos($code, 'OpenRegister'), 'the OpenRegister claim itself must stay backed by code');
	}//end testNoThirdPartyProductIsClaimedWithoutCode()

	/**
	 * Every doc that names a Nextcloud version range names the one info.xml declares.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-docs-nextcloud-version-matches-infoxml
	 *
	 * @return void
	 */
	public function testDocsNextcloudVersionMatchesInfoXml(): void {
		$nextcloud = $this->info->xpath('/info/dependencies/nextcloud')[0];
		$min       = (string)$nextcloud['min-version'];
		$max       = (string)$nextcloud['max-version'];
		$this->assertSame(['32', '35'], [$min, $max]);

		$install = $this->read(path: 'docs/installation.md');
		$this->assertStringContainsString('Nextcloud ' . $min . ' to ' . $max, $install);

		foreach ($this->docs() as $path => $text) {
			preg_match_all('/Nextcloud (\d{2})(?:\+| or later| and later)/', $text, $floors);
			foreach ($floors[1] as $floor) {
				$this->assertSame($min, $floor, $path . ' states Nextcloud ' . $floor . ' as the minimum; info.xml says ' . $min);
			}

			preg_match_all('/(?:tested|supported) through (\d{2})/', $text, $ceilings);
			foreach ($ceilings[1] as $ceiling) {
				$this->assertSame($max, $ceiling, $path . ' states Nextcloud ' . $ceiling . ' as the maximum; info.xml says ' . $max);
			}
		}
	}//end testDocsNextcloudVersionMatchesInfoXml()

	/**
	 * The OpenRegister requirement the description states is a comment in <dependencies> that names its proof.
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-claimed-app-dependency-is-documented-in-infoxml
	 *
	 * @return void
	 */
	public function testClaimedAppDependencyIsDocumentedInInfoXml(): void {
		$this->assertStringContainsString('**Requires:** [OpenRegister]', (string)$this->info->xpath('/info/description')[0]);

		$xml = $this->read(path: 'appinfo/info.xml');
		$this->assertSame(1, preg_match('#<dependencies>(.*?)</dependencies>#s', $xml, $block));
		preg_match_all('#<!--(.*?)-->#s', $block[1], $comments);
		$dependency = array_values(array_filter($comments[1], static fn (string $c): bool => str_contains($c, 'App dependency') && str_contains($c, 'OpenRegister')));

		$this->assertCount(1, $dependency, 'the <dependencies> block must name OpenRegister as an app dependency in a comment');
		$this->assertMatchesRegularExpression('#lib/Settings/pipelinq_register\.json#', $dependency[0], 'the comment must name the code that proves the dependency');
		$this->assertFileExists($this->appPath . '/lib/Settings/pipelinq_register.json');
	}//end testClaimedAppDependencyIsDocumentedInInfoXml()

	/**
	 * A file of the app, by path relative to its root.
	 *
	 * @param string $path The relative path.
	 *
	 * @return string
	 */
	private function read(string $path): string {
		$this->assertFileExists($this->appPath . '/' . $path);
		return (string)file_get_contents($this->appPath . '/' . $path);
	}//end read()

	/**
	 * The markdown docs, excluding dated audit records that describe the platform they were run on.
	 *
	 * @return array<string, string>
	 */
	private function docs(): array {
		$docs = [];
		foreach ($this->files(dirs: ['docs'], extensions: ['md', 'mdx']) as $path) {
			if (str_contains($path, '/node_modules/') === true || str_starts_with($path, 'docs/compliance/') === true) {
				continue;
			}

			$docs[$path] = (string)file_get_contents($this->appPath . '/' . $path);
		}

		return $docs;
	}//end docs()

	/**
	 * The concatenated sources under the given directories.
	 *
	 * @param array<int, string> $dirs       Directories relative to the app root.
	 * @param array<int, string> $extensions File extensions to read.
	 *
	 * @return string
	 */
	private function sources(array $dirs, array $extensions): string {
		$code = '';
		foreach ($this->files(dirs: $dirs, extensions: $extensions) as $path) {
			$code .= (string)file_get_contents($this->appPath . '/' . $path) . "\n";
		}

		return $code;
	}//end sources()

	/**
	 * The files under the given directories with one of the extensions, relative to the app root.
	 *
	 * @param array<int, string> $dirs       Directories relative to the app root.
	 * @param array<int, string> $extensions File extensions to keep.
	 *
	 * @return array<int, string>
	 */
	private function files(array $dirs, array $extensions): array {
		$paths = [];
		foreach ($dirs as $dir) {
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->appPath . '/' . $dir, RecursiveDirectoryIterator::SKIP_DOTS));
			foreach ($iterator as $file) {
				if (in_array($file->getExtension(), $extensions, true) === true) {
					$paths[] = substr($file->getPathname(), strlen($this->appPath) + 1);
				}
			}
		}

		$this->assertNotEmpty($paths);
		return $paths;
	}//end files()
}//end class
