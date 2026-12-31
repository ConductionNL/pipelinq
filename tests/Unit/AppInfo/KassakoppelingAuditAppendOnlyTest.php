<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use OCA\Pipelinq\Controller\KassakoppelingAuditController;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The kassakoppeling audit log is append-only: no route changes or removes an
 * entry, so Nextcloud answers a PUT or PATCH on an entry with 405, and the
 * controller has no method that could change one.
 *
 * @spec openspec/specs/pos-kassakoppeling-audit/spec.md#scenario-no-putpatch-allowed-on-audit-entries-req-audit-001-03
 */
#[CoversNothing]
class KassakoppelingAuditAppendOnlyTest extends TestCase {

	/**
	 * The verbs the routes declare for the audit urls.
	 *
	 * @return array<int, string> Upper-case verbs of every route under `/api/kassakoppeling/audit`.
	 */
	private function auditVerbs(): array {
		$table = include dirname(path: __DIR__, levels: 3) . '/appinfo/routes.php';
		$verbs = [];
		foreach ($table['routes'] as $route) {
			if (str_starts_with(haystack: (string)$route['url'], needle: '/api/kassakoppeling/audit') === true) {
				$verbs[] = strtoupper(string: (string)($route['verb'] ?? 'GET'));
			}
		}

		return $verbs;
	}//end auditVerbs()

	public function testTheAuditUrlsAreDeclared(): void {
		$this->assertContains(needle: 'POST', haystack: $this->auditVerbs());
		$this->assertContains(needle: 'GET', haystack: $this->auditVerbs());
	}//end testTheAuditUrlsAreDeclared()

	public function testNoRouteChangesOrRemovesAnAuditEntry(): void {
		$changing = array_intersect($this->auditVerbs(), ['PUT', 'PATCH', 'DELETE']);

		$this->assertSame(expected: [], actual: array_values(array: $changing));
	}//end testNoRouteChangesOrRemovesAnAuditEntry()

	public function testTheControllerHasNoMethodThatChangesAnEntry(): void {
		foreach (['update', 'edit', 'patch', 'destroy', 'delete'] as $method) {
			$this->assertFalse(condition: method_exists(object_or_class: KassakoppelingAuditController::class, method: $method), message: $method . ' would change an audit entry');
		}
	}//end testTheControllerHasNoMethodThatChangesAnEntry()
}//end class
