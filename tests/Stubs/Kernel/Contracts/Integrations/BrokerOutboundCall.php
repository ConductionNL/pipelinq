<?php

/**
 * Test stub for OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The method, path, headers and body of one broker call.
 */
final class BrokerOutboundCall {
	/**
	 * @param string $method The HTTP method.
	 * @param string $path The provider-relative path.
	 * @param array<string, string> $headers Extra headers.
	 * @param string|null $body The raw body.
	 */
	public function __construct(
		public readonly string $method,
		public readonly string $path,
		public readonly array $headers = [],
		public readonly ?string $body = null,
	) {
	}//end __construct()
}//end class
