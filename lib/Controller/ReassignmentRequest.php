<?php

/**
 * Pipelinq ReassignmentRequest.
 *
 * Reads the assignee a task-reassign request names.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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

namespace OCA\Pipelinq\Controller;

use OCP\IRequest;

/**
 * The assignee of a reassign request, in either of the two shapes callers send.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-task-reassignment
 */
class ReassignmentRequest
{
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request to read.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The assignee a reassign request names: `assignee` + `assigneeType`, or the
	 * task page's form, which sends the task field it fills (`assigneeUserId`
	 * for a colleague, `assigneeGroupId` for a group).
	 *
	 * @return array{0: mixed, 1: mixed} The assignee and its type.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-reassignment
	 */
	public function assignee(): array {
		$assignee = $this->request->getParam('assignee', '');
		if (empty($assignee) === false) {
			return [$assignee, $this->request->getParam('assigneeType', '')];
		}

		foreach (['assigneeUserId' => 'user', 'assigneeGroupId' => 'group'] as $param => $type) {
			$value = $this->request->getParam($param, '');
			if (empty($value) === false) {
				return [$value, $type];
			}
		}

		return ['', ''];
	}//end assignee()
}//end class
