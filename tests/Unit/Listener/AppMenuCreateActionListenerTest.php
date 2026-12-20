<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\AppMenuCreateActionListener;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pipelinq declares New lead and New customer ticket as app-menu actions, each opening its own create dialog.
 *
 * @covers \OCA\Pipelinq\Listener\AppMenuCreateActionListener
 */
class AppMenuCreateActionListenerTest extends TestCase {

	/** @var INavigationManager&MockObject */
	private $navigation;

	/** @var IUserSession&MockObject */
	private $session;

	/** @var IAppManager&MockObject */
	private $apps;

	/**
	 * The listener with a URL generator that writes plain paths and an IL10N that marks translations.
	 *
	 * @return AppMenuCreateActionListener
	 */
	private function listener(): AppMenuCreateActionListener {
		$this->navigation = $this->createMock(originalClassName: INavigationManager::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
		$this->apps       = $this->createMock(originalClassName: IAppManager::class);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $args): string => '/index.php/apps/pipelinq/'.$args['path'].'#'.$route
		);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $file): string => "/apps/$app/img/$file");

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);

		return new AppMenuCreateActionListener(
			navigationManager: $this->navigation,
			urlGenerator: $urls,
			userSession: $this->session,
			appManager: $this->apps,
			l10n: $l10n
		);
	}//end listener()

	/**
	 * The two actions are type action, translated, and link to the page that opens the create dialog.
	 *
	 * @return void
	 */
	public function testTheTwoActionsOpenTheirCreateDialog(): void {
		$entries = $this->listener()->entries();

		$this->assertSame(expected: ['pipelinq-new-lead', 'pipelinq-new-ticket'], actual: array_column($entries, 'id'));
		$this->assertSame(expected: ['NL:New lead', 'NL:New customer ticket'], actual: array_column($entries, 'name'));
		$this->assertSame(
			expected: [
				'/index.php/apps/pipelinq/leads#pipelinq.dashboard.page?action=create',
				'/index.php/apps/pipelinq/tickets#pipelinq.dashboard.page?action=create',
			],
			actual: array_column($entries, 'href')
		);
		foreach ($entries as $entry) {
			$this->assertSame(expected: 'action', actual: $entry['type']);
			$this->assertSame(expected: 'pipelinq', actual: $entry['app']);
			$this->assertSame(expected: '/apps/pipelinq/img/app.svg', actual: $entry['icon']);
		}
	}//end testTheTwoActionsOpenTheirCreateDialog()

	/**
	 * A signed-in user who may use pipelinq gets both actions added.
	 *
	 * @return void
	 */
	public function testASignedInUserGetsBothActions(): void {
		$listener = $this->listener();
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->apps->method('isEnabledForUser')->with('pipelinq')->willReturn(true);

		$added = [];
		$this->navigation->expects($this->exactly(count: 2))->method('add')->willReturnCallback(
			static function ($entry) use (&$added): void {
				$added[] = $entry['id'];
			}
		);

		$listener->handle(new LoadAdditionalEntriesEvent());
		$this->assertSame(expected: ['pipelinq-new-lead', 'pipelinq-new-ticket'], actual: $added);
	}//end testASignedInUserGetsBothActions()

	/**
	 * No user, a user without pipelinq, or another event: nothing is added.
	 *
	 * @return void
	 */
	public function testNothingWithoutAUserWhoMayUsePipelinq(): void {
		$listener = $this->listener();
		$this->navigation->expects($this->never())->method('add');

		$this->session->method('getUser')->willReturnOnConsecutiveCalls(null, $this->createMock(originalClassName: IUser::class));
		$this->apps->method('isEnabledForUser')->willReturn(false);

		$listener->handle(new LoadAdditionalEntriesEvent());
		$listener->handle(new LoadAdditionalEntriesEvent());
		$listener->handle(new Event());
	}//end testNothingWithoutAUserWhoMayUsePipelinq()

	/**
	 * The registered event name is Nextcloud's load event.
	 *
	 * @return void
	 */
	public function testTheEventNameIsNextcloudsLoadEvent(): void {
		$this->assertSame(expected: LoadAdditionalEntriesEvent::class, actual: AppMenuCreateActionListener::EVENT);
	}//end testTheEventNameIsNextcloudsLoadEvent()
}//end class
