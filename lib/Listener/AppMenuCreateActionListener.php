<?php

/**
 * Pipelinq's create actions in Nextcloud's app menu: New lead and New customer ticket.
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
 * @spec openspec/specs/pipelinq-navigation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use Override;

/**
 * Declares pipelinq's create actions as Nextcloud 35 app-menu actions.
 *
 * Nextcloud 35 lists every navigation entry of type `action` in the app menu
 * (core's `navigationActions` initial state), and a theme such as Thematiq
 * reads the same list for its header "New" button. So an app declares what it
 * can create and no menu has to name the app. Each action opens pipelinq's own
 * create dialog: the index page opens it on `?action=create`.
 *
 * Listens to `OCP\Navigation\Events\LoadAdditionalEntriesEvent`, which the
 * navigation manager fires once, the first time a page asks for its entries.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/pipelinq-navigation/spec.md
 */
class AppMenuCreateActionListener implements IEventListener {

	/**
	 * The event this listener is registered for.
	 *
	 * A string, so registering it needs no Nextcloud class at registration time.
	 */
	public const EVENT = 'OCP\\Navigation\\Events\\LoadAdditionalEntriesEvent';

	/**
	 * The create actions: navigation id suffix, English label, the page that opens the dialog, and the order.
	 *
	 * The labels are literal so the backend catalogue keeps their keys.
	 *
	 * @var array<int, array{id: string, page: string, order: int}>
	 */
	private const ACTIONS = [
		['id' => 'new-lead', 'page' => 'leads', 'order' => 40],
		['id' => 'new-ticket', 'page' => 'tickets', 'order' => 41],
	];

	/**
	 * Constructor.
	 *
	 * @param INavigationManager $navigationManager Where the actions are added.
	 * @param IURLGenerator      $urlGenerator      Builds the page links and the icon path.
	 * @param IAppManager        $appManager        Whether pipelinq is enabled for the signed-in user.
	 * @param IL10N              $l10n              Pipelinq's translations, for the labels.
	 *
	 * @spec openspec/specs/pipelinq-navigation/spec.md
	 */
	public function __construct(
		private readonly INavigationManager $navigationManager,
		private readonly IURLGenerator $urlGenerator,
		private readonly IAppManager $appManager,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Add New lead and New customer ticket for a signed-in user who may use pipelinq.
	 *
	 * @param Event $event The navigation manager's load event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipelinq-navigation/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT) === false) {
			return;
		}

		// Core reads the actions only on a signed-in page (TemplateLayout's user
		// layout); the app manager checks the session user's groups itself.
		if ($this->appManager->isEnabledForUser(AppIdentity::APP_ID) === false) {
			return;
		}

		foreach ($this->entries() as $entry) {
			$this->navigationManager->add($entry);
		}
	}//end handle()

	/**
	 * The two app-menu actions, translated, with their links.
	 *
	 * @return array<int, array{id: string, app: string, type: string, order: int, href: string, name: string, icon: string}>
	 *
	 * @spec openspec/specs/pipelinq-navigation/spec.md
	 */
	public function entries(): array {
		$labels = [
			'new-lead'   => $this->l10n->t('New lead'),
			'new-ticket' => $this->l10n->t('New customer ticket'),
		];

		$entries = [];
		foreach (self::ACTIONS as $action) {
			$entries[] = $this->entry(action: $action, name: $labels[$action['id']]);
		}

		return $entries;
	}//end entries()

	/**
	 * One app-menu action: its id, link to the page that opens the create dialog, and the app icon.
	 *
	 * @param array{id: string, page: string, order: int} $action The action.
	 * @param string                                       $name   Its translated label.
	 *
	 * @return array{id: string, app: string, type: string, order: int, href: string, name: string, icon: string}
	 *
	 * @spec openspec/specs/pipelinq-navigation/spec.md
	 */
	private function entry(array $action, string $name): array {
		return [
			'id'    => AppIdentity::APP_ID.'-'.$action['id'],
			'app'   => AppIdentity::APP_ID,
			'type'  => 'action',
			'order' => $action['order'],
			'href'  => $this->urlGenerator->linkToRoute(AppIdentity::APP_ID.'.dashboard.page', ['path' => $action['page']]).'?action=create',
			'name'  => $name,
			'icon'  => $this->urlGenerator->imagePath(AppIdentity::APP_ID, 'app.svg'),
		];
	}//end entry()
}//end class
