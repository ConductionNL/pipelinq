<?php

/**
 * Contract of PortalNewsNotice
 *
 * The public surface of PortalNewsNotice that other components call.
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
 * Contract of PortalNewsNotice.
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PortalNewsNoticeInterface {

	/**
	 * Write one news message to a resident's portal inbox. Portaliq e-mails
	 * it only to a resident who switched news on, and lists it only in the
	 * inbox of the portal organisation the message names.
	 *
	 * @param string $subjectRef   The resident's portal subject reference.
	 * @param string $title        The news title.
	 * @param string $text         The news text.
	 * @param string $organisation The portal organisation that sends it (its slug, as on the portal account).
	 *
	 * @return bool Whether the message was written.
	 *
	 * @spec openspec/changes/client-messages-in-the-customer-portal/specs/portal-contribution/spec.md#requirement-the-client-opts-in-to-news-in-the-portal-req-cmp-005
	 */
	public function tell(string $subjectRef, string $title, string $text, string $organisation): bool;
}//end interface
