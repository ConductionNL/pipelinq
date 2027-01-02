<?php

/**
 * Contract of the blast audience
 *
 * The recipients a blast would reach for a segment or a list on a channel.
 * Split from BlastServiceInterface so a caller that only counts or previews
 * an audience does not depend on the whole blast surface.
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
 * The recipients of a blast audience.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BlastAudienceInterface {

	/**
	 * The recipients a send to this audience would queue now.
	 *
	 * The same consent and suppression gate the send runs, without queueing
	 * anything, so a preview can describe who would receive the mail.
	 *
	 * @param string $segmentId Segment UUID or slug, empty when a list is named.
	 * @param string $listId    MailingList UUID or slug, empty when a segment is named.
	 * @param string $channel   Channel ("email" / "sms").
	 *
	 * @return array<int, array<string, mixed>> The recipient rows (`contactId`, `email`, optional `unsubscribeUrl`).
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-002
	 */
	public function audienceRecipients(string $segmentId, string $listId, string $channel): array;
}//end interface
