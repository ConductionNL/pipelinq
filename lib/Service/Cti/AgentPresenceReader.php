<?php

/**
 * Pipelinq AgentPresenceReader.
 *
 * Reads the presence row the telephony platform last reported for one agent.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Cti;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One agent's own `ctiAgentPresence` row.
 *
 * Those rows are written by the presence webhook, not by a user, so the read
 * runs as the background service account and the row's `user_id` is compared
 * again here: an agent only ever gets their own row.
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
 */
class AgentPresenceReader {
	use SerialisedToArray;

	/**
	 * Constructor.
	 *
	 * @param BackgroundServiceAccount $account The account the read runs as.
	 * @param LoggerInterface $logger Logger.
	 * @param IAppConfig $appConfig Reads which register and schema hold the presence rows.
	 * @param ContainerInterface $container Finds OpenRegister's object service at run time.
	 * @param IAppManager $appManager Tells whether OpenRegister is installed.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private BackgroundServiceAccount $account,
		private LoggerInterface $logger,
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private IAppManager $appManager,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The agent's presence row, or an empty array when there is none or it cannot be read.
	 *
	 * @param string $userId The agent's Nextcloud uid.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
	 */
	public function presenceOf(string $userId): array {
		$target = $this->presenceTarget();
		if ($target === null) {
			return [];
		}

		try {
			$rows = $this->readRows(target: $target, userId: $userId);
		} catch (\Throwable $e) {
			$this->logger->warning('DialLineReader: the agent presence could not be read', ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->ownRow(rows: $rows, userId: $userId);
	}//end presenceOf()

	/**
	 * Where presence rows live, or null while that is not set up or the
	 * background service account cannot be used.
	 *
	 * @return array{register: string, schema: string}|null
	 */
	private function presenceTarget(): array|null {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ctiAgentPresence_schema', '');
		if ($register === '' || $schema === '' || $this->account->status()['usable'] !== true) {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end presenceTarget()

	/**
	 * The agent's presence rows, read as the background service account.
	 *
	 * @param array{register: string, schema: string} $target Where presence rows live.
	 * @param string                                  $userId The agent's Nextcloud uid.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws \Throwable When the account or OpenRegister fails.
	 */
	private function readRows(array $target, string $userId): array {
		if ($this->appManager->isInstalled('openregister') === false) {
			throw new RuntimeException('OpenRegister is not installed.');
		}

		return $this->account->runAs(
			operation: fn (): array => (array)$this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->findAll(
				config: [
					'filters' => ['register' => $target['register'], 'schema' => $target['schema'], 'user_id' => $userId],
					'limit' => 1,
				],
				_rbac: true,
				_multitenancy: false,
			)
		);
	}//end readRows()

	/**
	 * The row that is this agent's own, or an empty array.
	 *
	 * @param array<int, mixed> $rows   The rows read.
	 * @param string            $userId The agent's Nextcloud uid.
	 *
	 * @return array<string, mixed>
	 */
	private function ownRow(array $rows, string $userId): array {
		foreach ($rows as $row) {
			$data = $this->toArray(value: $row);
			// Compared again: a store that ignored the filter must not hand an agent a colleague's extension.
			if (($data['user_id'] ?? null) === $userId) {
				return $data;
			}
		}

		return [];
	}//end ownRow()
}//end class
