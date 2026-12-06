<?php

/**
 * Pipelinq ProspectAbroadController.
 *
 * Looks a company abroad up in its country's company register.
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
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CompanyAbroadSearchInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\CompanyAbroadSearch;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * `GET /api/prospects/abroad`: the Prospects page's "Look up a company abroad".
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
class ProspectAbroadController extends Controller {
	/**
	 * The longest name a search takes.
	 */
	private const MAX_NAME = 120;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param CompanyAbroadSearchInterface $search Searches a country's company register.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(
		IRequest $request,
		private CompanyAbroadSearchInterface $search,
		private CrmPrivilegeCheck $privilege,
		private IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The companies in one country's register whose name matches.
	 *
	 * @param string $name The company name (`?name=`).
	 * @param string $country The ISO 3166-1 alpha-2 country (`?country=`), one the register search covers.
	 *
	 * @return JSONResponse `{results: [...]}`, or 400 with `message` for a missing name or a country it does not cover.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	#[NoAdminRequired]
	public function search(string $name = '', string $country = ''): JSONResponse {
		// Prospects are customer data, as the prospect list is.
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		$name = trim($name);
		if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
			return new JSONResponse(['message' => $this->l10n->t('Type the name of the company.')], Http::STATUS_BAD_REQUEST);
		}

		$country = strtoupper(trim($country));
		if (in_array($country, CompanyAbroadSearch::COUNTRIES, true) === false) {
			return new JSONResponse(['message' => $this->l10n->t('Choose the country of the company.')], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['results' => $this->search->search(name: $name, country: $country)]);
	}//end search()
}//end class
