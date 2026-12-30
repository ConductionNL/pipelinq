<?php

/**
 * Route-table test: the kassakoppeling audit log offers no write verb on an entry.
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
 * An audit entry is append-only: the route table has no PUT, PATCH or DELETE
 * that reaches /api/kassakoppeling/audit/{id}, so the router answers 405.
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md
 */
#[CoversNothing]
class KassakoppelingAuditRoutesTest extends TestCase {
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
	 * Whether a route of the table answers the verb on the url.
	 *
	 * @param array<string, mixed> $route The route entry.
	 * @param string               $verb  The HTTP verb.
	 * @param string               $url   The concrete url.
	 *
	 * @return bool True when the route matches.
	 */
	private function answers(array $route, string $verb, string $url): bool {
		if (strtoupper((string) ($route['verb'] ?? 'GET')) !== $verb) {
			return false;
		}

		$requirements = (array) ($route['requirements'] ?? []);
		$quoted = preg_quote('/' . ltrim((string) $route['url'], '/'), '#');
		$pattern = '#^' . preg_replace_callback(
			'#\\\\\{(\w+)\\\\\}#',
			static fn (array $m): string => '(' . ($requirements[$m[1]] ?? '[^/]+') . ')',
			$quoted
		) . '$#';

		return preg_match($pattern, $url) === 1;
	}//end answers()

	/**
	 * No write verb other than the POST that appends reaches an audit entry or the log.
	 *
	 * @return void
	 */
	public function testAnAuditEntryCannotBeChangedOrRemoved(): void {
		$routes = $this->routes();
		$reached = [];
		foreach (['PUT', 'PATCH', 'DELETE'] as $verb) {
			foreach (['/api/kassakoppeling/audit/entry-1', '/api/kassakoppeling/audit'] as $url) {
				foreach ($routes as $route) {
					if ($this->answers(route: $route, verb: $verb, url: $url) === true) {
						$reached[] = $verb . ' ' . $url . ' -> ' . $route['name'];
					}
				}
			}
		}

		$this->assertSame([], $reached);
	}//end testAnAuditEntryCannotBeChangedOrRemoved()

	/**
	 * The audit log is reachable at all, so the test above is not vacuous.
	 *
	 * @return void
	 */
	public function testTheAuditLogCanBeReadAndAppended(): void {
		$names = [];
		foreach ($this->routes() as $route) {
			if ($this->answers(route: $route, verb: 'GET', url: '/api/kassakoppeling/audit/entry-1') === true) {
				$names[] = $route['name'];
			}
			if ($this->answers(route: $route, verb: 'POST', url: '/api/kassakoppeling/audit') === true) {
				$names[] = $route['name'];
			}
		}

		$this->assertContains('kassakoppelingAudit#show', $names);
		$this->assertContains('kassakoppelingAudit#create', $names);
	}//end testTheAuditLogCanBeReadAndAppended()
}//end class
