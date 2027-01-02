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
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversalInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;
use OCA\Pipelinq\Controller\BulkChangesController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\BulkJob\BulkChanges;
use OCA\Pipelinq\Service\BulkJob\BulkJobRows;
use OCA\Pipelinq\Service\BulkJob\BulkScope;
use OCA\Pipelinq\Service\BulkJob\BulkScopeResolver;
use OCA\Pipelinq\Service\BulkJob\UndoRequest;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
#[CoversClass(BulkChangesController::class)]
#[UsesClass(BulkChanges::class)]
#[UsesClass(BulkJobRows::class)]
#[UsesClass(BulkScope::class)]
#[UsesClass(BulkScopeResolver::class)]
#[UsesClass(RegisterResolverService::class)]
#[UsesClass(UndoRequest::class)]
class BulkChangesControllerTest extends TestCase {
	private BulkJobMapperInterface&MockObject $jobs;

	private CrmPrivilegeCheck&MockObject $privilege;

	private BulkJobReversalInterface&MockObject $reversal;

	private BulkJobServiceInterface&MockObject $service;

	private IRequest&MockObject $request;

	private BulkChangesController $controller;

	protected function setUp(): void {
		$this->jobs      = $this->createMock(BulkJobMapperInterface::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
		$this->reversal  = $this->createMock(BulkJobReversalInterface::class);
		$this->service   = $this->createMock(BulkJobServiceInterface::class);
		$this->request   = $this->createMock(IRequest::class);
		$appConfig       = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => '3', 'client_schema' => '11', 'contact_schema' => '12'][$key] ?? $default
		);

		$this->controller = new BulkChangesController(
			new BulkChanges($this->jobs, new BulkJobRows(), $this->reversal, $this->service, new BulkScopeResolver($appConfig)),
			$this->createMock(IL10N::class),
			$this->privilege,
			$this->request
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
		$mine->method('jsonSerialize')->willReturn(['id' => 7, 'startedBy' => 'alice', 'registerId' => 3, 'schemaId' => 11, 'state' => 'completed', 'created' => '2026-11-13T09:00:00+00:00', 'total' => 2]);
		$other = $this->createMock(BulkJob::class);
		$other->method('jsonSerialize')->willReturn(['id' => 8, 'startedBy' => 'alice', 'registerId' => 3, 'schemaId' => 99, 'state' => 'completed', 'created' => '2026-11-13T10:00:00+00:00']);

		$this->jobs->expects($this->once())->method('findJobsOf')->with('alice')->willReturn([$mine, $other]);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([7], array_column($response->getData()['results'], 'id'));
	}

	private function ownJob(array $extra = []): BulkJob&MockObject {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('alice');
		$job = $this->createMock(BulkJob::class);
		$job->method('jsonSerialize')->willReturn(
			array_merge(
				[
					'startedBy'       => 'alice',
					'id'              => 7,
					'registerId'      => 3,
					'schemaId'        => 11,
					'state'           => 'completed',
					'created'         => '2026-11-13T09:00:00+00:00',
					'parameters'      => ['properties' => ['industry' => 'Energy']],
					'counts'          => ['applied' => 4],
					'reversible'      => true,
					'reversibleUntil' => '2999-01-01T00:00:00+00:00',
				],
				$extra
			)
		);
		$this->jobs->method('find')->willReturnMap([[7, $job]]);

		return $job;
	}

	public function testPreviewSaysWhatTheUndoWouldChange(): void {
		$this->ownJob();

		$response = $this->controller->undoPreview(7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(4, $response->getData()['records']);
		$this->assertSame('industry', $response->getData()['fields']);
	}

	public function testPreviewOfAnotherUsersJobIsNotFound(): void {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('bob');
		$job = $this->createMock(BulkJob::class);
		$job->method('jsonSerialize')->willReturn(['startedBy' => 'alice']);
		$this->jobs->method('find')->willReturn($job);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->undoPreview(7)->getStatus());
	}

	public function testPreviewPastTheWindowIsAConflict(): void {
		$this->ownJob(['reversibleUntil' => '2020-01-01T00:00:00+00:00']);

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->undoPreview(7)->getStatus());
	}

	public function testUndoReversesThenCommitsWithTheReason(): void {
		$this->ownJob();
		$this->request->method('getParam')->willReturnMap([['reason', null, 'Wrong industry']]);
		$reversal  = $this->createMock(BulkJob::class);
		$committed = $this->createMock(BulkJob::class);
		$committed->method('jsonSerialize')->willReturn(['id' => 8]);
		$this->reversal->expects($this->once())->method('reverse')->willReturn($reversal);
		$this->service->expects($this->once())->method('commit')->with($reversal, 'Wrong industry')->willReturn($committed);

		$response = $this->controller->undo(7);

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertSame(8, $response->getData()['id']);
	}

	public function testUndoOfAJobPastItsWindowCommitsNothing(): void {
		$this->ownJob(['reversibleUntil' => '2020-01-01T00:00:00+00:00']);
		$this->reversal->expects($this->never())->method('reverse');

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller->undo(7)->getStatus());
	}

	public function testUndoRefusedByOpenRegisterIsUnprocessable(): void {
		$this->ownJob();
		$this->reversal->method('reverse')->willThrowException(new BulkJobRefusedException('no'));

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller->undo(7)->getStatus());
	}
}
