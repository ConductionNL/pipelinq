<?php

/**
 * Pipelinq CompanyRegistryHttp.
 *
 * The JSON GET the company-registry clients make to the registry's own API.
 * OpenRegister's integration leaves are reached in process through
 * CompanyRegistryLeaf, never over a loopback HTTP call.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-21-pipelinq-lookups-via-or-leaf/specs/company-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * HTTP plumbing shared by KvkApiClient and OpenCorporatesApiClient.
 *
 * Built by the client that owns the HTTP client factory and logger.
 *
 * @spec openspec/changes/archive/2026-06-21-pipelinq-lookups-via-or-leaf/specs/company-lookup/spec.md
 */
final class CompanyRegistryHttp {
	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService The HTTP client service.
	 * @param LoggerInterface $logger        The logger.
	 */
	public function __construct(
		private IClientService $clientService,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * GET a registry API URL as JSON; a body that is not a JSON array reads as [].
	 *
	 * Transport errors propagate to the caller, which logs them per search term.
	 *
	 * @param string $url The full URL.
	 *
	 * @return array<mixed> The decoded body.
	 *
	 * @spec openspec/specs/prospect-discovery/spec.md#requirement-kvk-api-integration
	 */
	public function getJson(string $url): array {
		$client = $this->clientService->newClient();
		$response = $client->get(
			uri: $url,
			options: [
				'headers' => ['Accept' => 'application/json'],
				'timeout' => 15,
			]
		);

		$decoded = json_decode(json: $response->getBody(), associative: true);

		if (is_array(value: $decoded) === true) {
			return $decoded;
		}

		return [];
	}//end getJson()
}//end class
