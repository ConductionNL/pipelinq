<?php

/**
 * Pipelinq ProspectController.
 *
 * Controller for prospect discovery API endpoints.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ProspectDiscoveryServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\ProspectLens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Controller for prospect discovery.
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-ideal-customer-profile-configuration
 */
class ProspectController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ProspectDiscoveryServiceInterface $discoveryService The discovery service.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param IL10N $l10n The localization service.
	 */
	public function __construct(
		IRequest $request,
		private ProspectDiscoveryServiceInterface $discoveryService,
		private CrmPrivilegeCheck $privilege,
		private IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Get prospect results based on configured ICP.
	 *
	 * @return JSONResponse The prospect results.
	 *
	 * @NoAdminRequired
	 * @spec            openspec/changes/reverse-2026-05-26-be-prospect/tasks.md#task-1
	 */
	public function index(): JSONResponse {
		// Prospects and leads are customer data. Admins bypass.
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		$refresh = $this->request->getParam(key: 'refresh', default: 'false') === 'true';
		// The top 10 by default (the dashboard widget); 0 returns every prospect.
		$limit = (string)$this->request->getParam(key: 'limit', default: '10');
		if (ctype_digit($limit) === false) {
			return new JSONResponse(['error' => 'invalid_limit'], Http::STATUS_BAD_REQUEST);
		}

		// A lens of the list (`good-fit`, `new`); empty keeps every prospect.
		$lens = (string)$this->request->getParam(key: 'lens', default: '');

		return $this->discover(query: ['refresh' => $refresh, 'limit' => (int)$limit, 'lens' => $lens]);
	}//end index()

	/**
	 * Run the discovery and answer with its results, a 400 for its own error or a 503 when it is down.
	 *
	 * @param array{refresh: bool, limit: int, lens: string} $query The cache bypass, how many prospects (0 for all), and the lens.
	 *
	 * @return JSONResponse The prospect results.
	 */
	private function discover(array $query): JSONResponse {
		try {
			// A lens looks at every prospect, so its count is not that of the first page only.
			$limit = $query['limit'];
			if ($query['lens'] !== '') {
				$limit = 0;
			}

			$result = $this->discoveryService->discover(refresh: $query['refresh'], limit: $limit);

			if (isset($result['error']) === true) {
				return new JSONResponse(data: $result, statusCode: 400);
			}

			if ($query['lens'] !== '') {
				$result = $this->throughLens(result: $result, query: $query);
			}

			return new JSONResponse(data: $result);
		} catch (\Exception $e) {
			return $this->unavailable();
		}//end try
	}//end discover()

	/**
	 * Narrow a full discovery result to a lens, count it, then cut it to the limit.
	 *
	 * @param array                                          $result The full discovery result, prospects sorted by score.
	 * @param array{refresh: bool, limit: int, lens: string} $query  The query: its lens, and its limit (0 returns all of them).
	 *
	 * @return array The result with `prospects`, `total` and `displayed` set for the lens.
	 */
	private function throughLens(array $result, array $query): array {
		$limit     = $query['limit'];
		$lensed    = new ProspectLens(lens: $query['lens'], now: new DateTimeImmutable());
		$prospects = $lensed->apply(prospects: (array)($result['prospects'] ?? []));

		$result['total'] = count($prospects);
		if ($limit > 0) {
			$prospects = array_slice(array: $prospects, offset: 0, length: $limit);
		}

		$result['prospects'] = $prospects;
		$result['displayed'] = count($prospects);

		return $result;
	}//end throughLens()

	/**
	 * The 503 answer for a discovery service that is down.
	 *
	 * @return JSONResponse The error and its translated message.
	 */
	private function unavailable(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'api_unavailable',
				'message' => $this->l10n->t('Prospect discovery service is currently unavailable.'),
			],
			statusCode: 503
		);
	}//end unavailable()
}//end class
