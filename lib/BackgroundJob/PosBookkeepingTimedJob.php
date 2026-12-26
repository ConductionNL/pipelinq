<?php

/**
 * Pipelinq PosBookkeepingTimedJob.
 *
 * The timed-job shell the POS end-of-day bookkeeping jobs share.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Kernel\Contracts\PosBookkeepingServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;

/**
 * A timed job that polls every `INTERVAL` seconds and reads the rows of one configured schema.
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-001
 */
abstract class PosBookkeepingTimedJob extends TimedJob {
	/**
	 * Polling interval in seconds; each job sets its own.
	 *
	 * @var int
	 */
	protected const INTERVAL = 3600;

	/**
	 * Constructor; the interval is the subclass's `INTERVAL` constant (seconds).
	 *
	 * @param ITimeFactory                   $time          The time factory.
	 * @param IAppConfig                     $appConfig     The app config.
	 * @param PosBookkeepingServiceInterface $service       The bookkeeping service.
	 * @param ObjectService                  $objectService OpenRegister's object service.
	 * @param LoggerInterface                $logger        The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		ITimeFactory $time,
		protected IAppConfig $appConfig,
		protected PosBookkeepingServiceInterface $service,
		protected ObjectService $objectService,
		protected LoggerInterface $logger,
		protected RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: static::INTERVAL);
	}//end __construct()

	/**
	 * Every row of a configured schema, or [] when they cannot be read (logged).
	 *
	 * @param string $schemaKey The app-config key of the schema.
	 * @param string $failure   The log line when reading fails.
	 *
	 * @return iterable<mixed> The rows.
	 *
	 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#REQ-PBTS-001
	 */
	protected function schemaRows(string $schemaKey, string $failure): iterable {
		try {
			$rows = (new ConfiguredSchemaRows(objectService: $this->objectService, appConfig: $this->appConfig, registerResolver: $this->registerResolver))
				->rows(schemaKey: $schemaKey);
		} catch (\Throwable $e) {
			$this->logger->warning($failure, ['exception' => $e->getMessage()]);
			return [];
		}

		return ($rows ?? []);
	}//end schemaRows()
}//end class
