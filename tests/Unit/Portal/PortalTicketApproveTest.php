<?php

/**
 * Unit tests for the approveRequest portal action.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalTicketApprove;
use PHPUnit\Framework\TestCase;

/**
 * The approveRequest action is offered only in the states it names, posts to a registered route and
 * sends only the hidden request field.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */
final class PortalTicketApproveTest extends TestCase {

	/**
	 * The action is offered only in its own states.
	 *
	 * @return void
	 */
	public function testOfferedOnlyInItsStates(): void {
		$action = PortalTicketApprove::ACTION;

		$this->assertSame('approveRequest', $action['id']);
		$this->assertSame(['field' => 'status', 'in' => ['awaiting_customer']], $action['rowWhen']);
		foreach (['new', 'in_progress', 'resolved', 'closed'] as $status) {
			$this->assertNotContains($status, $action['rowWhen']['in']);
		}
	}//end testOfferedOnlyInItsStates()

	/**
	 * The endpoint is a POST route the app registers.
	 *
	 * @return void
	 */
	public function testEndpointIsARegisteredPostRoute(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$prefix = '/index.php/apps/pipelinq';
		$this->assertStringStartsWith($prefix, PortalTicketApprove::ACTION['endpoint']);
		$url = substr(PortalTicketApprove::ACTION['endpoint'], strlen($prefix));

		$matches = array_filter(
			$routes['routes'],
			static fn (array $route): bool => $route['url'] === $url && ($route['verb'] ?? 'GET') === PortalTicketApprove::ACTION['method']
		);
		$this->assertCount(1, $matches);
	}//end testEndpointIsARegisteredPostRoute()

	/**
	 * The form sends only the request, hidden and required, scoped to the client's own requests.
	 *
	 * @return void
	 */
	public function testSendsOnlyTheHiddenRequest(): void {
		$action = PortalTicketApprove::ACTION;

		$this->assertSame(['request'], $action['fields']);
		$this->assertSame(['request'], $action['requiredFields']);
		$this->assertSame(['visible' => false, 'required' => true], $action['fieldConfigs']['request']);
		$this->assertSame('clientId', $action['scopeClaim']);
		$this->assertSame('clientRequests', $action['attachTo']['collection']);
	}//end testSendsOnlyTheHiddenRequest()
}//end class
