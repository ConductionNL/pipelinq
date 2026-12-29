<?php

/**
 * Unit tests for TicketAppName.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\TicketAppName;
use PHPUnit\Framework\TestCase;

/**
 * A ticket's app is named with its installed version when its environment reports it.
 */
class TicketAppNameTest extends TestCase {

	/**
	 * The installed version follows the app's own name.
	 *
	 * @return void
	 */
	public function testTheEnvironmentsAppNameCarriesItsVersion(): void {
		$environment = ['apps' => [['name' => 'Pipelinq', 'appId' => 'pipelinq', 'installedVersion' => '1.4.2']]];

		$name = (new TicketAppName())->forTicket(ticket: ['category' => 'pipelinq'], environment: $environment);

		$this->assertSame(expected: 'Pipelinq 1.4.2', actual: $name);
	}

	/**
	 * Without an environment the category is the app, as the organisation wrote it.
	 *
	 * @return void
	 */
	public function testWithoutAnEnvironmentTheCategoryIsTheApp(): void {
		$this->assertSame(expected: 'Mystery', actual: (new TicketAppName())->forTicket(ticket: ['category' => ' Mystery '], environment: null));
		$this->assertSame(expected: '', actual: (new TicketAppName())->forTicket(ticket: [], environment: null));
	}

	/**
	 * An app the environment does not list falls back to the category.
	 *
	 * @return void
	 */
	public function testAnUnlistedAppFallsBackToTheCategory(): void {
		$environment = ['apps' => [['name' => 'Other', 'appId' => 'other', 'installedVersion' => '2']]];

		$this->assertSame(expected: 'Mystery', actual: (new TicketAppName())->forTicket(ticket: ['category' => 'Mystery'], environment: $environment));
		$this->assertSame(expected: '', actual: (new TicketAppName())->appTitle(environment: ['apps' => 'bad'], category: 'x'));
	}
}
