<?php

/**
 * Pipelinq PosLifecycleController.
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
 * @spec exclude shared plumbing of the POS controllers, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Controller\Support\PosControllerContext;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Base of the POS controllers that run a lifecycle action as the acting user.
 *
 * Holds the user session, the translator and the logger that
 * {@see Support\PosControllerResponses} expects of its host class.
 *
 * @spec exclude shared plumbing of the POS controllers, no spec surface of its own.
 */
abstract class PosLifecycleController extends Controller {
	/**
	 * The user session.
	 *
	 * @var IUserSession
	 */
	protected IUserSession $userSession;

	/**
	 * The localization service.
	 *
	 * @var IL10N
	 */
	protected IL10N $l10n;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	protected LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request The request.
	 * @param PosControllerContext $context The user session, translator and logger.
	 */
	public function __construct(IRequest $request, PosControllerContext $context) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->userSession = $context->userSession;
		$this->l10n        = $context->l10n;
		$this->logger      = $context->logger;
	}//end __construct()
}//end class
