<?php

/**
 * Tests for the date window of MarketingConnectorController::matomo().
 *
 * The controller hands its window to SearchReportWindow; this pins the
 * window Matomo is asked about for explicit, missing and unusable dates.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\MarketingConnectorController;
use OCA\Pipelinq\Kernel\Contracts\ConnectionAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\MatomoReportServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\SearchConsole\SearchReportWindow;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The Matomo report is read for the window the caller's dates give.
 */
#[CoversClass(MarketingConnectorController::class)]
#[UsesClass(SearchReportWindow::class)]
#[UsesClass(CrmPrivilegeCheck::class)]
class MarketingConnectorMatomoWindowTest extends TestCase {

	/**
	 * The windows the report was asked about, in order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $windows = [];

	/**
	 * A controller on 15 Oct 2026 whose Matomo records the window it is asked about.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return MarketingConnectorController
	 */
	private function controller(bool $signedIn = true): MarketingConnectorController {
		$matomo = $this->createMock(MatomoReportServiceInterface::class);
		$matomo->method('report')->willReturnCallback(
			function (string $from, string $to): array {
				$this->windows[] = [$from, $to];

				return ['connected' => true, 'from' => $from, 'to' => $to];
			}
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(strtotime('2026-10-15T09:30:00Z'));

		$session = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('daan.verbeek');
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		return new MarketingConnectorController(
			appName: 'pipelinq',
			request: $this->createMock(IRequest::class),
			matomo: $matomo,
			audit: $this->createMock(ConnectionAuditServiceInterface::class),
			time: $time,
			privilege: new CrmPrivilegeCheck($session, $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => true, 'mayAccess' => true])),
		);
	}//end controller()

	/**
	 * Valid explicit dates are passed on as they are.
	 *
	 * @return void
	 */
	public function testExplicitDatesAreTheWindow(): void {
		$response = $this->controller()->matomo(from: '2026-09-01', to: '2026-09-30');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [['2026-09-01', '2026-09-30']], actual: $this->windows);
		$this->assertSame(expected: '2026-09-01', actual: $response->getData()['from']);
	}//end testExplicitDatesAreTheWindow()

	/**
	 * Without dates the window is the last 28 days, ending today.
	 *
	 * @return void
	 */
	public function testWithoutDatesTheWindowIsTheLastTwentyEightDays(): void {
		$this->controller()->matomo();

		$this->assertSame(expected: [['2026-09-17', '2026-10-15']], actual: $this->windows);
	}//end testWithoutDatesTheWindowIsTheLastTwentyEightDays()

	/**
	 * A date that is not a real `YYYY-MM-DD` day falls back to the default.
	 *
	 * @return void
	 */
	public function testAnUnusableDateFallsBackToTheDefault(): void {
		$this->controller()->matomo(from: '2026-02-30', to: 'yesterday');

		$this->assertSame(expected: [['2026-09-17', '2026-10-15']], actual: $this->windows);
	}//end testAnUnusableDateFallsBackToTheDefault()

	/**
	 * A start after the end is moved to the end.
	 *
	 * @return void
	 */
	public function testAStartAfterTheEndBecomesTheEnd(): void {
		$this->controller()->matomo(from: '2026-10-10', to: '2026-10-01');

		$this->assertSame(expected: [['2026-10-01', '2026-10-01']], actual: $this->windows);
	}//end testAStartAfterTheEndBecomesTheEnd()

	/**
	 * An anonymous caller is refused before Matomo is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefusedAndNothingIsRead(): void {
		$response = $this->controller(signedIn: false)->matomo(from: '2026-09-01', to: '2026-09-30');

		$this->assertNotSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->windows);
	}//end testAnAnonymousCallerIsRefusedAndNothingIsRead()
}//end class
