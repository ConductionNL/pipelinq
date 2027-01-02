<?php

/**
 * Pipelinq mailing list opt-in modes
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * The opt-in modes a mailing list may declare.
 *
 * Code that only checks a list's mode needs these names but not the mailing list
 * service itself, so they live here.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Constants only, no functional requirement.
 */
final class OptInModes {

	/**
	 * Opt-in mode requiring a confirmed link before a mailing is sent.
	 *
	 * @var string
	 */
	public const DOUBLE = 'double';

	/**
	 * Opt-in mode additionally permitting an existing customer to be
	 * imported with a recorded ground.
	 *
	 * @var string
	 */
	public const SOFT = 'soft';
}//end class
