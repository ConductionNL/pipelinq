<?php

/**
 * Unit tests for BulkChangesController.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\Pipelinq\Controller\BulkChangesController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\BulkJob\BulkJobRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
#[CoversClass(BulkChangesController::class)]
class BulkChangesControllerTest extends TestCase {
	private BulkJobMapperInterface&MockObject $jobs;

	private CrmPrivilegeCheck&MockObject $privilege;

	private BulkChangesController $controller;

	protected function setUp(): void {
		$this->jobs      = $this->createMock(BulkJobMapperInterface::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
		$appConfig       = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => '3', 'client_schema' => '11', 'contact_schema' => '12'][$key] ?? $default
		);

		$this->controller = new BulkChangesController(
			$this->createMock(IRequest::class),
			$this->jobs,
			new BulkJobRows(),
			$this->privilege,
			$appConfig,
			$this->createMock(IL10N::class)
		);
	}

	public function testRefusesACallerWithoutTheCrmPrivilege(): void {
		$refusal = new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		$this->privilege->method('translatedRefusal')->willReturn($refusal);
		$this->jobs->expects($this->never())->method('findJobsOf');

		$this->assertSame($refusal, $this->controller->index());
	}

	public function testListsOnlyTheCallersClientAndContactJobs(): void {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('alice');

		$mine  = $this->createMock(BulkJob::class);
		$mine->method('jsonSerialize')->willReturn(['id' => 7, 'registerId' => 3, 'schemaId' => 11, 'state' => 'completed', 'created' => '2026-11-13T09:00:00+00:00', 'total' => 2]);
		$other = $this->createMock(BulkJob::class);
		$other->method('jsonSerialize')->willReturn(['id' => 8, 'registerId' => 3, 'schemaId' => 99, 'state' => 'completed', 'created' => '2026-11-13T10:00:00+00:00']);

		$this->jobs->expects($this->once())->method('findJobsOf')->with('alice')->willReturn([$mine, $other]);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([7], array_column($response->getData()['results'], 'id'));
	}
}
