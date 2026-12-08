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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queued once by ClientCustomFieldService::remove().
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
	 * @param LoggerInterface                   $logger      The logger.
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function __construct(
		ITimeFactory $time,
		private ClientCustomFieldServiceInterface $service,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Clear the field as the administrator who deleted it.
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
		$user = $this->userManager->get((string) ($args['userId'] ?? ''));
		if ($key === '' || $user === null) {
			$this->logger->warning('ClientCustomFieldPurgeJob: no field or the administrator no longer exists; nothing cleared');
			return;
		}

		$this->userSession->setUser($user);
		try {
			$count = $this->service->purge(key: $key);
			$this->logger->info('ClientCustomFieldPurgeJob: clients cleared', ['key' => $key, 'count' => $count]);
		} catch (Throwable $e) {
			$this->logger->warning('ClientCustomFieldPurgeJob: clearing failed', ['exception' => $e->getMessage()]);
		} finally {
			$this->userSession->setUser(null);
		}
	}//end run()
}//end class
