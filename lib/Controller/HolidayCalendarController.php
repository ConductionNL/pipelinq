<?php

/**
 * Pipelinq HolidayCalendarController.
 *
 * The coming holidays and own closing days for the admin page's
 * Feestdagenkalender.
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\HolidayListing;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads the Feestdagenkalender list; writes go through the settings endpoint.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */
class HolidayCalendarController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest       $request The request.
	 * @param HolidayListing $listing The coming days.
	 */
	public function __construct(
		IRequest $request,
		private readonly HolidayListing $listing,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The default calendar and the coming twelve months' days, from today.
	 *
	 * @return JSONResponse `calendar` and `days` (date, name, kind national|own).
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(data: $this->listing->upcoming(from: new DateTimeImmutable('today')));
	}//end index()
}//end class
