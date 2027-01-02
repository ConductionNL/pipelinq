<?php

/**
 * Pipelinq SystemAccountObjectStore.
 *
 * The register-scoped object access of ListObjectStore, but every call runs
 * as pipelinq's system account (SystemServiceAccount::runAsSystem) with
 * OpenRegister's access checks on. The public intakes use it: a landing-page
 * or web-form submission has no signed-in user, and the contact, client and
 * lead it writes are judged against the grants the register gives
 * `user:pipelinq-system` (99-zzz-register-access.json) instead of skipping
 * the checks with `_rbac: false`.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemObjectStoreInterface;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Register-scoped object access as the system account, access checks on.
 *
 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
 */
class SystemAccountObjectStore extends ListObjectStore implements SystemObjectStoreInterface {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface   $container DI container (lazy ObjectService resolve).
	 * @param IAppConfig           $appConfig Pipelinq app config.
	 * @param LoggerInterface      $logger    Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param SystemAccountRunnerInterface $account   The account every call runs as.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
	 */
	public function __construct(
		ContainerInterface $container,
		IAppConfig $appConfig,
		LoggerInterface $logger,
		RegisterResolverServiceInterface $registerResolver,
		private readonly SystemAccountRunnerInterface $account,
	) {
		parent::__construct(container: $container, appConfig: $appConfig, logger: $logger, registerResolver: $registerResolver);
	}//end __construct()

	/**
	 * Access checks stay on: the system account's grants decide.
	 *
	 * @return bool Always true.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
	 */
	#[Override]
	protected function rbac(): bool {
		return true;
	}//end rbac()

	/**
	 * Run the call as the system account, restoring the previous user afterwards.
	 *
	 * @param callable $call The OpenRegister call.
	 *
	 * @return mixed What the call returns.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-2.7
	 */
	#[Override]
	protected function guarded(callable $call): mixed {
		return $this->account->runAsSystem(operation: $call);
	}//end guarded()
}//end class
