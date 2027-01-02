<?php

/**
 * Pipelinq ContactSyncSettingsController.
 *
 * The contacts section of the user settings: the user's write-back switch,
 * the sync status and a full run.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactSyncSettingsServiceInterface;
use OCA\Pipelinq\Middleware\CrmPrivileged;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The user's contacts sync settings.
 *
 * @spec openspec/specs/contacts-sync/spec.md
 */
class ContactSyncSettingsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request     The request.
	 * @param ContactSyncSettingsServiceInterface $settings    The settings and the run.
	 * @param IUserSession $userSession The session, for the acting user.
	 * @param IL10N                      $l10n        Translations.
	 */
	public function __construct(
		IRequest $request,
		private ContactSyncSettingsServiceInterface $settings,
		private IUserSession $userSession,
		private IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The signed-in user's contacts sync status.
	 *
	 * @return JSONResponse The status.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($uid === '') {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse($this->settings->status(userId: $uid));
	}//end show()

	/**
	 * Turn the signed-in user's write-back on or off.
	 *
	 * @return JSONResponse The status after the change.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	#[NoAdminRequired]
	public function update(): JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');
		if ($uid === '') {
			return new JSONResponse(['error' => $this->l10n->t('Authentication required')], Http::STATUS_UNAUTHORIZED);
		}

		$writeBack = $this->request->getParam('writeBack');
		if (is_bool($writeBack) === false) {
			return new JSONResponse(['error' => $this->l10n->t('writeBack must be true or false')], Http::STATUS_BAD_REQUEST);
		}

		$this->settings->saveWriteBack(userId: $uid, writeBack: $writeBack);

		return new JSONResponse($this->settings->status(userId: $uid));
	}//end update()

	/**
	 * Write every linked client and contact person back to Nextcloud Contacts now.
	 * Writing the CRM into addressbooks is a CRM capability, as the single-record write-back is.
	 *
	 * @return JSONResponse The run: when, how many cards, which failed.
	 *
	 * @spec openspec/specs/contacts-sync/spec.md
	 */
	#[NoAdminRequired]
	#[CrmPrivileged(shape: CrmPrivileged::SHAPE_TRANSLATED)]
	public function run(): JSONResponse {
		$uid = ($this->userSession->getUser()?->getUID() ?? '');

		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return new JSONResponse($this->settings->run(userId: $uid, now: $now));
	}//end run()
}//end class
