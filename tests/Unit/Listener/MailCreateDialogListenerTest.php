<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\MailCreateDialogListener;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Pipelinq offers its New ticket and New lead dialogs on Mail's page, for a signed-in user, and nowhere else.
 *
 * @covers \OCA\Pipelinq\Listener\MailCreateDialogListener
 */
class MailCreateDialogListenerTest extends TestCase {

	/**
	 * A page render of an app, signed in or not.
	 *
	 * @param string $app      The app that renders.
	 * @param bool   $loggedIn Whether someone is signed in.
	 *
	 * @return BeforeTemplateRenderedEvent
	 */
	private function render(string $app, bool $loggedIn): BeforeTemplateRenderedEvent {
		return new BeforeTemplateRenderedEvent(loggedIn: $loggedIn, response: new TemplateResponse(appName: $app, templateName: 'main'));
	}//end render()

	/**
	 * Only Mail's page for a signed-in user gets the script.
	 *
	 * @return void
	 */
	public function testOnlyMailsPageForASignedInUser(): void {
		$listener = new MailCreateDialogListener();

		$this->assertTrue(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'mail', loggedIn: true)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'mail', loggedIn: false)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: $this->render(app: 'pipelinq', loggedIn: true)));
		$this->assertFalse(condition: $listener->rendersMailForASignedInUser(event: new Event()));
	}//end testOnlyMailsPageForASignedInUser()

	/**
	 * Another app's page, or Mail's login page, gets nothing and does not fail.
	 *
	 * @return void
	 */
	public function testItAddsNothingOutsideMailsPage(): void {
		$listener = new MailCreateDialogListener();
		$listener->handle(event: $this->render(app: 'pipelinq', loggedIn: true));
		$listener->handle(event: $this->render(app: 'mail', loggedIn: false));
		$listener->handle(event: new Event());
		$this->addToAssertionCount(count: 1);
	}//end testItAddsNothingOutsideMailsPage()
}//end class
