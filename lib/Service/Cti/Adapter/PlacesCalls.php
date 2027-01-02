<?php

/**
 * Pipelinq PlacesCalls.
 *
 * What the CTI adapters share of placing a call: the originator over their HTTP client and the
 * platform they report under.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Cti\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Result\CtiCallResult;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Call placement for a CTI adapter (its LABEL constant, `$clientService` and `$logger` come from the adapter).
 *
 * @property IClientService  $clientService HTTP client factory.
 * @property LoggerInterface $logger        The logger.
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-1.1
 */
trait PlacesCalls {

	/**
	 * Place the call and report the outcome under this platform's name.
	 *
	 * @param OriginateEndpoint   $endpoint Where the call is placed.
	 * @param array<string,mixed> $options  The HTTP client options.
	 *
	 * @return CtiCallResult The outcome.
	 */
	private function originate(OriginateEndpoint $endpoint, array $options): CtiCallResult {
		$originator = new CallOriginator(clientService: $this->clientService, logger: $this->logger);
		return $originator->place(request: $endpoint->request(options: $options), platform: $this->platform());
	}//end originate()

	/**
	 * This adapter's platform, for its call results and log lines.
	 *
	 * @return CtiPlatform The platform.
	 */
	private function platform(): CtiPlatform {
		return new CtiPlatform(platform: $this->getPlatform(), label: static::LABEL);
	}//end platform()
}//end trait
