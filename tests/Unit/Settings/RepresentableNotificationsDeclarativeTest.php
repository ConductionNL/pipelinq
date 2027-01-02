<?php

/**
 * Representable CRM notifications are declared in the register, not coded.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\NotificationService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Scenario "Representable notifications are declarative": a notification whose trigger is
 * an object create or lifecycle transition and whose recipients are a group, an assignee
 * field or the object ACL is an `x-openregister-notifications` rule in the register, and
 * NotificationService gains no imperative method for it.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
class RepresentableNotificationsDeclarativeTest extends TestCase {
	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * The directed notifications that stay imperative (OR cannot express the self-action
	 * suppression nor the per-category opt-out), plus the constructor and the sender.
	 */
	private const IMPERATIVE_METHODS = [
		'__construct',
		'notifyAssignment',
		'notifyReassignedAway',
		'notifyTaskCompleted',
		'notifyTaskAssigned',
		'notifyTaskReassigned',
		'notifyTaskExpired',
		'notifyStageChange',
		'notifyStatusChange',
		'notifyNoteAdded',
		'sendNotification',
	];

	/**
	 * The merged register schemas, as ConfigFileLoaderService merges the base file and fragments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemas(): array {
		$merge = new ReflectionMethod(ConfigFileLoaderService::class, 'deepMergeConfig');
		$merge->setAccessible(true);

		$config = json_decode((string)file_get_contents(self::APP_ROOT . '/lib/Settings/pipelinq_register.json'), true);
		$fragments = glob(self::APP_ROOT . '/lib/Settings/register.d/*.json');
		sort($fragments);
		foreach ($fragments as $file) {
			$fragment = json_decode((string)file_get_contents($file), true);
			unset($fragment['_meta']);
			$config = $merge->invoke(null, $config, $fragment, '');
		}

		return $config['components']['schemas'];
	}//end schemas()

	/**
	 * A new lead, a new contact and a completed task are rules in the register with a group or field recipient.
	 *
	 * @return void
	 */
	public function testCreateAndTransitionNotificationsAreRegisterRules(): void {
		$schemas = $this->schemas();

		$expected = [
			['lead', 'newLead', 'created'],
			['contact', 'newContact', 'created'],
			['ticket', 'newTicket', 'created'],
			['crmTask', 'taskCompleted', 'transition'],
			['salesContract', 'contractExpiring', 'transition'],
		];
		foreach ($expected as [$schema, $rule, $type]) {
			$declared = $schemas[$schema]['x-openregister-notifications'][$rule] ?? null;
			$this->assertIsArray($declared, "$schema must declare the $rule notification");
			$this->assertSame($type, $declared['trigger']['type'], "$rule triggers on $type");
			$this->assertNotEmpty($declared['recipients'], "$rule names its recipients");
			foreach ($declared['recipients'] as $recipient) {
				$this->assertContains(
					$recipient['kind'],
					['groups', 'field'],
					"$rule addresses a group or an assignee field"
				);
			}
		}
	}//end testCreateAndTransitionNotificationsAreRegisterRules()

	/**
	 * NotificationService holds only the imperative methods, so a declarative notification adds none.
	 *
	 * @return void
	 */
	public function testNotificationServiceHasNoMethodForADeclarativeNotification(): void {
		$methods = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(NotificationService::class))->getMethods(ReflectionMethod::IS_PUBLIC)
		);

		$this->assertSame([], array_values(array_diff($methods, self::IMPERATIVE_METHODS)));
		foreach (['notifyNewLead', 'notifyNewContact', 'notifyNewTicket', 'notifyLeadWon', 'notifyLeadLost'] as $declared) {
			$this->assertNotContains($declared, $methods);
		}
	}//end testNotificationServiceHasNoMethodForADeclarativeNotification()
}//end class
