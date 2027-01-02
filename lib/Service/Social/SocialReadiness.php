<?php

/**
 * Pipelinq SocialReadiness.
 *
 * The states a social network can be in: whether it can be published to.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Social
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
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Social;

/**
 * The readiness states of a social network.
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */
final class SocialReadiness {

	/**
	 * The network can be published to now.
	 *
	 * @var string
	 */
	public const READY = 'ready';

	/**
	 * The broker ships this provider as a preview: it can be connected and
	 * publishing is attempted, but something upstream is incomplete and the
	 * network may refuse. Bluesky is the live example, because AT Protocol
	 * needs DPoP-bound tokens and the broker's DPoP layer is not written yet.
	 *
	 * @var string
	 */
	public const PREVIEW = 'preview';

	/**
	 * No provider is filed for this network at all, so nothing can be
	 * connected and nothing may be attempted.
	 *
	 * @var string
	 */
	public const NOT_CONFIGURED = 'not_configured';
}//end class
