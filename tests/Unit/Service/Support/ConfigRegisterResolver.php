<?php

/**
 * A register resolver for test hosts of the support traits: answers the `register` app config value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;

/**
 * Resolves the register from the `register` key of an app config double, as the traits' hosts did before the resolver.
 */
final class ConfigRegisterResolver implements RegisterResolverServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param object $appConfig An app config double with `getValueString()`.
	 */
	public function __construct(private readonly object $appConfig) {
	}//end __construct()

	/**
	 * The configured register id, empty when none is set.
	 *
	 * @param string $logicalName The logical register name (only `default` is configured).
	 *
	 * @return string
	 */
	public function resolve(string $logicalName = 'default'): string {
		return (string)$this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
	}//end resolve()
}//end class
