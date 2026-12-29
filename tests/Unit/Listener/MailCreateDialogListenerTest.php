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
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Pipelinq offers its New ticket and New lead dialogs on Mail's page, for a signed-in user, and nowhere else.
 */
#[CoversClass(\OCA\Pipelinq\Listener\MailCreateDialogListener::class)]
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
	/**
	 * Mail's page carries the two section titles in the reader's language, and no other page does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function testMailsPageCarriesTheTranslatedTitles(): void {
		$state = $this->createMock(originalClassName: IInitialState::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => ['Ticket' => 'Verzoek', 'Lead' => 'Kans'][$text] ?? $text);
		$state->expects($this->once())->method('provideInitialState')->with('mailCreateTitles', ['ticket' => 'Verzoek', 'lead' => 'Kans']);

		$listener = new MailCreateDialogListener(initialState: $state, l10n: $l10n);
		$listener->handle(event: $this->render(app: 'mail', loggedIn: true));
		$listener->handle(event: $this->render(app: 'pipelinq', loggedIn: true));
		$listener->handle(event: $this->render(app: 'mail', loggedIn: false));
	}//end testMailsPageCarriesTheTranslatedTitles()

	/**
	 * The script's file name keeps core from adding pipelinq's catalogue, and is the file webpack writes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function testTheScriptIsAddedWithoutTheCatalogue(): void {
		$php = (string)file_get_contents(dirname(__DIR__, 3).'/lib/Listener/MailCreateDialogListener.php');
		$this->assertStringContainsString(needle: "APP_ID.'-mail-create-dialog-l10nOnDemand'", haystack: $php);
		$this->assertStringNotContainsString(needle: 'addTranslations', haystack: $php);
		$this->assertStringContainsString(
			needle: "filename: appId + '-mail-create-dialog-l10nOnDemand.js'",
			haystack: (string)file_get_contents(dirname(__DIR__, 3).'/webpack.config.js')
		);
	}//end testTheScriptIsAddedWithoutTheCatalogue()
}//end class
