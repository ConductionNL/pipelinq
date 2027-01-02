<?php

/**
 * Contract of TouchpointService
 *
 * The public surface of TouchpointService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Contract of TouchpointService.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TouchpointServiceInterface {

	/**
	 * The interaction kinds a touchpoint may carry.
	 *
	 * @var array<int, string>
	 */
	public const KINDS = ['click', 'visit', 'submit', 'reply', 'attend'];

	/**
	 * The contact schema a submission's touches are written on.
	 */
	public const CONTACT_SLUG = 'contact';

	/**
	 * The touchpoints of one campaign, oldest first.
	 *
	 * @param string $campaignId The campaign.
	 *
	 * @return array<int, array<string, mixed>> The touchpoints.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-attribution-is-computed-at-report-time-in-three-models
	 */
	public function forCampaign(string $campaignId): array;

	/**
	 * The canonical id of a touchpoint row.
	 *
	 * @param array<string, mixed>|null $touchpoint The touchpoint.
	 *
	 * @return string The id, or an empty string.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function idOf(?array $touchpoint): string;

	/**
	 * Append one touchpoint.
	 *
	 * @param array<string, mixed> $touchpoint The row: `campaignId`, `kind`,
	 *                                         `occurredAt` and whatever else is known.
	 *
	 * @return array<string, mixed>|null The saved row, or null when the write failed.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function append(array $touchpoint): ?array;

	/**
	 * Record a form submission: append its touchpoint, naming the contact's client
	 * and the landing page, and update the contact's and the client's touches.
	 *
	 * @param array<string, mixed> $touchpoint  The row, as append() takes it.
	 * @param string               $landingPage The page the form was submitted on.
	 *
	 * @return array<string, mixed>|null The saved touchpoint, or null when the write failed.
	 *
	 * @spec openspec/changes/marketing-campaign-on-client/specs/marketing-origin-on-client/spec.md
	 */
	public function recordSubmission(array $touchpoint, string $landingPage): ?array;

	/**
	 * The channel a medium belongs to.
	 *
	 * A medium is what a link carried; a channel is what a marketer reads
	 * in the report. `cpc` and `display` are both paid, `social` is a
	 * post, and anything unknown is reported as it arrived rather than
	 * bucketed into "other", which would hide a typo in a UTM value.
	 *
	 * @param string $medium The `utm_medium` value.
	 *
	 * @return string The channel.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-one-campaign-report-page
	 */
	public function channelForMedium(string $medium): string;

	/**
	 * Whether a touchpoint already carries this nonce.
	 *
	 * @param string $nonce The producing system's own id for the interaction.
	 *
	 * @return bool True when the interaction was already recorded.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function existsForNonce(string $nonce): bool;
}//end interface
