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

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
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
	 * @var IURLGenerator&\PHPUnit\Framework\MockObject\MockObject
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
		$this->urls = $this->createMock(IURLGenerator::class);
		$this->node = new ConvertRequestToCaseNode(
			$this->createMock(SemanticHandover::class),
			$this->createMock(CrmPrivilegeCheck::class),
			$this->createMock(IL10N::class),
			$this->urls,
		);
	}//end setUp()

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
		$this->urls->expects($this->once())
			->method('imagePath')
			->with('core', 'actions/external.svg')
			->willReturn('/core/img/actions/external.svg');

		$this->assertSame('/core/img/actions/external.svg', $this->node->getIcon());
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

	/**
	 * Every item is converted in order and the converted items are returned in the same order.
	 *
	 * @return void
	 */
	public function testConvertEachReturnsTheConvertedItemsInOrder(): void {
		$call   = new FlowNodeCall(items: ['a', 'b', 'c']);
		$method = new \ReflectionMethod(ConvertRequestToCaseNode::class, 'convertEach');

		$out = $method->invoke($this->node, $call, fn (mixed $item): array => ['item' => $item.'!']);

		$this->assertSame([['item' => 'a!'], ['item' => 'b!'], ['item' => 'c!']], $out);
	}//end testConvertEachReturnsTheConvertedItemsInOrder()

	/**
	 * A call without items converts nothing and returns an empty list.
	 *
	 * @return void
	 */
	public function testConvertEachWithoutItemsReturnsNothing(): void {
		$method = new \ReflectionMethod(ConvertRequestToCaseNode::class, 'convertEach');

		$this->assertSame([], $method->invoke($this->node, new FlowNodeCall(items: []), fn (mixed $item): array => [$item]));
	}//end testConvertEachWithoutItemsReturnsNothing()
}//end class
