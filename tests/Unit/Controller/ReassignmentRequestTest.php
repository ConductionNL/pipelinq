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
		$request = $this->createMock(originalClassName: IRequest::class);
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
		$result = $this->subject(params: ['assignee' => 'bob', 'assigneeType' => 'group', 'assigneeUserId' => 'x'])->assignee();
		$this->assertSame(expected: ['bob', 'group'], actual: $result);
	}//end testExplicitAssigneeWins()

	/**
	 * The task form's user field names a user.
	 *
	 * @return void
	 */
	public function testFormUserField(): void {
		$this->assertSame(expected: ['alice', 'user'], actual: $this->subject(params: ['assigneeUserId' => 'alice'])->assignee());
	}//end testFormUserField()

	/**
	 * The task form's group field names a group.
	 *
	 * @return void
	 */
	public function testFormGroupField(): void {
		$this->assertSame(expected: ['sales', 'group'], actual: $this->subject(params: ['assigneeGroupId' => 'sales'])->assignee());
	}//end testFormGroupField()

	/**
	 * Nothing named gives an empty assignee and type.
	 *
	 * @return void
	 */
	public function testNothingNamed(): void {
		$this->assertSame(expected: ['', ''], actual: $this->subject(params: [])->assignee());
	}//end testNothingNamed()
}//end class
