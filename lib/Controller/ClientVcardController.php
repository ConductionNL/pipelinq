<?php

/**
 * Pipelinq ClientVcardController. GET /api/clients/{id}/vcard downloads one client as a vCard.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Service\ClientVcardBuilder;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Downloads a client as a vCard.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */
class ClientVcardController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request The request.
	 * @param CallerObjectReaderInterface $reader  Reads the client with the caller's rights.
	 * @param ClientVcardBuilder          $builder Writes the vCard.
	 */
	public function __construct(
		IRequest $request,
		private readonly CallerObjectReaderInterface $reader,
		private readonly ClientVcardBuilder $builder,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The client as a vCard file. A client the caller may not read is a 404.
	 *
	 * @param string $id The client UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse The vCard, or the refusal.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-client-export
	 *
	 * @no-admin-idor-exempt reads the client through OpenRegister with RBAC on (CallerObjectReader),
	 *   so a client the caller may not read is answered as not found.
	 */
	#[NoAdminRequired]
	public function export(string $id): DataDownloadResponse|JSONResponse {
		$client = $this->reader->read(id: $id, schemaKey: 'client_schema');
		if ($client === null) {
			return new JSONResponse(data: ['message' => 'Client not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$file = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string)($client['name'] ?? 'client'));
		$file = trim((string)$file, '-');
		if ($file === '') {
			$file = 'client';
		}

		return new DataDownloadResponse(
			$this->builder->build(client: $client),
			$file.'.vcf',
			'text/vcard; charset=utf-8'
		);
	}//end export()
}//end class
