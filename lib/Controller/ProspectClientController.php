<?php

/**
 * Pipelinq ProspectClientController.
 *
 * Adds one prospect as a client, for the declared prospects list's row action.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ContactSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProspectDiscoveryServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\ProspectClientForm;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * POST /api/prospects/{kvk}/client: the prospect with that KVK number, from the
 * current discovery results, becomes a client through the same contact-first
 * create as every other client. The discovery leaves existing clients out, so
 * the prospect drops off the list on its next read.
 *
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
 */
class ProspectClientController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request          The request.
	 * @param ProspectDiscoveryServiceInterface $discoveryService The discovery service.
	 * @param ContactSyncServiceInterface       $contactSync      The contact-first create.
	 * @param CrmPrivilegeCheck                 $privilege        The CRM privilege check.
	 * @param IL10N                             $l10n             The localization service.
	 */
	public function __construct(
		IRequest $request,
		private ProspectDiscoveryServiceInterface $discoveryService,
		private ContactSyncServiceInterface $contactSync,
		private CrmPrivilegeCheck $privilege,
		private IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Add the prospect with this KVK number as a client.
	 *
	 * @param string $kvk The prospect's KVK number.
	 *
	 * @return JSONResponse 201 with the created client, 404 for an unknown prospect, 400 for a refused form.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-prospect-to-client-conversion
	 */
	public function create(string $kvk): JSONResponse {
		// Prospects and clients are customer data. Admins bypass.
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		$prospect = $this->prospect(kvk: $kvk);
		if ($prospect === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return $this->createClient(prospect: $prospect);
	}//end create()

	/**
	 * Add the prospect as a client, a 201 with the client or a 400 for a refused form.
	 *
	 * @param array<string, mixed> $prospect The prospect.
	 *
	 * @return JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ProspectClientForm::fromProspect() is a pure mapping of one prospect to a form.
	 */
	private function createClient(array $prospect): JSONResponse {
		$form = ProspectClientForm::fromProspect(prospect: $prospect, unknownName: $this->l10n->t('Unknown company'));
		try {
			$created = $this->contactSync->createWithContact(objectType: 'client', form: $form);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['success' => true, 'object' => $created], Http::STATUS_CREATED);
	}//end createClient()

	/**
	 * The prospect with this KVK number in the current results, or null.
	 *
	 * @param string $kvk The KVK number.
	 *
	 * @return array<string, mixed>|null
	 */
	private function prospect(string $kvk): ?array {
		if (trim($kvk) === '') {
			return null;
		}

		$result = $this->discoveryService->discover(refresh: false, limit: 0);
		foreach ((array)($result['prospects'] ?? []) as $prospect) {
			if ((string)($prospect['kvkNumber'] ?? '') === $kvk) {
				return $prospect;
			}
		}

		return null;
	}//end prospect()
}//end class
