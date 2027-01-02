<?php

/**
 * Unit tests for the HandoverNodeShell trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\Pipelinq\Flow\ConvertRequestToCaseNode;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the node-contract methods HandoverNodeShell gives the hand-over nodes,
 * through ConvertRequestToCaseNode, one of the nodes that uses it.
 */
class HandoverNodeShellTest extends TestCase {

	/**
	 * The URL generator the node builds its icon with.
	 *
	 * @var IURLGenerator&\PHPUnit\Framework\MockObject\Stub
	 */
	private $urls;

	/**
	 * The node under test.
	 *
	 * @var ConvertRequestToCaseNode
	 */
	private ConvertRequestToCaseNode $node;

	/**
	 * Build the node over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->urls = $this->createStub(IURLGenerator::class);
		$this->node = $this->nodeWith($this->urls);
	}//end setUp()

	/**
	 * The node over stubbed collaborators and the given URL generator.
	 *
	 * @param IURLGenerator $urls The URL generator.
	 *
	 * @return ConvertRequestToCaseNode
	 */
	private function nodeWith(IURLGenerator $urls): ConvertRequestToCaseNode {
		return new ConvertRequestToCaseNode(
			$this->createStub(SemanticHandover::class),
			$this->createStub(CrmPrivilegeCheck::class),
			$this->createStub(IL10N::class),
			$urls,
		);
	}//end nodeWith()

	/**
	 * The node id is the node's own type constant.
	 *
	 * @return void
	 */
	public function testIdIsTheNodeType(): void {
		$this->assertSame('pipelinq.convert-to-case', $this->node->getId());
	}//end testIdIsTheNodeType()

	/**
	 * The palette icon is the core external-link icon.
	 *
	 * @return void
	 */
	public function testIconIsTheCoreExternalIcon(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())
			->method('imagePath')
			->with('core', 'actions/external.svg')
			->willReturn('/core/img/actions/external.svg');

		$this->assertSame('/core/img/actions/external.svg', $this->nodeWith($urls)->getIcon());
	}//end testIconIsTheCoreExternalIcon()

	/**
	 * The node is offered in admin and personal flows and nowhere else.
	 *
	 * @return void
	 */
	public function testAvailableForAdminAndUserScopeOnly(): void {
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_USER));
		$this->assertFalse($this->node->isAvailableForScope(99));
	}//end testAvailableForAdminAndUserScopeOnly()

	/**
	 * The node takes no configuration, so any config is accepted without error.
	 *
	 * @return void
	 */
	public function testAnyConfigIsAccepted(): void {
		$this->node->validateConfig(['anything' => 'goes']);
		$this->addToAssertionCount(1);
	}//end testAnyConfigIsAccepted()
}//end class
