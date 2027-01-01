<?php

/**
 * Pipelinq ForecastTrendController.
 *
 * The one endpoint the forecast trend page reads: the weekly series, the
 * commit movements and last quarter's accuracy for the current quarter.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ForecastAccessInterface;
use OCA\Pipelinq\Service\Forecast\ForecastTrendService;
use OCA\Pipelinq\Service\ForecastSnapshotQuery;
use OCA\Pipelinq\Util\ReadsTypedRequestParameters;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Forecast trend REST API controller.
 *
 * Thin: checks the same read scope as the snapshots endpoint, at the level asked for
 * and at the rep level the accuracy rows come from, then delegates to the trend service.
 *
 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
 */
class ForecastTrendController extends Controller {
	use ReadsTypedRequestParameters;

	/**
	 * The request parameters.
	 */
	private const PARAMETERS = [
		'level'   => ['string', 'rep'],
		'ownerId' => ['?string', null],
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request The request
	 * @param ForecastAccessInterface $access  The acting user and their forecast scope
	 * @param ForecastTrendService    $trend   The trend answer
	 */
	public function __construct(
		IRequest $request,
		private ForecastAccessInterface $access,
		private ForecastTrendService $trend,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The trend of the current quarter at a level, for one seller when `ownerId` is given.
	 *
	 * @return JSONResponse The periodId, series, movements and accuracy, or an error
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-forecast-trend/specs/forecasting/spec.md
	 */
	#[NoAdminRequired]
	public function trend(): JSONResponse {
		$values = $this->typedRequestParameters(spec: self::PARAMETERS);
		if ($values === null) {
			return new JSONResponse(['error' => 'The level and owner must be text.'], Http::STATUS_BAD_REQUEST);
		}

		$uid = $this->access->actingUserId();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Unauthenticated.'], Http::STATUS_UNAUTHORIZED);
		}

		$period = $this->trend->currentPeriodId();
		foreach ([$values['level'], 'rep'] as $level) {
			$asked = ['periodId' => $period, 'level' => $level, 'ownerId' => $values['ownerId'], 'format' => 'json', 'limit' => 1, 'offset' => 0];
			$query = new ForecastSnapshotQuery(values: $asked);
			if ($query->isComplete() === false) {
				return new JSONResponse(['error' => 'A known level is required.'], Http::STATUS_BAD_REQUEST);
			}

			if ($this->access->mayRead(uid: $uid, query: $query) === false) {
				return new JSONResponse(['error' => 'You may not read forecasts at this scope.'], Http::STATUS_FORBIDDEN);
			}
		}

		return new JSONResponse($this->trend->trend(level: $values['level'], ownerId: $values['ownerId']));
	}//end trend()
}//end class
