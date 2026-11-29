<?php

/**
 * Unit tests for PortalRequestAttachmentController.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PortalRequestAttachmentController;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The attach route hands the signed-in account, the request id and the
 * uploaded `file` field to the attachment service.
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */
class PortalRequestAttachmentControllerTest extends TestCase {

	/**
	 * The signed-in account.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNT = ['@self' => ['id' => 'acct-1'], 'status' => 'active'];

	/**
	 * A stored file answers 201 with what the service stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAStoredFileAnswersCreated(): void {
		$upload      = ['name' => 'foto.png', 'tmp_name' => '/tmp/php123', 'error' => UPLOAD_ERR_OK, 'size' => 10];
		$attachments = $this->createMock(originalClassName: PortalRequestAttachmentsInterface::class);
		$attachments->expects($this->once())->method('attach')
			->with(self::ACCOUNT, 'req-own', $upload)
			->willReturn(value: ['id' => '501', 'name' => 'foto.png', 'size' => 10, 'attachmentCount' => 1]);

		$response = $this->controller(upload: $upload, attachments: $attachments, signedIn: true)->attach(id: 'req-own');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: '501', actual: $response->getData()['id']);
	}//end testAStoredFileAnswersCreated()

	/**
	 * No upload field reaches the service as an empty descriptor, and its
	 * refusal keeps its status and code.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testWithoutAFileTheServicesRefusalIsAnswered(): void {
		$attachments = $this->createMock(originalClassName: PortalRequestAttachmentsInterface::class);
		$attachments->method('attach')->with(self::ACCOUNT, 'req-own', [])
			->willThrowException(
				exception: new PortalException(status: Http::STATUS_BAD_REQUEST, errorCode: 'missingFile', message: 'Kies een bestand.')
			);

		$response = $this->controller(upload: null, attachments: $attachments, signedIn: true)->attach(id: 'req-own');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'missingFile', actual: $response->getData()['errorCode']);
	}//end testWithoutAFileTheServicesRefusalIsAnswered()

	/**
	 * Without a portal session nothing reaches the service.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testWithoutASessionNothingIsStored(): void {
		$attachments = $this->createMock(originalClassName: PortalRequestAttachmentsInterface::class);
		$attachments->expects($this->never())->method('attach');

		$response = $this->controller(upload: ['name' => 'a.pdf'], attachments: $attachments, signedIn: false)->attach(id: 'req-own');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testWithoutASessionNothingIsStored()

	/**
	 * Build the controller over a request carrying this upload.
	 *
	 * @param array<string, mixed>|null         $upload      What the `file` field holds.
	 * @param PortalRequestAttachmentsInterface $attachments The attachment service.
	 * @param bool                              $signedIn    Whether the guard finds a session.
	 *
	 * @return PortalRequestAttachmentController
	 */
	private function controller(?array $upload, PortalRequestAttachmentsInterface $attachments, bool $signedIn): PortalRequestAttachmentController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn(value: $upload);

		$guard = $this->createMock(originalClassName: PortalRequestGuardInterface::class);
		if ($signedIn === true) {
			$guard->method('authenticate')->willReturn(value: ['account' => self::ACCOUNT, 'tenantId' => 'tenant-a']);
		}

		if ($signedIn === false) {
			$guard->method('authenticate')->willThrowException(
				exception: new PortalException(status: Http::STATUS_UNAUTHORIZED, errorCode: 'unauthenticated', message: 'Niet ingelogd.')
			);
		}

		return new PortalRequestAttachmentController(
			request: $request,
			guard: $guard,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			attachments: $attachments
		);
	}//end controller()
}//end class
