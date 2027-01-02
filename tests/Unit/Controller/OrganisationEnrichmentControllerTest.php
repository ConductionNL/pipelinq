<?php

/**
 * Unit tests for OrganisationEnrichmentController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\OrganisationEnrichmentController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\OrganisationEnrichmentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The enrichment endpoints check the CRM capability before any lookup or write.
 *
 * @spec openspec/specs/client-management/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Controller\OrganisationEnrichmentController::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivilegeRefused::class)]
#[UsesClass(\OCA\Pipelinq\Middleware\CrmPrivileged::class)]
class OrganisationEnrichmentControllerTest extends TestCase {

	/**
	 * The privilege middleware of the controller built last.
	 *
	 * @var CrmPrivilegeMiddleware
	 */
	private CrmPrivilegeMiddleware $middleware;
	/**
	 * A controller for a signed-in user.
	 *
	 * @param OrganisationEnrichmentService $service    The service.
	 * @param bool                          $privileged Whether the user may change the CRM.
	 * @param mixed                         $param      What getParam answers.
	 *
	 * @return OrganisationEnrichmentController The controller.
	 */
	private function controller(OrganisationEnrichmentService $service, bool $privileged, mixed $param): OrganisationEnrichmentController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn($param);
		$user = $this->createConfiguredMock(IUser::class, ['getUID' => 'pieter']);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->middleware = new CrmPrivilegeMiddleware(
			check: new CrmPrivilegeCheck(
				userSession: $this->createConfiguredMock(type: IUserSession::class, configuration: ['getUser' => $user]),
				policy: $this->createConfiguredMock(type: ObjectOwnerAccessPolicy::class, configuration: ['isPrivileged' => $privileged])
			),
			l10n: $l10n
		);

		return new OrganisationEnrichmentController(
			$request,
			$service,
			$l10n,
		);
	}//end controller()

	/**
	 * The middleware's refusal of an action, as Nextcloud dispatches it, or null when it lets the action run.
	 *
	 * @param OrganisationEnrichmentController $controller The controller.
	 * @param string                           $action     The action.
	 *
	 * @return Response|null The refusal.
	 */
	private function refusal(OrganisationEnrichmentController $controller, string $action): ?Response {
		try {
			$this->middleware->beforeController($controller, $action);
		} catch (CrmPrivilegeRefused $refused) {
			return $this->middleware->afterException($controller, $action, $refused);
		}

		return null;
	}//end refusal()

	/**
	 * A user without the CRM capability is refused before any lookup or write.
	 *
	 * @return void
	 */
	public function testAUserWithoutTheCrmCapabilityIsRefused(): void {
		$service = $this->createMock(OrganisationEnrichmentService::class);
		$service->expects($this->never())->method('propose');
		$service->expects($this->never())->method('apply');

		$controller = $this->controller(service: $service, privileged: false, param: ['c1']);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->refusal(controller: $controller, action: 'propose')?->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->refusal(controller: $controller, action: 'apply')?->getStatus());
	}//end testAUserWithoutTheCrmCapabilityIsRefused()

	/**
	 * Proposing without a selection is a 400.
	 *
	 * @return void
	 */
	public function testProposingWithoutASelectionIsRefused(): void {
		$service = $this->createMock(OrganisationEnrichmentService::class);
		$service->expects($this->never())->method('propose');

		$response = $this->controller(service: $service, privileged: true, param: [])->propose();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testProposingWithoutASelectionIsRefused()

	/**
	 * The selection reaches the service as strings.
	 *
	 * @return void
	 */
	public function testTheSelectionReachesTheService(): void {
		$service = $this->createMock(OrganisationEnrichmentService::class);
		$service->expects($this->once())->method('propose')->with(['c1', '2'])->willReturn(['proposals' => [], 'notFound' => []]);

		$response = $this->controller(service: $service, privileged: true, param: ['c1', 2])->propose();

		$this->assertSame(['proposals' => [], 'notFound' => []], $response->getData());
	}//end testTheSelectionReachesTheService()

	/**
	 * The accepted changes reach the service and its answer is returned; no list is a 400.
	 *
	 * @return void
	 */
	public function testApplyWritesTheAcceptedChanges(): void {
		$changes = [['clientId' => 'c1', 'field' => 'website', 'value' => 'https://acme.example']];
		$service = $this->createMock(OrganisationEnrichmentService::class);
		$service->expects($this->once())->method('apply')->with($changes)->willReturn(['updated' => 1]);

		$response = $this->controller(service: $service, privileged: true, param: $changes)->apply();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['updated' => 1], $response->getData());

		$refused = $this->controller(service: $this->createMock(OrganisationEnrichmentService::class), privileged: true, param: 'c1')->apply();
		$this->assertSame(Http::STATUS_BAD_REQUEST, $refused->getStatus());
		$this->assertSame(['error' => 'No changes to write'], $refused->getData());
	}//end testApplyWritesTheAcceptedChanges()
}//end class
