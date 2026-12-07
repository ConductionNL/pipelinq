<?php

/**
 * Pipelinq PipelineValueDropJob.
 *
 * Hourly job that runs the pipeline value drop check once a day.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Alert\PipelineValueDropAlert;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;

/**
 * Evaluates hourly; the alert itself acts once per calendar day.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */
class PipelineValueDropJob extends TimedJob {
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time  The time factory.
	 * @param PipelineValueDropAlert $alert The drop check.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly PipelineValueDropAlert $alert,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 3600);
	}//end __construct()

	/**
	 * Run the drop check for today.
	 *
	 * @param mixed $argument The job argument (unused, required by TimedJob).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	#[Override]
	protected function run($argument): void {
		$this->alert->check(today: (new DateTimeImmutable())->setTimestamp($this->time->getTime()));
	}//end run()
}//end class
