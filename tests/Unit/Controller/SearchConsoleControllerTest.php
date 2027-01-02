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
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The search queries endpoint reads its window, limit and property from the query.
 */
final class SearchConsoleControllerTest extends TestCase {

	/**
	 * The controller over a report that records how it was asked.
	 *
	 * @param array<string, mixed> $query     The request query.
	 * @param array<int, mixed>    $asked     Receives the arguments the report got.
	 * @param bool                 $privileged Whether the session user holds the CRM privilege.
	 *
	 * @return SearchConsoleController
	 */
	private function controller(array $query, array &$asked, bool $privileged = true): SearchConsoleController {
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

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('manager');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createConfiguredMock(
			type: ObjectOwnerAccessPolicy::class,
			configuration: ['isPrivileged' => $privileged, 'mayAccess' => $privileged]
		);

		return new SearchConsoleController(
			appName: 'pipelinq',
			request: $request,
			report: $report,
			importer: $importer,
			privilege: new CrmPrivilegeCheck(userSession: $session, policy: $policy)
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
	 * A user without the CRM privilege is refused and the report is not asked.
	 *
	 * @return void
	 */
	public function testAUserWithoutThePrivilegeIsRefused(): void {
		$asked    = ['untouched'];
		$response = $this->controller(query: [], asked: $asked, privileged: false)->index();

		$this->assertSame(expected: ['untouched'], actual: $asked);
		$this->assertGreaterThanOrEqual(minimum: 400, actual: $response->getStatus());
	}//end testAUserWithoutThePrivilegeIsRefused()
}//end class
