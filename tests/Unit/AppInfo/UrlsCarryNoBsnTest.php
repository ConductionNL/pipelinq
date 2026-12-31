<?php

/**
 * Route-table test: no backend route and no page route puts a citizen service number in the URL.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A URL ends up in Referer headers, analytics and logs, so the BSN travels in a
 * POST body and never in a path or placeholder; pages are addressed by internal id.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 */
#[CoversNothing]
class UrlsCarryNoBsnTest extends TestCase {
	/**
	 * The urls of every backend route.
	 *
	 * @return array<int, string> The declared route urls.
	 */
	private function backendUrls(): array {
		$table = include __DIR__ . '/../../../appinfo/routes.php';
		$this->assertIsArray(actual: $table);

		$urls = [];
		foreach (($table['routes'] ?? []) as $route) {
			$urls[] = (string) ($route['url'] ?? '');
		}

		return $urls;
	}//end backendUrls()

	/**
	 * The path of every page the manifest declares, including the fragments.
	 *
	 * @return array<int, string> The page paths.
	 */
	private function pagePaths(): array {
		$root = __DIR__ . '/../../../src';
		$files = array_merge([$root . '/manifest.json'], glob($root . '/manifest.d/*.json') ?: []);

		$paths = [];
		foreach ($files as $file) {
			$document = json_decode((string) file_get_contents($file), true);
			$pages = is_array($document) === true ? ($document['pages'] ?? []) : [];
			foreach ($pages as $page) {
				$paths[] = (string) ($page['route'] ?? '');
			}
		}

		return $paths;
	}//end pagePaths()

	/**
	 * No backend route has a bsn in its path or as a placeholder, and the lookup takes it in the body.
	 *
	 * @return void
	 */
	public function testNoBackendRouteCarriesABsn(): void {
		$urls = $this->backendUrls();
		$this->assertContains('/api/brp/lookup', $urls);

		$offending = array_values(array_filter($urls, static fn (string $url): bool => stripos($url, 'bsn') !== false));
		$this->assertSame([], $offending, 'These routes put a BSN in the URL: ' . implode(', ', $offending));
	}//end testNoBackendRouteCarriesABsn()

	/**
	 * No page route has a bsn in its path or as a placeholder; the detail pages are addressed by id.
	 *
	 * @return void
	 */
	public function testNoPageRouteCarriesABsn(): void {
		$paths = $this->pagePaths();
		$this->assertContains('/clients/:id', $paths);

		$offending = array_values(array_filter($paths, static fn (string $path): bool => stripos($path, 'bsn') !== false));
		$this->assertSame([], $offending, 'These pages put a BSN in the URL: ' . implode(', ', $offending));
	}//end testNoPageRouteCarriesABsn()
}//end class
