<?php

/**
 * Tail tests for RoadmapFeatureCatalog.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\RoadmapFeatureCatalog;
use OCP\App\IAppManager;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A done spec without a Purpose section is listed with an empty summary.
 */
#[CoversClass(\OCA\Pipelinq\Service\RoadmapFeatureCatalog::class)]
class RoadmapFeatureCatalogTail2Test extends TestCase {

	/**
	 * The temporary specs directory.
	 *
	 * @var string
	 */
	private string $specsDir = '';

	/**
	 * Remove the temporary specs.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (glob($this->specsDir . '/*/spec.md') ?: [] as $file) {
			unlink($file);
			rmdir(dirname($file));
		}

		if ($this->specsDir !== '') {
			@rmdir($this->specsDir);
		}
	}//end tearDown()

	/**
	 * Without `## Purpose` the summary is empty; the title comes from the H1.
	 *
	 * @return void
	 */
	public function testADoneSpecWithoutPurposeHasAnEmptySummary(): void {
		$this->specsDir = sys_get_temp_dir() . '/pq-roadmap-tail2-' . uniqid('', true);
		mkdir($this->specsDir . '/quotes', 0777, true);
		file_put_contents(
			$this->specsDir . '/quotes/spec.md',
			"---\nstatus: done\n---\n# Quotes Specification\n\n## Requirements\n\nSome text.\n"
		);

		$catalog = new RoadmapFeatureCatalog(
			appManager: $this->createMock(IAppManager::class),
			cacheFactory: $this->createMock(ICacheFactory::class)
		);

		$this->assertSame(
			[['slug' => 'quotes', 'title' => 'Quotes', 'summary' => '', 'docsUrl' => 'openspec/specs/quotes/spec.md']],
			$catalog->extractFeaturesFromSpecs(specsDir: $this->specsDir)
		);
	}//end testADoneSpecWithoutPurposeHasAnEmptySummary()
}//end class
