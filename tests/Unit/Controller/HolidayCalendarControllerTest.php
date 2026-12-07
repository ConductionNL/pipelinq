<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\HolidayCalendarController;
use OCA\Pipelinq\Service\HolidayListing;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The Feestdagenkalender list is an admin endpoint that answers the listing.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */
#[CoversClass(HolidayCalendarController::class)]
class HolidayCalendarControllerTest extends TestCase {

	/**
	 * Only an admin of the app may read it.
	 *
	 * @return void
	 */
	public function testTheListIsAnAdminEndpoint(): void {
		$method = new ReflectionMethod(HolidayCalendarController::class, 'index');
		$this->assertNotSame([], $method->getAttributes(AuthorizedAdminSetting::class));
		$this->assertSame([], $method->getAttributes(NoAdminRequired::class));
	}//end testTheListIsAnAdminEndpoint()

	/**
	 * It answers what the listing gives from today.
	 *
	 * @return void
	 */
	public function testItAnswersTheListing(): void {
		$listing = $this->createMock(HolidayListing::class);
		$listing->expects($this->once())->method('upcoming')->willReturn(['calendar' => 'none', 'days' => []]);
		$controller = new HolidayCalendarController($this->createMock(IRequest::class), $listing);

		$this->assertSame(['calendar' => 'none', 'days' => []], $controller->index()->getData());
	}//end testItAnswersTheListing()
}//end class
