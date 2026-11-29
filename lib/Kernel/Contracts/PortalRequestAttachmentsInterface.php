<?php

/**
 * Contract of PortalRequestAttachments
 *
 * The public surface of PortalRequestAttachments that other components call, so they depend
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

use OCA\Pipelinq\Service\Portal\PortalException;

/**
 * Contract of PortalRequestAttachments.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PortalRequestAttachmentsInterface {
	/**
	 * Attach one uploaded file to a request the account may see.
	 *
	 * @param array<string, mixed> $account   The authenticated portal account.
	 * @param string               $requestId The request (ticket) id.
	 * @param array<string, mixed> $upload    PHP's upload descriptor `{name, tmp_name, error, size}`.
	 *
	 * @return array{id: string, name: string, size: int, attachmentCount: int} The stored attachment.
	 *
	 * @throws PortalException When the request is not visible or the file is refused.
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function attach(array $account, string $requestId, array $upload): array;
}//end interface
