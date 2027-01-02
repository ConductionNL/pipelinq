<?php

/**
 * Pipelinq PosControllerContext.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude shared plumbing of the POS controllers, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\IL10N;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * What a POS lifecycle controller needs besides its request and its service:
 * the user session, the translator and the logger.
 *
 * Injected as one value, so each controller names only the service that is its own.
 *
 * @spec exclude shared plumbing of the POS controllers, no spec surface of its own.
 */
final class PosControllerContext {
	/**
	 * Constructor.
	 *
	 * @param IUserSession    $userSession The user session.
	 * @param IL10N           $l10n        The localization service.
	 * @param LoggerInterface $logger      The logger.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IL10N $l10n,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
