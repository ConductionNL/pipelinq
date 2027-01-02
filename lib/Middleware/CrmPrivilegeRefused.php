<?php

/**
 * CrmPrivilegeRefused
 *
 * Thrown by CrmPrivilegeMiddleware before a #[CrmPrivileged] method runs,
 * carrying the refusal its afterException() answers.
 *
 * @category  Middleware
 * @package   OCA\Pipelinq\Middleware
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Middleware;

use OCP\AppFramework\Http\JSONResponse;
use RuntimeException;

/**
 * The CRM privilege refusal of one request.
 *
 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
 */
final class CrmPrivilegeRefused extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param JSONResponse $response The 401 or 403 to answer.
	 */
	public function __construct(
		public readonly JSONResponse $response,
	) {
		parent::__construct(message: 'CRM privilege refused');
	}//end __construct()
}//end class
