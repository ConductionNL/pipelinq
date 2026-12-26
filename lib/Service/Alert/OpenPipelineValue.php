<?php

/**
 * Pipelinq OpenPipelineValue.
 *
 * The summed value of every open lead, for the pipeline value drop alert.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * Sums `value` over the open leads of this app's register, the figure the
 * Prometheus gauge `leads_value_total` reports per pipeline.
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
 */
class OpenPipelineValue {
	/**
	 * The OpenRegister ObjectService id.
	 *
	 * @var string
	 */
	private const OR_OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * The most leads read in one run.
	 *
	 * @var int
	 */
	private const FETCH_CAP = 10000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (for OR ObjectService).
	 * @param IAppConfig         $appConfig The app config.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The summed value of the open leads; 0 when the register or lead schema is not configured.
	 *
	 * @return float The total.
	 *
	 * @throws \Throwable When OpenRegister cannot be reached or read.
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public function total(): float {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($register === '' || $schema === '') {
			return 0.0;
		}

		$rows = $this->container->get(self::OR_OBJECT_SERVICE)->findAll(
			[
				'filters' => [
					'register' => $register,
					'schema' => $schema,
					'status' => 'open',
				],
				'limit' => self::FETCH_CAP,
			]
		);

		$total = 0.0;
		foreach ($rows as $row) {
			$total += (float) ($this->fields(row: $row)['value'] ?? 0);
		}

		return $total;
	}//end total()

	/**
	 * The fields of one row as OpenRegister returns it (array or entity).
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed> The fields, [] when unreadable.
	 */
	private function fields(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$serialised = $row->jsonSerialize();
			if (is_array($serialised) === true) {
				return $serialised;
			}
		}

		return [];
	}//end fields()
}//end class
