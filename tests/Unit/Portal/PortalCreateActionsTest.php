<?php

/**
 * Tests for the create-request and create-complaint forms of the client portal.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalCreateActions;
use OCA\Pipelinq\Portal\PortalRequestTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The intake forms stamp the ticket type server-side and whitelist their fields.
 */
#[CoversClass(PortalCreateActions::class)]
#[UsesClass(PortalRequestTypes::class)]
#[UsesClass(\OCA\Pipelinq\Portal\PortalRequestSteps::class)]
final class PortalCreateActionsTest extends TestCase {
	/**
	 * A request is stamped as a request and never lets the client pick the ticket type.
	 *
	 * @return void
	 */
	public function testTheRequestFormStampsTheTicketTypeAndWhitelistsItsFields(): void {
		$action = (new PortalCreateActions())->request();

		$this->assertSame('createRequest', $action['id']);
		$this->assertSame(['ticketType' => 'request'], $action['defaults']);
		$this->assertSame('clientId', $action['scopeClaim']);
		$this->assertNotContains('ticketType', $action['fields']);
		$this->assertSame(['title', 'description', 'category'], array_slice($action['fields'], 0, 3));
	}//end testTheRequestFormStampsTheTicketTypeAndWhitelistsItsFields()

	/**
	 * Every field the form shows has a config, and the category offers a static list.
	 *
	 * @return void
	 */
	public function testTheRequestFormConfiguresItsFieldsAndOffersTheCategories(): void {
		$action = (new PortalCreateActions())->request();

		$this->assertSame('Onderwerp', $action['fieldConfigs']['title']['label']);
		$this->assertTrue($action['fieldConfigs']['description']['required']);
		$this->assertSame('static', $action['optionsProviders']['category']['type']);
		$this->assertCount(6, $action['optionsProviders']['category']['options']);
	}//end testTheRequestFormConfiguresItsFieldsAndOffersTheCategories()

	/**
	 * A complaint is stamped as a complaint and takes its own classification, not the request category.
	 *
	 * @return void
	 */
	public function testTheComplaintFormStampsTheTicketTypeAndUsesItsOwnClassification(): void {
		$action = (new PortalCreateActions())->complaint();

		$this->assertSame('createComplaint', $action['id']);
		$this->assertSame(['ticketType' => 'complaint'], $action['defaults']);
		$this->assertSame(['title', 'description', 'complaintCategory'], $action['fields']);
	}//end testTheComplaintFormStampsTheTicketTypeAndUsesItsOwnClassification()

	/**
	 * The request form whitelists the five environment details, asks them in
	 * its first step and offers the package and data location choices.
	 *
	 * @return void
	 */
	public function testTheRequestFormCarriesTheEnvironmentDetails(): void {
		$action = (new PortalCreateActions())->request();
		$five = ['organisationName', 'package', 'userCount', 'requestedAddress', 'dataLocation'];

		foreach ($five as $field) {
			$this->assertContains(needle: $field, haystack: $action['fields']);
			$this->assertContains(needle: $field, haystack: $action['steps'][0]['fields']);
			$this->assertSame(expected: ['aanvraag'], actual: $action['fieldConfigs'][$field]['visibleWhen']['value']);
		}

		$this->assertSame(expected: 'static', actual: $action['optionsProviders']['package']['type']);
		$this->assertSame(expected: 'static', actual: $action['optionsProviders']['dataLocation']['type']);
		$this->assertSame(expected: ['ticketType' => 'request'], actual: $action['defaults']);
	}//end testTheRequestFormCarriesTheEnvironmentDetails()
}//end class
