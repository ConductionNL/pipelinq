<?php

/**
 * CrmPrivileged
 *
 * Marks a controller method that only a CRM-privileged user may call.
 * CrmPrivilegeMiddleware answers a signed-out caller 401 and an
 * unprivileged one 403 before the method runs, in the body shape named here.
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

use Attribute;

/**
 * A controller method that needs the CRM privilege.
 *
 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class CrmPrivileged {

	/**
	 * Body `{"error": "..."}`, as CrmPrivilegeCheck::refusal().
	 */
	public const SHAPE_ERROR = 'error';

	/**
	 * Body `{"message": "..."}`, as CrmPrivilegeCheck::refusalAsMessage().
	 */
	public const SHAPE_MESSAGE = 'message';

	/**
	 * Body `{"error": "<translated>"}`, as CrmPrivilegeCheck::translatedRefusal().
	 */
	public const SHAPE_TRANSLATED = 'translated';

	/**
	 * Constructor.
	 *
	 * @param string                    $shape           The refusal body shape: one of the SHAPE_ constants.
	 * @param array<string, mixed>|null $unauthenticated Own 401 body, as CrmPrivilegeCheck::refusalWith(); overrides the shape with $forbidden.
	 * @param array<string, mixed>|null $forbidden       Own 403 body, as CrmPrivilegeCheck::refusalWith(); overrides the shape with $unauthenticated.
	 */
	public function __construct(
		public readonly string $shape=self::SHAPE_ERROR,
		public readonly ?array $unauthenticated=null,
		public readonly ?array $forbidden=null,
	) {
	}//end __construct()
}//end class
