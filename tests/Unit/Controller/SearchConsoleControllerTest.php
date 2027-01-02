<?php

/**
 * Unit tests for SearchConsoleController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\SearchConsoleController;
use OCA\Pipelinq\Kernel\Contracts\SearchConsoleImportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SearchQueryReportServiceInterface;
use OCA\Pipelinq\Middleware\CrmPrivileged;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The search queries endpoint reads its window, limit and property from the query.
 */
final class SearchConsoleControllerTest extends TestCase {

	/**
	 * The controller over a report that records how it was asked.
	 *
	 * @param array<string, mixed> $query     The request query.
	 * @param array<int, mixed>    $asked     Receives the arguments the report got.
	 *
	 * @return SearchConsoleController
	 */
	private function controller(array $query, array &$asked): SearchConsoleController {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($query[$key] ?? $default)
		);

		$report = $this->createMock(type: SearchQueryReportServiceInterface::class);
		$report->method('topQueries')->willReturnCallback(
			static function (?string $from, ?string $to, int $limit, ?string $property) use (&$asked): array {
				$asked = [$from, $to, $limit, $property];
				return ['rows' => []];
			}
		);

		$importer = $this->createMock(type: SearchConsoleImportServiceInterface::class);
		$importer->method('hasKey')->willReturn(true);
		$importer->method('properties')->willReturn(['sc-domain:example.org']);

		return new SearchConsoleController(
			appName: 'pipelinq',
			request: $request,
			report: $report,
			importer: $importer,
		);
	}//end controller()

	/**
	 * The window, limit and property in the query reach the report.
	 *
	 * @return void
	 */
	public function testTheQueryReachesTheReport(): void {
		$asked    = [];
		$response = $this->controller(
			query: ['from' => '2027-01-01', 'to' => '2027-01-31', 'limit' => '10', 'property' => 'sc-domain:example.org'],
			asked: $asked
		)->index();

		$this->assertSame(expected: ['2027-01-01', '2027-01-31', 10, 'sc-domain:example.org'], actual: $asked);
		$this->assertTrue(condition: $response->getData()['configured']);
		$this->assertSame(expected: ['sc-domain:example.org'], actual: $response->getData()['properties']);
	}//end testTheQueryReachesTheReport()

	/**
	 * A query without values asks for the default window, 50 rows and every property.
	 *
	 * @return void
	 */
	public function testAnEmptyQueryAsksForTheDefaults(): void {
		$asked = [];
		$this->controller(query: [], asked: $asked)->index();

		$this->assertSame(expected: [null, null, 50, null], actual: $asked);
	}//end testAnEmptyQueryAsksForTheDefaults()

	/**
	 * The action is marked for the CRM privilege, which CrmPrivilegeMiddleware enforces before it runs.
	 *
	 * @return void
	 */
	public function testTheActionIsMarkedForTheCrmPrivilege(): void {
		$marker = (new ReflectionMethod(objectOrMethod: SearchConsoleController::class, method: 'index'))->getAttributes(name: CrmPrivileged::class);

		$this->assertCount(expectedCount: 1, haystack: $marker);
	}//end testTheActionIsMarkedForTheCrmPrivilege()
}//end class
