<?php

/**
 * Pipelinq ForecastSlipReader.
 *
 * Reads the leads that slipped out of a fiscal quarter from OpenRegister and
 * turns them into the slipped-deals rows of the forecast trend page.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Forecast
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Forecast;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the slipped deals of a quarter, for one seller when an owner is given.
 *
 * @spec openspec/changes/forecast-slip-reason/proposal.md
 */
class ForecastSlipReader {
	/**
	 * How many leads one read asks for, as the page did.
	 */
	private const LEAD_LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig     The app configuration
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service
	 * @param LoggerInterface        $logger        The logger
	 * @param ForecastSlipRows       $rows          The slip rows of a set of leads
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly ForecastSlipRows $rows,
	) {
	}//end __construct()

	/**
	 * The deals that slipped out of a period, latest slip first; none when the leads cannot be read.
	 *
	 * @param string      $periodId The period
	 * @param string|null $ownerId  The seller to scope to, or null for everyone
	 *
	 * @return array<int, array<string, string>> The slip rows
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	public function slipped(string $periodId, ?string $ownerId): array {
		$bounds = $this->rows->periodBounds(periodId: $periodId);
		$register = (new RegisterResolverService(appConfig: $this->appConfig))->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($bounds === null || $register === '' || $schema === '') {
			return [];
		}

		$filters = ['register' => $register, 'schema' => $schema, 'slipped_from' => ['>=' => $bounds['start'], '<' => $bounds['end']]];
		if ($ownerId !== null && $ownerId !== '') {
			$filters['assignee'] = $ownerId;
		}

		try {
			$found = $this->objectService->findAll(['filters' => $filters, 'limit' => self::LEAD_LIMIT]);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: the slipped deals could not be read', ['exception' => $e->getMessage()]);
			return [];
		}

		return $this->rows->rows(leads: $this->asArrays(found: $found), periodId: $periodId);

	}//end slipped()

	/**
	 * The leads as plain arrays.
	 *
	 * @param iterable<mixed> $found What the object service answered
	 *
	 * @return array<int, array<string, mixed>> The leads
	 *
	 * @spec openspec/changes/forecast-slip-reason/proposal.md
	 */
	private function asArrays(iterable $found): array {
		$leads = [];
		foreach ($found as $lead) {
			if ($lead instanceof JsonSerializable) {
				$lead = $lead->jsonSerialize();
			}

			if (is_array($lead) === true) {
				$leads[] = $lead;
			}
		}

		return $leads;

	}//end asArrays()
}//end class
