<?php

/**
 * Behavioural tests for what the register declares so OpenRegister's Mail panel offers a ticket and a lead.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md#requirement-the-mail-panel-offers-a-ticket-and-a-lead-req-mtl-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The ticket and the lead schema each declare a mail template and list `mail` as a linked type.
 */
class MailPanelOffersTicketAndLeadTest extends TestCase {

	/**
	 * The configuration of a schema as the register and its fragments ship it.
	 *
	 * @param string $file   The register file, relative to the app root.
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed> The schema's configuration.
	 */
	private function configuration(string $file, string $schema): array {
		$path = dirname(__DIR__, 3).'/'.$file;
		$register = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas'][$schema]['configuration'];
	}//end configuration()

	/**
	 * The ticket lists `mail` and makes a request ticket on channel email from the mail's subject and start.
	 *
	 * @return void
	 */
	public function testATicketCanBeMadeFromAMail(): void {
		$configuration = $this->configuration('lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzz-ticket-from-mail.json', 'ticket');

		$this->assertContains('mail', $configuration['linkedTypes']);
		$this->assertSame('request', $configuration['mailObjectTemplate']['ticketType']);
		$this->assertSame('email', $configuration['mailObjectTemplate']['channel']);
		$this->assertSame('{{subject}}', $configuration['mailObjectTemplate']['title']);
		$this->assertSame('{{preview}}', $configuration['mailObjectTemplate']['description']);
	}//end testATicketCanBeMadeFromAMail()

	/**
	 * The lead keeps listing `mail` and its template that takes the subject and the start of the mail.
	 *
	 * @return void
	 */
	public function testALeadCanBeMadeFromAMail(): void {
		$configuration = $this->configuration('lib/Settings/pipelinq_register.json', 'lead');

		$this->assertContains('mail', $configuration['linkedTypes']);
		$this->assertSame('{{subject}}', $configuration['mailObjectTemplate']['title']);
		$this->assertSame('{{preview}}', $configuration['mailObjectTemplate']['notes']);
	}//end testALeadCanBeMadeFromAMail()
}//end class
