<?php

/**
 * Pipelinq TierDowngradeJob.
 *
 * Daily job that processes scheduled tier downgrades. Iterates accounts whose
 * tierValidUntil has passed, re-evaluates the tier via TierService, and applies
 * a downgrade when warranted (also emits the tier-changed event for notifications).
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\LoyaltyAccountServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TierServiceInterface;
use OCA\Pipelinq\Util\SerialisedPayload;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;

/**
 * Daily scheduled tier downgrade processor (loyalty-program REQ-LOY-003).
 *
 * @spec exclude loyalty has no spec at all; the change that specified it was archived
 *   and nothing inherited it
 */
class TierDowngradeJob extends TimedJob {
	use SerialisedPayload;

	private const DEFAULT_INTERVAL = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The time factory.
	 * @param IAppConfig $appConfig The app configuration.
	 * @param ContainerInterface $container The DI container.
	 * @param LoyaltyAccountServiceInterface $loyaltyService The account service.
	 * @param TierServiceInterface $tierService The tier service.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		ITimeFactory $time,
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private LoyaltyAccountServiceInterface $loyaltyService,
		private TierServiceInterface $tierService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);
		$this->setInterval(
			seconds: $this->appConfig->getValueInt(
				AppIdentity::APP_ID,
				'loyalty.tier_downgrade.poll_interval_seconds',
				self::DEFAULT_INTERVAL
			)
		);
	}//end __construct()

	/**
	 * Run the downgrade processor.
	 *
	 * @param mixed $argument Cron argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-003
	 */
	protected function run($argument): void {
		$programmes = $this->getActiveProgrammes();
		$now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c');

		foreach ($programmes as $programme) {
			$programmeId = $this->extractUuid(object: $programme);
			if ($programmeId === null) {
				continue;
			}

			$this->downgradeProgramme(programmeId: $programmeId, now: $now);
		}
	}//end run()

	/**
	 * Re-evaluate the tier of every programme account whose tier validity has passed.
	 *
	 * @param string $programmeId The programme uuid.
	 * @param string $now The current time (ISO 8601).
	 *
	 * @return void
	 */
	private function downgradeProgramme(string $programmeId, string $now): void {
		$accounts = $this->loyaltyService->listAccountsForProgramme(
			programmeId: $programmeId,
			limit: 10000
		);

		foreach ($accounts as $account) {
			$accountId = (string)$this->extractUuid(object: $account);
			$tierValidTo = (string)($account['tierValidTo'] ?? '');
			if ($accountId === '' || $tierValidTo === '' || $tierValidTo > $now) {
				continue;
			}

			$this->downgradeAccount(accountId: $accountId);
		}
	}//end downgradeProgramme()

	/**
	 * Update one account's tier; a failure is logged.
	 *
	 * @param string $accountId The account uuid.
	 *
	 * @return void
	 */
	private function downgradeAccount(string $accountId): void {
		try {
			$this->tierService->updateTierIfNeeded(accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: tier downgrade processing failed for account',
				['accountId' => $accountId, 'exception' => $e->getMessage()]
			);
		}
	}//end downgradeAccount()

	/**
	 * Get active programmes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function getActiveProgrammes(): array {
		$result = [];
		$programmes = new ActiveLoyaltyProgrammes(
			appConfig: $this->appConfig,
			container: $this->container,
			registerResolver: $this->registerResolver
		);
		foreach ($programmes->rows() as $row) {
			$arr = $this->serialisedPayload(value: $row);
			if ($arr !== null) {
				$result[] = $arr;
			}
		}

		return $result;
	}//end getActiveProgrammes()

	/**
	 * Extract UUID from an OR entity array.
	 *
	 * @param array<string, mixed> $object The OR entity.
	 *
	 * @return ?string
	 */
	private function extractUuid(array $object): ?string {
		$self = $object['@self'] ?? [];
		if (is_array($self) === true && isset($self['id']) === true) {
			return (string)$self['id'];
		}

		return $object['accountId'] ?? $object['programmeId'] ?? $object['uuid'] ?? $object['id'] ?? null;
	}//end extractUuid()
}//end class
