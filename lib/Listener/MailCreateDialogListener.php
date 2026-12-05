<?php

/**
 * Pipelinq on Mail's page: offer pipelinq's own New ticket and New lead dialogs to OpenRegister's Mail panel.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\Util;
use Override;

/**
 * Loads the small script that offers pipelinq's create dialogs on Mail's page.
 *
 * OpenRegister's Mail panel opens an app's own create dialog for a schema when
 * the app offers one (window.OCA.OpenRegister.mailCreateDialogs), the same way
 * dossiq offers its New case dialog. The script only registers; the dialog's
 * code loads when the person presses "New Ticket from this mail" or "New Lead
 * from this mail", and with it pipelinq's translations, so the dialog reads
 * in the person's language. The page carries only the two section titles,
 * translated here: pipelinq's whole catalogue stays off every Mail page.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
 */
class MailCreateDialogListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IInitialState|null $initialState Carries the section titles to the page.
	 * @param IL10N|null         $l10n         pipelinq's translations, for those titles.
	 *
	 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function __construct(
		private readonly ?IInitialState $initialState=null,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Add the script to Mail's logged-in page.
	 *
	 * Guarded on the server's script pipeline: `Util::addScript` reaches into
	 * `OC\AppScriptDependency`, which a unit test process does not autoload.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) — Nextcloud Util API is static by design
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 * @spec openspec/changes/mail-entry-translations-on-demand/specs/mail-to-ticket-or-lead/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->rendersMailForASignedInUser(event: $event) === false) {
			return;
		}

		// The panel titles the two sections with them before anything loads the catalogue.
		$this->initialState?->provideInitialState(
			key: 'mailCreateTitles',
			data: [
				'ticket' => $this->l10n?->t('Ticket') ?? 'Ticket',
				'lead'   => $this->l10n?->t('Lead') ?? 'Lead',
			]
		);
		if (class_exists('OC\\AppScriptDependency') === false) {
			return;
		}

		// The "l10n" in the file name keeps core from adding pipelinq's catalogue
		// (Util::addScript skips a file named so); a dialog loads it when it opens.
		Util::addScript(application: AppIdentity::APP_ID, file: AppIdentity::APP_ID.'-mail-create-dialog-l10nOnDemand');
	}//end handle()

	/**
	 * Whether the event renders Mail's page for a signed-in user.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mail-to-ticket-or-lead/spec.md
	 */
	public function rendersMailForASignedInUser(Event $event): bool {
		return $event instanceof BeforeTemplateRenderedEvent
			&& $event->isLoggedIn() === true
			&& $event->getResponse()->getApp() === 'mail';
	}//end rendersMailForASignedInUser()
}//end class
