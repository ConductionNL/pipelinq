<?php

/**
 * Coverage tests for SegmentController: show with an estimate, string-encoded
 * rules in the create and preview bodies, and a refused create.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Kernel\Contracts\SegmentSignalsInterface;
use OCA\Pipelinq\Controller\SegmentController;
use OCA\Pipelinq\Kernel\Contracts\ComplianceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for SegmentController.
 */
#[CoversClass(\OCA\Pipelinq\Controller\SegmentController::class)]
#[UsesClass(\OCA\Pipelinq\Controller\CrmCallerGate::class)]
class SegmentControllerCoverageTest extends TestCase {
	/**
	 * The segment service.
	 *
	 * @var SegmentServiceInterface&MockObject
	 */
	private SegmentServiceInterface $segments;

	/**
	 * Build the controller over request params.
	 *
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return SegmentController
	 */
	private function controller(array $params): SegmentController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$user = $this->createConfiguredMock(IUser::class, ['getUID' => 'anna']);
		$this->segments = $this->createMock(SegmentServiceInterface::class);

		return new SegmentController(
			$request,
			$this->segments,
			$this->createConfiguredMock(IUserSession::class, ['getUser' => $user]),
			$this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => true, 'mayAccess' => true]),
			$this->createMock(ComplianceServiceInterface::class),
			$this->createMock(SegmentSignalsInterface::class)
		);
	}//end controller()

	/**
	 * Show adds the estimated size to the segment.
	 *
	 * @return void
	 */
	public function testShowAddsEstimatedSize(): void {
		$controller = $this->controller([]);
		$this->segments->method('getSegmentById')->with('s1')->willReturn(['id' => 's1']);
		$this->segments->method('estimateSize')->with('s1')->willReturn(12);

		$response = $controller->show('s1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 's1', 'estimatedSize' => 12], $response->getData());
	}//end testShowAddsEstimatedSize()

	/**
	 * Create decodes JSON-string rules and answers 400 with the service's error.
	 *
	 * @return void
	 */
	public function testCreateDecodesRulesAndRendersError(): void {
		$controller = $this->controller(['name' => 'NL', 'rules' => '{"op":"and"}']);
		$this->segments->expects($this->once())->method('createSegment')
			->with(['name' => 'NL', 'description' => '', 'entityType' => '', 'rules' => ['op' => 'and']], 'anna')
			->willReturn(['error' => 'Invalid rules']);

		$response = $controller->create();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Invalid rules'], $response->getData());
	}//end testCreateDecodesRulesAndRendersError()

	/**
	 * Preview decodes JSON-string rules.
	 *
	 * @return void
	 */
	public function testPreviewDecodesRules(): void {
		$controller = $this->controller(['entityType' => 'Client', 'rules' => '{"op":"or"}']);
		$this->segments->expects($this->once())->method('previewRulePayload')
			->with(['op' => 'or'], 'client')
			->willReturn(['count' => 3]);

		$this->assertSame(['count' => 3], $controller->preview()->getData());
	}//end testPreviewDecodesRules()
}//end class
