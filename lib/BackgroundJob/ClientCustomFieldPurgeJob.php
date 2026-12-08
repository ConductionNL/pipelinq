<?php

/**
 * Pipelinq ClientCustomFieldPurgeJob.
 *
 * Empties a deleted custom client field on every client, as the
 * administrator who deleted it.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Queued once by ClientCustomFieldService::remove(). A failed run is logged
 * by Nextcloud's job runner; the service logs each client it could not clear.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
class ClientCustomFieldPurgeJob extends QueuedJob {
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                      $time        The time factory (parent contract).
	 * @param ClientCustomFieldServiceInterface $service     The fields service.
	 * @param IUserManager                      $userManager Finds the administrator.
	 * @param IUserSession                      $userSession Carries the administrator for OpenRegister's access check.
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function __construct(
		ITimeFactory $time,
		private ClientCustomFieldServiceInterface $service,
		private IUserManager $userManager,
		private IUserSession $userSession,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Empty the deleted field on every client, signed in as the administrator who deleted it.
	 *
	 * @param mixed $argument {key, userId}.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	protected function run(mixed $argument): void {
		$args = (array) $argument;
		$key = (string) ($args['key'] ?? '');
		$admin = $this->userManager->get((string) ($args['userId'] ?? ''));
		if ($key === '' || $admin === null) {
			return;
		}

		$this->userSession->setUser($admin);
		try {
			$this->service->purge(key: $key);
		} finally {
			$this->userSession->setUser(null);
		}
	}//end run()
}//end class
