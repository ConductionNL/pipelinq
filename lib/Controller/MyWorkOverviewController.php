<?php

/**
 * Pipelinq MyWorkOverviewController.
 *
 * GET /api/my-work/overview: the team scopes, the upcoming meetings and the
 * recent activity of My work in one answer, so the page's widgets that read
 * them share one request instead of sending three.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the three small My work reads together, each as its own controller does.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-personal-workload-view-mvp
 */
class MyWorkOverviewController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request    The request.
	 * @param MyWorkTeamController    $team       The scopes and members read.
	 * @param MyWorkMeetingsController $meetings  The upcoming meetings read.
	 * @param MyWorkActivityController $activity  The recent activity read.
	 */
	public function __construct(
		IRequest $request,
		private readonly MyWorkTeamController $team,
		private readonly MyWorkMeetingsController $meetings,
		private readonly MyWorkActivityController $activity,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The three reads under `team`, `meetings` and `recentActivity`.
	 *
	 * A signed-out user gets 401 and a failed team read 500, as the separate
	 * routes answer.
	 *
	 * @return JSONResponse The combined answer.
	 *
	* @spec openspec/specs/my-work/spec.md#requirement-personal-workload-view-mvp
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		$team = $this->team->show();
		if ($team->getStatus() !== Http::STATUS_OK) {
			return $team;
		}

		$meetings = $this->meetings->upcoming();
		if ($meetings->getStatus() !== Http::STATUS_OK) {
			return $meetings;
		}

		$activity = $this->activity->index();
		if ($activity->getStatus() !== Http::STATUS_OK) {
			return $activity;
		}

		return new JSONResponse(
			[
				'team'           => $team->getData(),
				'meetings'       => $meetings->getData(),
				'recentActivity' => $activity->getData(),
			]
		);
	}//end show()
}//end class
