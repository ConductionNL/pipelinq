<?php

/**
 * Unit tests for MyWorkOverviewController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\MyWorkActivityController;
use OCA\Pipelinq\Controller\MyWorkMeetingsController;
use OCA\Pipelinq\Controller\MyWorkOverviewController;
use OCA\Pipelinq\Controller\MyWorkTeamController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * GET /api/my-work/overview: the three reads in one answer, or the first refusal.
 */
#[CoversClass(MyWorkOverviewController::class)]
class MyWorkOverviewControllerTest extends TestCase {

	/**
	 * A controller over the three reads, each answering the given response.
	 *
	 * @param JSONResponse $team     What the team read answers.
	 * @param JSONResponse $meetings What the meetings read answers.
	 * @param JSONResponse $activity What the activity read answers.
	 *
	 * @return MyWorkOverviewController The controller.
	 */
	private function controller(JSONResponse $team, JSONResponse $meetings, JSONResponse $activity): MyWorkOverviewController {
		$teamRead = $this->createMock(originalClassName: MyWorkTeamController::class);
		$teamRead->method('show')->willReturn($team);
		$meetingsRead = $this->createMock(originalClassName: MyWorkMeetingsController::class);
		$meetingsRead->method('upcoming')->willReturn($meetings);
		$activityRead = $this->createMock(originalClassName: MyWorkActivityController::class);
		$activityRead->method('index')->willReturn($activity);

		return new MyWorkOverviewController(
			request: $this->createMock(originalClassName: IRequest::class),
			team: $teamRead,
			meetings: $meetingsRead,
			activity: $activityRead,
		);
	}//end controller()

	/**
	 * Each read comes back under its own key.
	 *
	 * @return void
	 */
	public function testTheThreeReadsShareOneAnswer(): void {
		$team     = ['scopes' => [['value' => 'mine', 'label' => 'My items']], 'members' => []];
		$meetings = ['items' => [['title' => 'Intake']]];
		$activity = ['items' => [['id' => 'a1']]];

		$response = $this->controller(
			team: new JSONResponse($team),
			meetings: new JSONResponse($meetings),
			activity: new JSONResponse($activity),
		)->show();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['team' => $team, 'meetings' => $meetings, 'recentActivity' => $activity],
			actual: $response->getData(),
		);
	}//end testTheThreeReadsShareOneAnswer()

	/**
	 * A signed-out user gets the refusal of the first read, not a partial answer.
	 *
	 * @return void
	 */
	public function testASignedOutUserIsRefused(): void {
		$refused = new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		$empty   = new JSONResponse(['items' => []]);

		$response = $this->controller(team: $refused, meetings: $empty, activity: $empty)->show();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Unauthorized'], actual: $response->getData());
	}//end testASignedOutUserIsRefused()

	/**
	 * A failed team read fails the overview with the team's own error.
	 *
	 * @return void
	 */
	public function testAFailedTeamReadFailsTheOverview(): void {
		$failed = new JSONResponse(['message' => 'Team unavailable'], Http::STATUS_INTERNAL_SERVER_ERROR);
		$empty  = new JSONResponse(['items' => []]);

		$response = $this->controller(team: $failed, meetings: $empty, activity: $empty)->show();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
	}//end testAFailedTeamReadFailsTheOverview()
}//end class
