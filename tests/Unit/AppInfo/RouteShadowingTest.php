<?php

/**
 * Route-table test: no route is hidden behind an earlier one.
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

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The router takes the first route whose verb and pattern match. A route
 * declared after a broader one with placeholders is never reached: on
 * 10 Dec 2026 DELETE /api/notes/single/{noteId} answered notes#deleteAll's
 * 400 "Invalid object type", so deleting one note from a notes card failed.
 */
#[CoversNothing]
class RouteShadowingTest extends TestCase {
	/**
	 * Evaluate appinfo/routes.php.
	 *
	 * @return array<int, array<string, mixed>> The declared routes.
	 */
	private function routes(): array {
		$table = include __DIR__ . '/../../../appinfo/routes.php';
		$this->assertIsArray(actual: $table);

		return $table['routes'];
	}//end routes()

	/**
	 * The regex the router uses for a route url, with its requirements.
	 *
	 * @param array<string, mixed> $route The route entry.
	 *
	 * @return string The pattern.
	 */
	private function pattern(array $route): string {
		$requirements = (array) ($route['requirements'] ?? []);
		$quoted = preg_quote('/' . ltrim((string) $route['url'], '/'), '#');

		return '#^' . preg_replace_callback(
			'#\\\\\{(\w+)\\\\\}#',
			static fn (array $m): string => '(' . ($requirements[$m[1]] ?? '[^/]+') . ')',
			$quoted
		) . '$#';
	}//end pattern()

	/**
	 * Every route can be reached: no earlier route with the same verb matches its url.
	 *
	 * @return void
	 */
	public function testNoRouteIsShadowedByAnEarlierOne(): void {
		$routes = $this->routes();
		$shadowed = [];
		foreach ($routes as $index => $route) {
			$verb = strtoupper((string) ($route['verb'] ?? 'GET'));
			$sample = preg_replace('#\{\w+\}#', 'x7q', '/' . ltrim((string) $route['url'], '/'));
			for ($earlier = 0; $earlier < $index; $earlier++) {
				$before = $routes[$earlier];
				if (strtoupper((string) ($before['verb'] ?? 'GET')) !== $verb) {
					continue;
				}

				if (preg_match($this->pattern(route: $before), (string) $sample) === 1) {
					$shadowed[] = $route['name'] . ' ' . $verb . ' ' . $route['url'] . ' is reached as ' . $before['name'];
					break;
				}
			}
		}

		$this->assertSame(expected: [], actual: $shadowed);
	}//end testNoRouteIsShadowedByAnEarlierOne()

	/**
	 * The single-note delete sits before the delete-all route that would swallow it.
	 *
	 * @return void
	 */
	public function testSingleNoteDeleteComesBeforeDeleteAll(): void {
		$names = array_column($this->routes(), 'name');

		$this->assertLessThan(
			expected: array_search('notes#deleteAll', $names, true),
			actual: array_search('notes#deleteSingle', $names, true)
		);
	}//end testSingleNoteDeleteComesBeforeDeleteAll()
}//end class
