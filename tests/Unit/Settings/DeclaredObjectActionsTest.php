<?php

/**
 * Pipelinq declared object actions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The merged register declares the verbs that used to be bespoke routes.
 *
 * @spec openregister:openspec/changes/object-actions-declared-and-run/tasks.md#5.4
 */
class DeclaredObjectActionsTest extends TestCase {

	/**
	 * The merged register's schemas.
	 *
	 * @return array<string, mixed>
	 */
	private function schemas(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		return (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'];
	}//end schemas()

	/**
	 * A ticket declares assign-to-me as a self-assign of its assignee, granted to the staff.
	 *
	 * @return void
	 */
	public function testTicketDeclaresAssignToMe(): void {
		$ticket = $this->schemas()['ticket'];
		$action = $ticket['configuration']['x-openregister-action']['assign-to-me'];

		self::assertSame(expected: ['field' => 'assignee'], actual: $action['selfAssign']);
		self::assertArrayHasKey(key: 'assignee', array: $ticket['properties']);
		self::assertContains(needle: 'sales', haystack: $ticket['authorization']['assign-to-me']);
		self::assertContains(needle: 'sales', haystack: $ticket['authorization']['update'], message: 'the existing grants stay');
	}//end testTicketDeclaresAssignToMe()

	/**
	 * An article declares publish as its lifecycle's own publish move.
	 *
	 * @return void
	 */
	public function testArticleDeclaresPublishAsItsTransition(): void {
		$article = $this->schemas()['article'];

		self::assertSame(expected: 'publish', actual: $article['configuration']['x-openregister-action']['publish']['transition']);
		self::assertArrayHasKey(key: 'publish', array: $article['x-openregister-lifecycle']['transitions']);
		self::assertArrayHasKey(key: 'objectNameField', array: $article['configuration'], message: 'the article configuration keeps its keys');
	}//end testArticleDeclaresPublishAsItsTransition()
}//end class
