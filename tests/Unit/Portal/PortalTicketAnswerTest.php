<?php

/**
 * Unit tests for the answerRequest portal action.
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

use OCA\Pipelinq\Portal\PortalMessages;
use OCA\Pipelinq\Portal\PortalTicketAnswer;
use PHPUnit\Framework\TestCase;

/**
 * The answer action is offered on open requests only, posts to a real route and carries files.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
 */
final class PortalTicketAnswerTest extends TestCase {

	/**
	 * The action names itself by its id and is offered only while the request is open.
	 *
	 * @return void
	 */
	public function testOfferedOnOpenRequestsOnly(): void {
		$action = PortalTicketAnswer::ACTION;

		$this->assertSame('answerRequest', $action['id']);
		$this->assertSame(['field' => 'status', 'in' => ['new', 'in_progress', 'awaiting_customer']], $action['rowWhen']);
		$this->assertNotContains('closed', PortalTicketAnswer::OPEN);
		$this->assertNotContains('resolved', PortalTicketAnswer::OPEN);
	}//end testOfferedOnOpenRequestsOnly()

	/**
	 * The endpoint the action posts to is a POST route the app registers.
	 *
	 * @return void
	 */
	public function testEndpointIsARegisteredPostRoute(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$prefix = '/index.php/apps/pipelinq';
		$this->assertStringStartsWith($prefix, PortalTicketAnswer::ACTION['endpoint']);
		$url = substr(PortalTicketAnswer::ACTION['endpoint'], strlen($prefix));

		$matches = array_filter(
			$routes['routes'],
			static fn (array $route): bool => $route['url'] === $url && ($route['verb'] ?? 'GET') === PortalTicketAnswer::ACTION['method']
		);
		$this->assertCount(1, $matches);
	}//end testEndpointIsARegisteredPostRoute()

	/**
	 * Every required field is a field of the form, the row carries the request, and files are capped.
	 *
	 * @return void
	 */
	public function testFormFieldsAndFilesAreConsistent(): void {
		$action = PortalTicketAnswer::ACTION;

		$this->assertSame([], array_values(array_diff($action['requiredFields'], $action['fields'])));
		$this->assertContains($action['rowField'], $action['fields']);
		$this->assertFalse($action['fieldConfigs'][$action['rowField']]['visible']);
		$this->assertSame(PortalMessages::REPLY_MAX_FILES, $action['files']['max']);
		$this->assertGreaterThan(0, $action['files']['max']);
		$this->assertSame('clientRequests', $action['attachTo']['collection']);
	}//end testFormFieldsAndFilesAreConsistent()
}//end class
