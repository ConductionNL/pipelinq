<?php

/**
 * Pipelinq PortalRequestAttachmentController.
 *
 * A portal client attaches a file to a request of their own. Identity comes
 * from the bearer token; the attachment service checks the request is the
 * client's, the size, the type and the number of files.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * The portal's attach-a-file endpoint.
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */
class PortalRequestAttachmentController extends PortalApiController {
	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request     The request.
	 * @param PortalRequestGuardInterface       $guard       The portal guard.
	 * @param LoggerInterface                   $logger      The logger.
	 * @param PortalRequestAttachmentsInterface $attachments Stores a client's file on their request.
	 */
	public function __construct(
		IRequest $request,
		PortalRequestGuardInterface $guard,
		LoggerInterface $logger,
		private PortalRequestAttachmentsInterface $attachments,
	) {
		parent::__construct(request: $request, guard: $guard, logger: $logger);
	}//end __construct()

	/**
	 * Attach one file (multipart field `file`) to a request of the client's own.
	 *
	 * @param string $id The request id.
	 *
	 * @return JSONResponse `{id, name, size, attachmentCount}`, 201.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	#[PublicPage]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function attach(string $id): JSONResponse {
		return $this->guarded(
			handler: function () use ($id): array {
				$ctx    = $this->requireSession();
				$upload = $this->request->getUploadedFile(key: 'file');
				if (is_array($upload) === false) {
					$upload = [];
				}

				$stored = $this->attachments->attach(account: $ctx['account'], requestId: $id, upload: $upload);
				return [$stored, Http::STATUS_CREATED];
			}
		);
	}//end attach()
}//end class
