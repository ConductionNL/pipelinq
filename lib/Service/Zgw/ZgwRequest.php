<?php

/**
 * Pipelinq ZgwRequest.
 *
 * One request to a ZGW component: where it goes and what it carries.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Zgw
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Zgw;

/**
 * A request to a ZGW component.
 *
 * @spec openspec/specs/zgw-api-bridge/spec.md#REQ-ZGW-001
 */
final class ZgwRequest {
	/**
	 * Constructor.
	 *
	 * @param string                    $componentUrl Component base URL (no trailing slash).
	 * @param string                    $method       HTTP method (GET/POST/PATCH/PUT/DELETE).
	 * @param string                    $path         Path appended to the base URL (with leading slash).
	 * @param array<string, mixed>|null $body         Optional JSON-encodable body.
	 * @param array<string, string>     $extraHeaders Extra headers (e.g. If-Match).
	 * @param array<string, string|int> $query        Optional query parameters.
	 */
	public function __construct(
		public readonly string $componentUrl,
		public readonly string $method,
		public readonly string $path,
		public readonly ?array $body=null,
		public readonly array $extraHeaders=[],
		public readonly array $query=[],
	) {
	}//end __construct()
}//end class
