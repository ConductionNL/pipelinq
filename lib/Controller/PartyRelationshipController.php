<?php

/**
 * Pipelinq PartyRelationshipController.
 *
 * Reads a party's relationships from that party's side.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Relationship\PartyRelationshipReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The relationships route.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
 */
class PartyRelationshipController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request The request.
	 * @param PartyRelationshipReader $reader  Reads the relationships.
	 */
	public function __construct(
		IRequest $request,
		private readonly PartyRelationshipReader $reader,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A party's relationships, each with the label for this party's direction.
	 *
	 * @param string $partyId The contact or client uuid.
	 *
	 * @return JSONResponse `current` and `history`.
	 *
	 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-ends-match-their-type-and-are-read-from-either-side-v1
	 */
	#[NoAdminRequired]
	public function index(string $partyId): JSONResponse {
		return new JSONResponse(['party' => $partyId] + $this->reader->read(partyId: $partyId), 200);
	}//end index()
}//end class
