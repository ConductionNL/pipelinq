<?php

/**
 * Pipelinq AdministratorSetupStatus.
 *
 * The setup status document for a signed-in administrator, read only when asked.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Controller\SetupController;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Answers what `GET /api/setup/status` would answer a full administrator, so
 * the page can carry it. The session, the group manager and the setup
 * controller are resolved from the container only when the answer is read.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
final class AdministratorSetupStatus {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the session, the group manager and the setup controller on read.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The status document for the signed-in user when that user is a full administrator.
	 *
	 * Anyone else, a delegated admin included, gets null and is left to ask the
	 * endpoint, which decides. A failed read is null too, so a page never fails on it.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function forSignedInAdministrator(): ?array {
		try {
			$user = $this->container->get(IUserSession::class)->getUser();
			if ($user === null || $this->container->get(IGroupManager::class)->isAdmin($user->getUID()) !== true) {
				return null;
			}

			$response = $this->container->get(SetupController::class)->status();
		} catch (Throwable $e) {
			return null;
		}

		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end forSignedInAdministrator()
}//end class
