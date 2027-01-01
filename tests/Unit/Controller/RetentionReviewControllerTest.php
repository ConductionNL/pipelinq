<?php

/**
 * Unit tests for RetentionReviewController.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\Pipelinq\Controller\RetentionReviewController;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Retention\RetentionLists;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */
#[CoversClass(RetentionReviewController::class)]
#[UsesClass(RetentionLists::class)]
class RetentionReviewControllerTest extends TestCase {
	private DestructionListRepositoryInterface&MockObject $lists;

	private IGroupManager&MockObject $groups;

	private CrmPrivilegeCheck&MockObject $privilege;

	private RetentionReviewController $controller;

	protected function setUp(): void {
		$this->lists     = $this->createMock(DestructionListRepositoryInterface::class);
		$this->groups    = $this->createMock(IGroupManager::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
		$service         = new RetentionLists($this->lists, $this->createMock(DestructionReviewServiceInterface::class), $this->createMock(ObjectServiceInterface::class), $this->createMock(IAppConfig::class), $this->createMock(RegisterResolverServiceInterface::class));

		$this->controller = new RetentionReviewController($service, $this->groups, $this->createMock(IL10N::class), $this->privilege, $this->createMock(IRequest::class));
	}

	public function testRefusesACallerWithoutTheCrmPrivilege(): void {
		$refusal = new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN);
		$this->privilege->method('translatedRefusal')->willReturn($refusal);
		$this->lists->expects($this->never())->method('findLists');

		$this->assertSame($refusal, $this->controller->index());
	}

	public function testRefusesACallerWhoIsNotAnArchivist(): void {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('alice');
		$this->groups->method('isInGroup')->willReturn(false);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->lists->expects($this->never())->method('findLists');

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testAnUnconfiguredInstanceAnswersAnEmptyListFlaggedAsUnconfigured(): void {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('alice');
		$this->groups->method('isInGroup')->willReturn(true);
		$this->lists->method('isConfigured')->willReturn(false);

		$response = $this->controller->index();

		$this->assertSame(['results' => [], 'configured' => false], $response->getData());
	}

	public function testAnArchivistGetsTheRows(): void {
		$this->privilege->method('translatedRefusal')->willReturn(null);
		$this->privilege->method('actingUserId')->willReturn('alice');
		$this->groups->method('isInGroup')->willReturn(true);
		$this->lists->method('isConfigured')->willReturn(true);
		$this->lists->method('findLists')->willReturn([]);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => [], 'configured' => true], $response->getData());
	}
}
