<?php

/**
 * Pipelinq ContractSigningController.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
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
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCA\Pipelinq\Service\Portal\ContractSigningOffer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The employee's side of contract signing: offer a contract to the client for signing.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
class ContractSigningController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request  The request.
	 * @param ContractSigningOffer $offer    Makes a contract ready for signing.
	 * @param SemanticHandover     $handover Loads a contract and checks the employee may act on it.
	 * @param CrmPrivilegeCheck    $privilege The session user.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContractSigningOffer $offer,
		private readonly SemanticHandover $handover,
		private readonly CrmPrivilegeCheck $privilege,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Offer a contract for signing in the client's portal.
	 *
	 * @param string $id The contract's UUID.
	 *
	 * @return JSONResponse `{status, id?, bound?}`: 200 offered, 401, 403, 404, 409 already signed, 422 no client.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
	 */
	#[NoAdminRequired]
	public function offerSignature(string $id = ''): JSONResponse {
		$uid = $this->privilege->actingUserId();
		if ($uid === '') {
			return new JSONResponse(['status' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$contract = $this->handover->loadContract(id: $id);
		if ($contract === null) {
			return new JSONResponse(['status' => 'not-found'], Http::STATUS_NOT_FOUND);
		}

		// Authorise before any state is revealed: a stranger learns nothing about the contract.
		if ($this->handover->mayActOnContract(uid: $uid, contract: $contract) === false) {
			return new JSONResponse(['status' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$result = $this->offer->offer(id: $id, contract: $contract);
		$status = match ($result['status']) {
			'offered' => Http::STATUS_OK,
			'signed'  => Http::STATUS_CONFLICT,
			default   => Http::STATUS_UNPROCESSABLE_ENTITY,
		};

		return new JSONResponse($result, $status);
	}//end offerSignature()
}//end class
