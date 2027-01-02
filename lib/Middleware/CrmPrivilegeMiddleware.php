<?php

/**
 * CrmPrivilegeMiddleware
 *
 * Answers the CRM privilege refusal for every controller method marked
 * #[CrmPrivileged], so the controllers no longer call CrmPrivilegeCheck
 * themselves. The answers are the ones CrmPrivilegeCheck gives: 401 for a
 * signed-out caller, 403 for one without the privilege.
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

use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IL10N;
use Override;
use ReflectionMethod;
use Throwable;

/**
 * Refuses a #[CrmPrivileged] method to a caller without the CRM privilege.
 *
 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
 */
class CrmPrivilegeMiddleware extends Middleware {

	/**
	 * Constructor.
	 *
	 * @param CrmPrivilegeCheck $check The privilege check.
	 * @param IL10N             $l10n  Translates the refusal of the translated shape.
	 */
	public function __construct(
		private readonly CrmPrivilegeCheck $check,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Throw the refusal before a marked method runs.
	 *
	 * @param object $controller The controller.
	 * @param string $methodName The method about to run.
	 *
	 * @return void
	 *
	 * @throws CrmPrivilegeRefused When the caller is signed out or not privileged.
	 *
	 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
	 */
	#[Override]
	public function beforeController($controller, $methodName): void {
		$marker = self::marker(controller: $controller, methodName: $methodName);
		if ($marker === null) {
			return;
		}

		$refusal = $this->refusal(marker: $marker);
		if ($refusal !== null) {
			throw new CrmPrivilegeRefused(response: $refusal);
		}
	}//end beforeController()

	/**
	 * Answer the refusal thrown by beforeController().
	 *
	 * @param object    $controller The controller.
	 * @param string    $methodName The method.
	 * @param Throwable $exception  What was thrown.
	 *
	 * @return Response The refusal.
	 *
	 * @throws Throwable Any other exception, unchanged.
	 *
	 * @spec exclude No behaviour change: moves the CRM privilege refusal out of the controllers (pipelinq#7053).
	 */
	#[Override]
	public function afterException($controller, $methodName, Throwable $exception): Response {
		if ($exception instanceof CrmPrivilegeRefused === false) {
			throw $exception;
		}

		return $exception->response;
	}//end afterException()

	/**
	 * The refusal the marker asks for, or null when the caller may go on.
	 *
	 * @param CrmPrivileged $marker The method's marker.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function refusal(CrmPrivileged $marker): ?JSONResponse {
		if ($marker->unauthenticated !== null && $marker->forbidden !== null) {
			return $this->check->refusalWith(unauthenticated: $marker->unauthenticated, forbidden: $marker->forbidden);
		}

		return match ($marker->shape) {
			CrmPrivileged::SHAPE_MESSAGE => $this->check->refusalAsMessage(),
			CrmPrivileged::SHAPE_TRANSLATED => $this->check->translatedRefusal(l10n: $this->l10n),
			default => $this->check->refusal(),
		};
	}//end refusal()

	/**
	 * The method's #[CrmPrivileged] marker, or null when it has none.
	 *
	 * @param object $controller The controller.
	 * @param string $methodName The method.
	 *
	 * @return CrmPrivileged|null The marker.
	 */
	private static function marker(object $controller, string $methodName): ?CrmPrivileged {
		if (method_exists($controller, $methodName) === false) {
			return null;
		}

		$attributes = (new ReflectionMethod($controller, $methodName))->getAttributes(CrmPrivileged::class);
		if ($attributes === []) {
			return null;
		}

		return $attributes[0]->newInstance();
	}//end marker()
}//end class
