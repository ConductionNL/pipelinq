<?php

/**
 * Tests that a refused international register search names its reason.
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
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-organisation-abroad-can-be-looked-up-in-an-international-company-register
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ProspectAbroadController;
use OCA\Pipelinq\Kernel\Contracts\CompanyAbroadSearchInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * `GET /api/prospects/abroad` refuses a search it cannot take with a message.
 */
class ProspectAbroadRefusalReasonTest extends TestCase {

	/**
	 * No name, the Netherlands or an uncovered country answers 400 with the
	 * reason as `message`, and the register search is never asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-an-organisation-abroad-can-be-looked-up-in-an-international-company-register
	 */
	public function testARefusedSearchNamesItsReasonAndAsksNothing(): void {
		$search = $this->createMock(originalClassName: CompanyAbroadSearchInterface::class);
		$search->expects($this->never())->method('search');

		$user = $this->createConfiguredMock(originalClassName: IUser::class, configuration: ['getUID' => 'agent-1']);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$controller = new ProspectAbroadController(
			request: $this->createMock(originalClassName: IRequest::class),
			search: $search,
			privilege: new CrmPrivilegeCheck(
				userSession: $this->createConfiguredMock(originalClassName: IUserSession::class, configuration: ['getUser' => $user]),
				policy: $this->createConfiguredMock(originalClassName: ObjectOwnerAccessPolicy::class, configuration: ['isPrivileged' => true])
			),
			l10n: $l10n,
		);

		$cases = [
			['', 'DE', 'Type the name of the company.'],
			['Aachen', 'NL', 'Choose the country of the company.'],
			['Aachen', 'XX', 'Choose the country of the company.'],
		];
		foreach ($cases as [$name, $country, $reason]) {
			$response = $controller->search(name: $name, country: $country);
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
			$this->assertSame(expected: ['message' => $reason], actual: $response->getData());
		}
	}//end testARefusedSearchNamesItsReasonAndAsksNothing()
}//end class
