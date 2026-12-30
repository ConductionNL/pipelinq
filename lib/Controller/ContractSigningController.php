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
	 * The HTTP status of each outcome of an offer; any other outcome is a 422.
	 *
	 * @var array<string, int>
	 */
	private const STATUS = [
		'offered'   => Http::STATUS_OK,
		'not-found' => Http::STATUS_NOT_FOUND,
		'forbidden' => Http::STATUS_FORBIDDEN,
		'signed'    => Http::STATUS_CONFLICT,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request  The request.
	 * @param ContractSigningOffer $offer     Makes a contract ready for signing.
	 * @param CrmPrivilegeCheck    $privilege The session user.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContractSigningOffer $offer,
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

		$result = $this->offer->offerAs(uid: $uid, id: $id);

		return new JSONResponse($result, self::STATUS[$result['status']] ?? Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end offerSignature()
}//end class
