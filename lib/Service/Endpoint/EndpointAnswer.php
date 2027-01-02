<?php

/**
 * One answer a portal client sends: what it answers, its text and its files.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Endpoint;

/**
 * The answer as the portal posted it: the id of the ticket it answers (a
 * message or a request), the text and PHP's upload descriptors.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
 */
final class EndpointAnswer {
	/**
	 * Constructor.
	 *
	 * @param string                           $target  The id of the ticket answered.
	 * @param string                           $text    The answer.
	 * @param array<int, array<string, mixed>> $uploads PHP's upload descriptors.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function __construct(
		public readonly string $target,
		public readonly string $text,
		public readonly array $uploads=[],
	) {
	}//end __construct()
}//end class
