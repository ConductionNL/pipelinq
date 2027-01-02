<?php

/**
 * Pipelinq SearchConsoleController.
 *
 * Read side of the Search Console import: the top queries over a window
 * plus the connection status the settings page and the Search queries
 * page show. The service account key itself is never part of any
 * response; only its email address is, because that is what the admin
 * has to add on the property.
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
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\Contracts\SearchConsoleImportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SearchQueryReportServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * SearchConsoleController: `GET /api/marketing/search-queries`.
 *
 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */
class SearchConsoleController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request.
	 * @param SearchQueryReportServiceInterface $report The aggregation.
	 * @param SearchConsoleImportServiceInterface $importer Connection status.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly SearchQueryReportServiceInterface $report,
		private readonly SearchConsoleImportServiceInterface $importer,
		private readonly CrmPrivilegeCheck $privilege,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Top queries by clicks over a window, with the connection status.
	 *
	 * Authentication is not authorization: search demand is marketing
	 * data, a CRM capability, so the same privilege check as the blast
	 * endpoints applies. Admins bypass via the policy.
	 *
	 * The query holds `from` and `to` (the window, `YYYY-MM-DD`), `limit` (rows to return, 50 by
	 * default) and `property` (restrict to one property).
	 *
	 * @return JSONResponse `{from, to, rows[], totalQueries, configured, properties[], serviceAccountEmail, lastImportAt}`.
	 *
	 * @spec openspec/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$result = $this->report->topQueries(
			from: $this->queryValue(key: 'from'),
			to: $this->queryValue(key: 'to'),
			limit: (int)$this->request->getParam('limit', 50),
			property: $this->queryValue(key: 'property')
		);

		return new JSONResponse($this->withImportState(result: $result));
	}//end index()

	/**
	 * A query value, or null when the query leaves it out.
	 *
	 * @param string $key The query key.
	 *
	 * @return string|null The value.
	 */
	private function queryValue(string $key): ?string {
		$value = $this->request->getParam($key);

		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end queryValue()

	/**
	 * The report with the importer's configuration and last import added.
	 *
	 * @param array<string, mixed> $result The top-queries report.
	 *
	 * @return array<string, mixed> The report with configured, properties, serviceAccountEmail and lastImportAt.
	 */
	private function withImportState(array $result): array {
		$result['configured'] = ($this->importer->hasKey() === true && $this->importer->properties() !== []);
		$result['properties'] = $this->importer->properties();
		$result['serviceAccountEmail'] = $this->importer->serviceAccountEmail();
		$result['lastImportAt'] = $this->importer->lastImportAt();

		return $result;
	}//end withImportState()
}//end class
