<?php

/**
 * The split between declared notification rules and the imperative dispatcher.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\NotificationService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A notification whose trigger is an object create or a lifecycle transition and
 * whose recipients are a group, an assignee field or the object ACL is declared
 * as an `x-openregister-notifications` rule. The imperative NotificationService
 * keeps only the dispatchers that behaviour the engine cannot express, so a new
 * public method on it fails here until its need is recorded.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class NotificationDeclarationSplitTest extends TestCase {

	/**
	 * The imperative dispatchers that stay, each for a behaviour the engine cannot
	 * express (actor suppression, the per-category opt-out, the audit-ledger guard).
	 *
	 * @var array<int, string>
	 */
	private const IMPERATIVE_DISPATCHERS = [
		'notifyAssignment',
		'notifyNoteAdded',
		'notifyReassignedAway',
		'notifyStageChange',
		'notifyStatusChange',
		'notifyTaskAssigned',
		'notifyTaskCompleted',
		'notifyTaskExpired',
		'notifyTaskReassigned',
		'sendNotification',
	];

	/**
	 * The register carries declared rules for group and field recipients, and the
	 * imperative service has no dispatcher beyond the recorded ones.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notifications-activity/spec.md#scenario-representable-notifications-are-declarative
	 */
	public function testRepresentableNotificationsAreDeclared(): void {
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();

		$kinds = [];
		$triggers = [];
		foreach (($register['components']['schemas'] ?? []) as $schema) {
			foreach (($schema['x-openregister-notifications'] ?? []) as $rule) {
				$triggers[] = (string)($rule['trigger']['type'] ?? '');
				foreach (($rule['recipients'] ?? []) as $recipient) {
					$kinds[] = (string)($recipient['kind'] ?? '');
				}
			}
		}

		$this->assertContains('groups', $kinds, 'a group recipient is a declared rule');
		$this->assertContains('field', $kinds, 'an assignee field recipient is a declared rule');
		$this->assertContains('created', $triggers, 'an object create is a declared rule');
		$this->assertContains('transition', $triggers, 'a lifecycle transition is a declared rule');

		$public = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			array_filter(
				(new ReflectionClass(NotificationService::class))->getMethods(ReflectionMethod::IS_PUBLIC),
				static fn (ReflectionMethod $method): bool => $method->isConstructor() === false
			)
		);
		sort($public);

		$this->assertSame(
			self::IMPERATIVE_DISPATCHERS,
			array_values($public),
			'A new public NotificationService method must be a declared x-openregister-notifications rule unless the engine cannot express it'
		);
	}//end testRepresentableNotificationsAreDeclared()
}//end class
