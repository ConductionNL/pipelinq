<?php

/**
 * NoteTemplateController: the templates a notes card offers.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\CrmUserGuard;
use OCA\Pipelinq\Controller\NoteTemplateController;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Note\NoteTemplates;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A CRM user gets the templates for the record kind asked for; anyone else a 403.
 */
#[CoversClass(\OCA\Pipelinq\Controller\NoteTemplateController::class)]
#[UsesClass(\OCA\Pipelinq\Controller\CrmUserGuard::class)]
#[UsesClass(\OCA\Pipelinq\Service\Note\NoteTemplates::class)]
class NoteTemplateControllerTest extends TestCase {

	/**
	 * The controller for a caller who is (or is not) a CRM user.
	 *
	 * @param bool $privileged Whether the caller is a CRM user.
	 *
	 * @return NoteTemplateController The controller.
	 */
	private function controller(bool $privileged): NoteTemplateController {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('agent');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createStub(ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		return new NoteTemplateController(
			request: $this->createStub(IRequest::class),
			templates: new NoteTemplates(appConfig: $appConfig),
			guard: new CrmUserGuard(userSession: $session, policy: $policy),
		);
	}//end controller()

	/**
	 * A CRM user on a lead gets the lead and the generic templates, as `results`.
	 *
	 * @return void
	 */
	public function testACrmUserGetsTheTemplatesForTheKind(): void {
		$response = $this->controller(privileged: true)->index(for: 'lead');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['Eerste contact', 'Terugbelgesprek', 'Kwalificatiegesprek', 'Voorstel verstuurd'],
			array_column(array: $response->getData()['results'], column_key: 'name')
		);
		$this->assertArrayHasKey('body', $response->getData()['results'][0]);
	}//end testACrmUserGetsTheTemplatesForTheKind()

	/**
	 * Someone outside the CRM gets a 403 and no templates.
	 *
	 * @return void
	 */
	public function testANonCrmUserIsRefused(): void {
		$response = $this->controller(privileged: false)->index(for: 'lead');

		$this->assertSame(403, $response->getStatus());
		$this->assertArrayNotHasKey('results', $response->getData());
	}//end testANonCrmUserIsRefused()
}//end class
