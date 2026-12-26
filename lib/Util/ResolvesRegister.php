<?php

/**
 * Finds the configured register through RegisterResolverService.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use OCA\Pipelinq\Service\RegisterResolverService;

/**
 * Gives a class the configured register id from the one resolver that knows
 * the app-config key, without growing its constructor. The host class holds an
 * IAppConfig `$appConfig` property.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ResolvesRegister {

	/**
	 * The configured register id, or '' when unconfigured.
	 *
	 * @return string The register id.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function resolvedRegisterId(): string {
		return (new RegisterResolverService(appConfig: $this->appConfig))->resolve();
	}//end resolvedRegisterId()

}//end trait
