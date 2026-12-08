<?php

/**
 * Unit tests for LeadScoreCriteriaController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\LeadScoreCriteriaController;
use OCA\Pipelinq\Kernel\Contracts\LeadScoreCriteriaServiceInterface;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteria;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The controller passes the three fields and answers a refusal with its status.
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
final class LeadScoreCriteriaControllerTest extends TestCase {

	/**
	 * A controller over a request with the given params.
	 *
	 * @param LeadScoreCriteriaServiceInterface $service The service.
	 * @param array<string, mixed>              $params  The request params.
	 *
	 * @return LeadScoreCriteriaController
	 */
	private function controller(LeadScoreCriteriaServiceInterface $service, array $params = []): LeadScoreCriteriaController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key) => ($params[$key] ?? null));
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new LeadScoreCriteriaController(request: $request, criteria: $service, userSession: $session);
	}//end controller()

	/**
	 * GET answers the criteria in force.
	 *
	 * @return void
	 */
	public function testIndexAnswersTheCriteriaInForce(): void {
		$service = $this->createMock(originalClassName: LeadScoreCriteriaServiceInterface::class);
		$service->method('current')->willReturn((new LeadScoreCriteria())->defaults());

		$response = $this->controller(service: $service)->index();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: (new LeadScoreCriteria())->defaults(), actual: $response->getData());
	}//end testIndexAnswersTheCriteriaInForce()

	/**
	 * PUT passes only the three fields and the administrator.
	 *
	 * @return void
	 */
	public function testUpdatePassesTheThreeFields(): void {
		$params = (new LeadScoreCriteria())->defaults() + ['_route' => 'x', 'other' => 'ignored'];
		$service = $this->createMock(originalClassName: LeadScoreCriteriaServiceInterface::class);
		$service->expects($this->once())->method('save')
			->with((new LeadScoreCriteria())->defaults(), 'admin')
			->willReturn((new LeadScoreCriteria())->defaults() + ['recalculation' => 'queued']);

		$response = $this->controller(service: $service, params: $params)->update();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: 'queued', actual: $response->getData()['recalculation']);
	}//end testUpdatePassesTheThreeFields()

	/**
	 * A refusal answers with its status and reason.
	 *
	 * @return void
	 */
	public function testARefusalAnswersWithItsStatus(): void {
		$service = $this->createMock(originalClassName: LeadScoreCriteriaServiceInterface::class);
		$service->method('save')->willThrowException(new LeadScoreCriteriaException(message: 'Points are a whole number from 0 to 100.', httpStatus: 400));

		$response = $this->controller(service: $service)->update();

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Points are a whole number from 0 to 100.'], actual: $response->getData());
	}//end testARefusalAnswersWithItsStatus()
}//end class
