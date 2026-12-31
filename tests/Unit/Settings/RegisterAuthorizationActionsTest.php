<?php

/**
 * Every authorization action the register names is one OpenRegister is known to accept.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * OpenRegister refuses a whole schema whose authorization names an action it does
 * not know, and the rest of the import goes on, so `occ app:enable pipelinq` still
 * reports success. That is how `lead` and `ticket` went missing from the conduction
 * demo, whose OpenRegister was older than the `noteAs` right (pipelinq#6562).
 *
 * This test makes a new action a deliberate step: add it to KNOWN_ACTIONS with the
 * first OpenRegister that accepts it, and move every demo pin that is older
 * (workspace-demo `demos/<demo>/apps.env`, OPENREGISTER_REF) in the same change.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class RegisterAuthorizationActionsTest extends TestCase {
	/**
	 * The actions the register may name, each with the oldest OpenRegister known to accept it.
	 *
	 * The CRUD verbs, OpenRegister's governed verbs and the verbs apps declare
	 * (`assign-to-me` and the two conversions) are all accepted by 2.2.0-beta.4;
	 * `noteAs` is not, and is accepted by 2.2.0-beta.23.
	 *
	 * @var array<string, string>
	 */
	private const KNOWN_ACTIONS = [
		'read'                   => '2.2.0-beta.4',
		'create'                 => '2.2.0-beta.4',
		'update'                 => '2.2.0-beta.4',
		'delete'                 => '2.2.0-beta.4',
		'destroy'                => '2.2.0-beta.4',
		'list'                   => '2.2.0-beta.4',
		'export'                 => '2.2.0-beta.4',
		'manage'                 => '2.2.0-beta.4',
		'assign'                 => '2.2.0-beta.4',
		'readFiles'              => '2.2.0-beta.4',
		'addFiles'               => '2.2.0-beta.4',
		'deleteFiles'            => '2.2.0-beta.4',
		'readGrants'             => '2.2.0-beta.4',
		'assign-to-me'           => '2.2.0-beta.4',
		'convert-to-case'        => '2.2.0-beta.4',
		'convert-to-woo-request' => '2.2.0-beta.4',
		'noteAs'                 => '2.2.0-beta.23',
	];

	/**
	 * Authorization keys that are settings, not actions; OpenRegister skips them.
	 *
	 * @var string[]
	 */
	private const CONTROL_KEYS = ['inheritFromPublic', 'scope'];

	/**
	 * Every action in the merged register (base file and register.d fragments) is a known one.
	 *
	 * @return void
	 */
	public function testEveryAuthorizationActionIsKnown(): void {
		$actions = $this->actionsBySchema();

		$this->assertNotEmpty(actual: $actions, message: 'the register declares authorization rules');

		$unknown = [];
		foreach ($actions as $schema => $names) {
			foreach (array_diff($names, array_keys(self::KNOWN_ACTIONS), self::CONTROL_KEYS) as $name) {
				$unknown[] = "{$schema}: {$name}";
			}
		}

		$this->assertSame(expected: [], actual: $unknown, message: 'add each new action to KNOWN_ACTIONS and move older demo pins');
	}//end testEveryAuthorizationActionIsKnown()

	/**
	 * The schemas behind pipelinq#6562 still carry the right that needs 2.2.0-beta.23.
	 *
	 * @return void
	 */
	public function testLeadAndTicketNeedTheNoteAsRelease(): void {
		$actions = $this->actionsBySchema();

		$this->assertContains(needle: 'noteAs', haystack: ($actions['lead'] ?? []));
		$this->assertContains(needle: 'noteAs', haystack: ($actions['ticket'] ?? []));
		$this->assertSame(expected: '2.2.0-beta.23', actual: self::KNOWN_ACTIONS['noteAs']);
	}//end testLeadAndTicketNeedTheNoteAsRelease()

	/**
	 * The authorization action names of each schema of the merged register.
	 *
	 * @return array<string, string[]>
	 */
	private function actionsBySchema(): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$schemas = ((new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile()['components']['schemas'] ?? []);

		$actions = [];
		foreach ($schemas as $slug => $schema) {
			$authorization = ($schema['authorization'] ?? []);
			if (is_array($authorization) === true && $authorization !== []) {
				$actions[(string) $slug] = array_map('strval', array_keys($authorization));
			}
		}

		return $actions;
	}//end actionsBySchema()
}//end class
