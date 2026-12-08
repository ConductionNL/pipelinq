<?php

/**
 * Pipelinq PipelineValueDropNotice.
 *
 * Tells every administrator that the open pipeline value dropped.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Alert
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

namespace OCA\Pipelinq\Service\Alert;

use OCA\Pipelinq\Service\NotificationService;
use OCP\IGroupManager;

/**
 * One notification per member of the admin group; without that group nothing is sent.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */
class PipelineValueDropNotice {
	/**
	 * The notification subject.
	 *
	 * @var string
	 */
	public const SUBJECT = 'pipeline_value_drop';

	/**
	 * Constructor.
	 *
	 * @param NotificationService $notificationService The notification service.
	 * @param IGroupManager       $groupManager        The group manager (admin resolution).
	 */
	public function __construct(
		private readonly NotificationService $notificationService,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Notify every administrator of the drop.
	 *
	 * @param int    $percent The drop in whole percent.
	 * @param float  $from    Yesterday's value.
	 * @param float  $to      Today's value.
	 * @param string $date    Today's date (yyyy-mm-dd), the notification's object id.
	 *
	 * @return int How many administrators were notified.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public function send(int $percent, float $from, float $to, string $date): int {
		$admins = $this->groupManager->get('admin');
		if ($admins === null) {
			return 0;
		}

		$sent = 0;
		foreach ($admins->getUsers() as $user) {
			$this->notificationService->sendNotification(
				userId: $user->getUID(),
				subject: self::SUBJECT,
				parameters: ['percent' => $percent, 'from' => (int) round($from), 'to' => (int) round($to)],
				objectType: 'pipeline',
				objectId: $date
			);
			$sent++;
		}

		return $sent;
	}//end send()
}//end class
