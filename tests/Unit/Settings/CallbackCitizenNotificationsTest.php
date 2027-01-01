<?php

/**
 * The citizen hears about their callback request by e-mail.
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
 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#requirement-citizen-status-notification
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The crmTask schema, as OpenRegister's import composes it, carries three
 * e-mail rules to the client's address: scheduled, attempted, completed.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class CallbackCitizenNotificationsTest extends TestCase {

	private const RULES = ['callbackScheduledCitizen', 'callbackAttemptedCitizen', 'callbackCompletedCitizen'];

	/**
	 * The task schema's notification rules as the import composes them.
	 *
	 * @return array<string, mixed> The rules by name.
	 */
	private function rules(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$rules = ($register['components']['schemas']['crmTask']['x-openregister-notifications'] ?? null);
		$this->assertIsArray($rules, 'The task rules were not read.');

		return $rules;
	}//end rules()

	/**
	 * Each rule mails the client's address and ships switched off.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#scenario-the-rules-ship-switched-off
	 *
	 * @return void
	 */
	public function testEachRuleMailsTheClientAndShipsSwitchedOff(): void {
		$rules = $this->rules();
		foreach (self::RULES as $name) {
			$this->assertArrayHasKey($name, $rules);
			$this->assertSame(['email'], $rules[$name]['channels'], $name);
			$this->assertSame([['kind' => 'email', 'field' => 'clientId.email']], $rules[$name]['recipients'], $name);
			$this->assertFalse($rules[$name]['enabled'], $name);
		}
	}//end testEachRuleMailsTheClientAndShipsSwitchedOff()

	/**
	 * Scheduled and completed fire for callback requests only; attempted for an unsuccessful attempt.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#scenario-notify-citizen-that-callback-is-completed
	 *
	 * @return void
	 */
	public function testTheTriggersNameTheirMoment(): void {
		$rules = $this->rules();
		$callbacksOnly = ['field' => 'type', 'value' => 'callbackRequest'];

		$this->assertSame('created', $rules['callbackScheduledCitizen']['trigger']['type']);
		$this->assertSame($callbacksOnly, $rules['callbackScheduledCitizen']['trigger']['filter']);
		$completed = ['field' => 'status', 'operator' => 'equals', 'value' => 'completed'];
		$this->assertSame($completed, $rules['callbackCompletedCitizen']['trigger']['condition']);
		$this->assertSame($callbacksOnly, $rules['callbackCompletedCitizen']['trigger']['filter']);
		$this->assertSame(['field' => 'lastAttemptAt', 'operator' => 'changed'], $rules['callbackAttemptedCitizen']['trigger']['condition']);
		$this->assertContains('niet_bereikbaar', $rules['callbackAttemptedCitizen']['trigger']['filter']['values']);
	}//end testTheTriggersNameTheirMoment()

	/**
	 * No message names the agent, the department or the priority.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#scenario-notify-citizen-that-callback-is-scheduled
	 *
	 * @return void
	 */
	public function testNoMessageCarriesInternalDetails(): void {
		$rules = $this->rules();
		foreach (self::RULES as $name) {
			$text = json_encode([$rules[$name]['subject'], $rules[$name]['message']]);
			foreach (['assigneeUserId', 'assigneeGroupId', 'priority', 'createdBy', 'description', 'resultText'] as $internal) {
				$this->assertStringNotContainsString('{{' . $internal . '}}', (string) $text, $name);
			}
		}

		$this->assertStringContainsString('{{preferredTimeSlot}}', $rules['callbackScheduledCitizen']['message']['nl']);
	}//end testNoMessageCarriesInternalDetails()

	/**
	 * Every message names the request's reference, in Dutch and English, so the citizen sees one number throughout.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#requirement-citizen-status-notification
	 *
	 * @return void
	 */
	public function testEveryMessageCarriesTheReferenceNumber(): void {
		$rules = $this->rules();
		foreach (self::RULES as $name) {
			foreach (['nl', 'en'] as $language) {
				$this->assertStringContainsString('{{_reference}}', $rules[$name]['message'][$language], $name . ' ' . $language);
			}
		}
	}//end testEveryMessageCarriesTheReferenceNumber()

	/**
	 * The fragment sorts last, so its crmTask version is the one the import keeps; it must not take the schema back.
	 *
	 * @spec openspec/changes/callback-citizen-notifications/specs/callback-management/spec.md#requirement-citizen-status-notification
	 *
	 * @return void
	 */
	public function testTheTaskSchemaVersionIsNotTakenBack(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$merged   = (string) $register['components']['schemas']['crmTask']['version'];

		$fragments = glob(dirname(__DIR__, 3).'/lib/Settings/register.d/*.json');
		$this->assertNotEmpty($fragments);
		foreach ($fragments as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$declared = ($fragment['components']['schemas']['crmTask']['version'] ?? null);
			if ($declared === null) {
				continue;
			}

			$this->assertTrue(version_compare($merged, (string) $declared, '>='), basename($file).' declares crmTask '.$declared.' above the merged '.$merged);
		}
	}//end testTheTaskSchemaVersionIsNotTakenBack()
}//end class
