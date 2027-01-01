<?php

/**
 * Pipelinq ConfiguredTokenTtl.
 *
 * The token lifetime in seconds from app config, with a default.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\Pipelinq\Kernel\AppIdentity;

/**
 * Reads the lifetime in days under the host's TTL_CONFIG_KEY and falls back to
 * the host's DEFAULT_TTL_DAYS when it is empty, not a number or not positive.
 * The host class provides the IAppConfig `$appConfig` property.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait ConfiguredTokenTtl {

	/**
	 * Resolve the token TTL in seconds — 90-day fixed default,
	 * admin-overridable via app-config key `blast.tracking_token_ttl_days`.
	 *
	 * @return int TTL in seconds (>=1 day).
	 */
	private function resolveTtlSeconds(): int {
		$raw = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			self::TTL_CONFIG_KEY,
			(string)self::DEFAULT_TTL_DAYS,
		);
		if ($raw === '' || is_numeric($raw) === false) {
			return (self::DEFAULT_TTL_DAYS * 86400);
		}

		$days = (int)$raw;
		if ($days <= 0) {
			return (self::DEFAULT_TTL_DAYS * 86400);
		}

		return ($days * 86400);
	}//end resolveTtlSeconds()
}//end trait
