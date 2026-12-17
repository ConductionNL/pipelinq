<?php

/**
 * Tests for ReassignmentRequest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ReassignmentRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/callback-management/spec.md#requirement-task-reassignment
 */
#[CoversClass(ReassignmentRequest::class)]
class ReassignmentRequestTest extends TestCase
{
	/**
	 * Build a request that answers getParam from a map.
	 *
	 * @param array<string, string> $params The request parameters.
	 *
	 * @return ReassignmentRequest The subject.
	 */
	private function subject(array $params): ReassignmentRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new ReassignmentRequest(request: $request);
	}//end subject()

	/**
	 * The explicit assignee and type win.
	 *
	 * @return void
	 */
	public function testExplicitAssigneeWins(): void {
		$result = $this->subject(['assignee' => 'bob', 'assigneeType' => 'group', 'assigneeUserId' => 'x'])->assignee();
		$this->assertSame(['bob', 'group'], $result);
	}//end testExplicitAssigneeWins()

	/**
	 * The task form's user field names a user.
	 *
	 * @return void
	 */
	public function testFormUserField(): void {
		$this->assertSame(['alice', 'user'], $this->subject(['assigneeUserId' => 'alice'])->assignee());
	}//end testFormUserField()

	/**
	 * The task form's group field names a group.
	 *
	 * @return void
	 */
	public function testFormGroupField(): void {
		$this->assertSame(['sales', 'group'], $this->subject(['assigneeGroupId' => 'sales'])->assignee());
	}//end testFormGroupField()

	/**
	 * Nothing named gives an empty assignee and type.
	 *
	 * @return void
	 */
	public function testNothingNamed(): void {
		$this->assertSame(['', ''], $this->subject([])->assignee());
	}//end testNothingNamed()
}//end class
