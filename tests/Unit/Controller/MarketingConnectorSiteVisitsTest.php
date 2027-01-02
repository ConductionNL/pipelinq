<?php

/**
 * Tests for the site-visits read of MarketingConnectorController.
 *
 * The sales overview asks for a period, not dates; this pins how a period
 * becomes the window Matomo is asked about and the window before it.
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
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Controller\MarketingConnectorController::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck::class)]
#[UsesClass(\OCA\Pipelinq\Service\SearchConsole\SearchReportWindow::class)]
class MarketingConnectorSiteVisitsTest extends TestCase {

	/**
	 * The CRM privilege check of the last controller built.
	 *
	 * @var CrmPrivilegeCheck
	 */
	private CrmPrivilegeCheck $check;

	/**
	 * What the CRM privilege middleware answers before an endpoint runs, with the real check.
	 *
	 * @param MarketingConnectorController $controller The controller.
	 * @param string                       $method     The endpoint method.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function refused(MarketingConnectorController $controller, string $method): JSONResponse {
		$middleware = new CrmPrivilegeMiddleware(check: $this->check, l10n: $this->createStub(IL10N::class));
		try {
			$middleware->beforeController($controller, $method);
		} catch (CrmPrivilegeRefused $refused) {
			return $middleware->afterException($controller, $method, $refused);
		}

		$this->fail(message: $method . '() must be refused before it runs.');
	}//end refused()

	/**
	 * The windows the reader was asked about, in order.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $windows = [];

	/**
	 * A controller on 15 Oct 2026 whose Matomo answers the given connection state.
	 *
	 * @param bool $connected Whether Matomo answers.
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return MarketingConnectorController
	 */
	private function controller(bool $connected, bool $signedIn = true): MarketingConnectorController {
		$matomo = $this->createMock(MatomoReportServiceInterface::class);
		$matomo->method('visits')->willReturnCallback(
			function (string $from, string $to) use ($connected): array {
				$this->windows[] = [$from, $to];
				if ($connected === false) {
					return ['connected' => false, 'failure' => 'not_configured', 'reason' => 'No Matomo source is configured under matomo.source_id.', 'from' => $from, 'to' => $to, 'visits' => null];
				}

				return ['connected' => true, 'reason' => '', 'from' => $from, 'to' => $to, 'visits' => (count($this->windows) === 1 ? 1284 : 1100)];
			}
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(strtotime('2026-10-15T09:30:00Z'));

		$session = $this->createMock(IUserSession::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('daan.verbeek');
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		$this->check = new CrmPrivilegeCheck($session, $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => true, 'mayAccess' => true]));

		return new MarketingConnectorController(
			appName: 'pipelinq',
			request: $this->createMock(IRequest::class),
			matomo: $matomo,
			audit: $this->createMock(ConnectionAuditServiceInterface::class),
			time: $time,
		);
	}//end controller()

	/**
	 * Last 30 days: the window ends today, and the 30 days before it are the previous period.
	 *
	 * @return void
	 */
	public function testAMonthIsTheLastThirtyDaysAndTheThirtyBefore(): void {
		$response = $this->controller(connected: true)->siteVisits(period: 'month');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [['2026-09-16', '2026-10-15'], ['2026-08-17', '2026-09-15']], actual: $this->windows);
		$data = $response->getData();
		$this->assertTrue(condition: $data['connected']);
		$this->assertSame(expected: 1284, actual: $data['visits']);
		$this->assertSame(expected: 'month', actual: $data['period']);
		$this->assertSame(expected: ['visits' => 1100, 'from' => '2026-08-17', 'to' => '2026-09-15'], actual: $data['previousPeriod']);
	}//end testAMonthIsTheLastThirtyDaysAndTheThirtyBefore()

	/**
	 * Every period of the page's control has its own span.
	 *
	 * @return void
	 */
	public function testEveryPeriodSpansItsDays(): void {
		foreach (['week' => '2026-10-09', 'quarter' => '2026-07-18', 'year' => '2025-10-16'] as $period => $from) {
			$this->windows = [];
			$this->controller(connected: true)->siteVisits(period: $period);
			$this->assertSame(expected: [$from, '2026-10-15'], actual: $this->windows[0], message: $period);
		}
	}//end testEveryPeriodSpansItsDays()

	/**
	 * Without Matomo the answer says why, and the previous period is not read.
	 *
	 * @return void
	 */
	public function testWithoutMatomoTheVisitsAreNullAndOnlyOneReadIsTried(): void {
		$data = $this->controller(connected: false)->siteVisits(period: 'quarter')->getData();

		$this->assertFalse(condition: $data['connected']);
		$this->assertNull(actual: $data['visits']);
		$this->assertNull(actual: $data['previousPeriod']['visits']);
		$this->assertCount(expectedCount: 1, haystack: $this->windows);
	}//end testWithoutMatomoTheVisitsAreNullAndOnlyOneReadIsTried()

	/**
	 * A period the page does not offer is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownPeriodIsRefused(): void {
		$response = $this->controller(connected: true)->siteVisits(period: 'decade');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->windows);
	}//end testAnUnknownPeriodIsRefused()

	/**
	 * Without a session nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutASessionNothingIsRead(): void {
		$response = $this->refused($this->controller(connected: true, signedIn: false), 'siteVisits');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->windows);
	}//end testWithoutASessionNothingIsRead()

	/**
	 * A Matomo report whose start lies after its end is read for the end day alone.
	 *
	 * @return void
	 */
	public function testAReversedMatomoWindowCollapsesToItsEndDay(): void {
		$matomo = $this->createMock(MatomoReportServiceInterface::class);
		$matomo->expects($this->once())->method('report')->with('2026-10-10', '2026-10-10')->willReturn(['connected' => true]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(strtotime('2026-10-15T09:30:00Z'));
		$controller = new MarketingConnectorController(
			appName: 'pipelinq',
			request: $this->createMock(IRequest::class),
			matomo: $matomo,
			audit: $this->createMock(ConnectionAuditServiceInterface::class),
			time: $time,
		);

		$this->assertSame(['connected' => true], $controller->matomo(from: '2026-10-20', to: '2026-10-10')->getData());
	}//end testAReversedMatomoWindowCollapsesToItsEndDay()
}//end class
