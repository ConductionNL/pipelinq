<?php

/**
 * Test stub for OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller.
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
 * The credential, the calling app and the acting user of one broker call.
 */
final class BrokerCaller {
	/**
	 * @param string $credentialId The credential UUID.
	 * @param string $appId The calling app id.
	 * @param string|null $actingUserId The acting user.
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly string $appId,
		public readonly ?string $actingUserId = null,
	) {
	}//end __construct()
}//end class
