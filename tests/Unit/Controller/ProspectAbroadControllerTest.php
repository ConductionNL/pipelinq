<?php

/**
 * Contract tests for ProspectAbroadController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ProspectAbroadController;
use OCA\Pipelinq\Kernel\Contracts\CompanyAbroadSearchInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * `GET /api/prospects/abroad`: who may search, and what a search needs.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
#[CoversClass(\OCA\Pipelinq\Controller\ProspectAbroadController::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivilegeRefused::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivileged::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\Support\StandardProtocolPaths::class)]
class ProspectAbroadControllerTest extends TestCase {

	/**
	 * The privilege middleware of the controller built last.
	 *
	 * @var CrmPrivilegeMiddleware
	 */
	private CrmPrivilegeMiddleware $middleware;
	/**
	 * Build the controller.
	 *
	 * @param CompanyAbroadSearchInterface $search The search.
	 * @param string|null $uid The signed-in uid, or null for anonymous.
	 * @param bool $privileged Whether that user is in a privileged group.
	 *
	 * @return ProspectAbroadController
	 */
	private function controller(CompanyAbroadSearchInterface $search, ?string $uid, bool $privileged = true): ProspectAbroadController {
		$user = null;
		if ($uid !== null) {
			$user = $this->createConfiguredMock(IUser::class, ['getUID' => $uid]);
		}

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->middleware = new CrmPrivilegeMiddleware(
			check: new CrmPrivilegeCheck(
				userSession: $this->createConfiguredMock(type: IUserSession::class, configuration: ['getUser' => $user]),
				policy: $this->createConfiguredMock(type: ObjectOwnerAccessPolicy::class, configuration: ['isPrivileged' => $privileged])
			),
			l10n: $l10n
		);

		return new ProspectAbroadController(
			$this->createMock(IRequest::class),
			$search,
			$l10n,
		);
	}//end controller()

	/**
	 * The status CrmPrivilegeMiddleware answers for search(), or null when it lets it run.
	 *
	 * @param ProspectAbroadController $controller The controller.
	 *
	 * @return int|null The refusal's status.
	 */
	private function refusedStatus(ProspectAbroadController $controller): ?int {
		try {
			$this->middleware->beforeController($controller, 'search');
		} catch (CrmPrivilegeRefused $refused) {
			return $this->middleware->afterException($controller, 'search', $refused)->getStatus();
		}

		return null;
	}//end refusedStatus()

	/**
	 * The route names this controller and method.
	 *
	 * @return void
	 */
	public function testTheRouteNamesThisMethod(): void {
		$routes = (require dirname(__DIR__, 3) . '/appinfo/routes.php')['routes'];
		$found = array_values(array_filter($routes, static fn (array $route): bool => $route['url'] === '/api/prospects/abroad'));

		$this->assertCount(1, $found);
		$this->assertSame('prospectAbroad#search', $found[0]['name']);
		$this->assertSame('GET', $found[0]['verb']);
	}//end testTheRouteNamesThisMethod()

	/**
	 * A name and a covered country are searched, the country upper-cased.
	 *
	 * @return void
	 */
	public function testANameAndACountryAreSearched(): void {
		$found = [['name' => 'Stadt Aachen Verkehrsbetriebe GmbH', 'registrationNumber' => 'HRB 1234', 'place' => 'Aachen', 'address' => '', 'country' => 'DE', 'active' => true]];
		$search = $this->createMock(CompanyAbroadSearchInterface::class);
		$search->expects($this->once())->method('search')->with('Aachen', 'DE')->willReturn($found);

		$response = $this->controller(search: $search, uid: 'agent-1')->search(name: ' Aachen ', country: 'de');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => $found], $response->getData());
	}//end testANameAndACountryAreSearched()

	/**
	 * No name, the Netherlands or an unknown code is a 400; anonymous and unprivileged users are refused; nothing is searched.
	 *
	 * @return void
	 */
	public function testBadInputAndOutsidersAreRefused(): void {
		$search = $this->createMock(CompanyAbroadSearchInterface::class);
		$search->expects($this->never())->method('search');
		$controller = $this->controller(search: $search, uid: 'agent-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->search(name: '', country: 'DE')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->search(name: str_repeat('a', 121), country: 'DE')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->search(name: 'Aachen', country: 'NL')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->search(name: 'Aachen', country: 'XX')->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->refusedStatus(controller: $this->controller(search: $search, uid: null)));
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->refusedStatus(controller: $this->controller(search: $search, uid: 'visitor', privileged: false)));
		$this->assertNull(actual: $this->refusedStatus(controller: $this->controller(search: $search, uid: 'agent-1')));
	}//end testBadInputAndOutsidersAreRefused()
}//end class
