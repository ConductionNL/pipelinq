<?php

/**
 * Pipelinq PosLifecycleControllerTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PosLifecycleController;
use OCA\Pipelinq\Controller\Support\PosControllerContext;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The shared base of the POS lifecycle controllers.
 */
class PosLifecycleControllerTest extends TestCase {
	/**
	 * The base hands the host class the three collaborators of its context, unchanged.
	 *
	 * @return void
	 */
	public function testTheControllerHoldsTheCollaboratorsOfItsContext(): void {
		$session = $this->createStub(IUserSession::class);
		$l10n    = $this->createStub(IL10N::class);
		$logger  = $this->createStub(LoggerInterface::class);

		$controller = new class($this->createStub(IRequest::class), new PosControllerContext($session, $l10n, $logger)) extends PosLifecycleController {
			/**
			 * The collaborators the base assigned, in context order.
			 *
			 * @return array<int, object> The three collaborators.
			 */
			public function held(): array {
				return [$this->userSession, $this->l10n, $this->logger];
			}
		};

		$this->assertSame([$session, $l10n, $logger], $controller->held());
	}//end testTheControllerHoldsTheCollaboratorsOfItsContext()
}//end class
