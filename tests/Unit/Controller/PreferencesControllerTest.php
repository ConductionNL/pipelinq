<?php

/**
 * Unit tests for PreferencesController.
 *
 * Verifies the wire contract of the generic per-user preference endpoints:
 *   - Both actions demand an authenticated user (401 otherwise).
 *   - The stored key is ALWAYS namespaced to the calling user's UID and to the
 *     `pref_` prefix, so a caller cannot address another user's preference nor
 *     an app-config key by choosing the `{key}` path segment.
 *   - A key that sanitises to nothing is rejected with 400.
 *   - The response body is the documented `{value: string|null}` envelope.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PreferencesController;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PreferencesController.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class PreferencesControllerTest extends TestCase {

	private PreferencesController $controller;

	/**
	 * @var IConfig&MockObject
	 */
	private IConfig $config;

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	protected function setUp(): void {
		$this->config = $this->createMock(IConfig::class);
		$this->session = $this->createMock(IUserSession::class);

		$this->controller = new PreferencesController($this->createMock(IRequest::class),
			$this->config,
			$this->session,
		);
	}//end setUp()

	/**
	 * Make the session resolve to a user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function loginAs(string $uid = 'alice'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end loginAs()

	/**
	 * A controller whose app config answers the walkthrough autostart setting.
	 *
	 * @param string $autostart The stored `walkthrough_autostart` value.
	 * @param string $version   The installed app version.
	 *
	 * @return PreferencesController The controller.
	 */
	private function controllerWithAutostart(string $autostart, string $version = '1.4.2'): PreferencesController {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($autostart): string {
				if ($app === 'pipelinq' && $key === 'walkthrough_autostart') {
					return $autostart;
				}

				return $default;
			}
		);
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppVersion')->willReturn($version);

		return new PreferencesController($this->createMock(IRequest::class),
			$this->config,
			$this->session,
			$appConfig,
			$appManager,
		);
	}//end controllerWithAutostart()

	// ---- carried preferences -----------------------------------------------

	/**
	 * Every stored `pref_` value comes back under its stored key; other keys and empty values do not.
	 *
	 * @return void
	 */
	public function testStoredPreferencesListsTheUsersPrefValues(): void {
		$this->loginAs(uid: 'alice');
		$this->config->expects($this->once())->method('getUserKeys')->with('alice', 'pipelinq')
			->willReturn(['pref_columnstickets', 'pref_cnsavedviewmenu', 'pref_emptied', 'some_other_setting']);
		$this->config->method('getUserValue')->willReturnMap([
			['alice', 'pipelinq', 'pref_columnstickets', '', '{"columns":["title"]}'],
			['alice', 'pipelinq', 'pref_cnsavedviewmenu', '', '[]'],
			['alice', 'pipelinq', 'pref_emptied', '', ''],
		]);

		$this->assertSame(
			expected: ['columnstickets' => '{"columns":["title"]}', 'cnsavedviewmenu' => '[]'],
			actual: $this->controller->storedPreferences()
		);
	}//end testStoredPreferencesListsTheUsersPrefValues()

	/**
	 * A stored key the endpoint could never have written (unsafe characters, or a bare prefix) is not carried.
	 *
	 * @return void
	 */
	public function testStoredPreferencesSkipKeysTheEndpointCannotStore(): void {
		$this->loginAs(uid: 'alice');
		$this->config->method('getUserKeys')->willReturn(['pref_Bad_Key', 'pref_', 'pref_columnstickets']);
		$this->config->method('getUserValue')->willReturnMap([
			['alice', 'pipelinq', 'pref_Bad_Key', '', 'x'],
			['alice', 'pipelinq', 'pref_', '', 'y'],
			['alice', 'pipelinq', 'pref_columnstickets', '', 'z'],
		]);

		$this->assertSame(expected: ['columnstickets' => 'z'], actual: $this->controller->storedPreferences());
	}//end testStoredPreferencesSkipKeysTheEndpointCannotStore()

	/**
	 * A carried answer and a fetched one agree on the walkthrough-seen fallback when autostart is off.
	 *
	 * @return void
	 */
	public function testStoredPreferencesApplyTheWalkthroughFallback(): void {
		$this->loginAs(uid: 'alice');
		$this->config->method('getUserKeys')->willReturn([]);

		$this->assertSame(
			expected: ['walkthroughseenversion' => '1.4.2'],
			actual: $this->controllerWithAutostart(autostart: 'false')->storedPreferences()
		);
	}//end testStoredPreferencesApplyTheWalkthroughFallback()

	/**
	 * Signed out, nothing is carried.
	 *
	 * @return void
	 */
	public function testStoredPreferencesNeedASignedInUser(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->config->expects($this->never())->method('getUserKeys');

		$this->assertNull(actual: $this->controller->storedPreferences());
	}//end testStoredPreferencesNeedASignedInUser()

	// ---- walkthrough autostart ---------------------------------------------

	/**
	 * With autostart off, a user who never saw the tour reads the installed version as seen.
	 *
	 * @return void
	 */
	public function testWalkthroughSeenReadsInstalledVersionWhenAutostartIsOff(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturn('');
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controllerWithAutostart(autostart: 'false')->getPreference(key: 'walkthrough_seen_version');

		$this->assertSame(['value' => '1.4.2'], $response->getData());
	}//end testWalkthroughSeenReadsInstalledVersionWhenAutostartIsOff()

	/**
	 * With autostart on (the default), a fresh user still reads null and gets the first-visit tour.
	 *
	 * @return void
	 */
	public function testWalkthroughSeenStaysNullWhenAutostartIsOn(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturn('');

		$response = $this->controllerWithAutostart(autostart: 'true')->getPreference(key: 'walkthrough_seen_version');

		$this->assertNull($response->getData()['value']);
	}//end testWalkthroughSeenStaysNullWhenAutostartIsOn()

	/**
	 * With autostart off but no installed version known, the tour starts as usual.
	 *
	 * @return void
	 */
	public function testWalkthroughSeenStaysNullWithoutAnInstalledVersion(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturn('');

		$response = $this->controllerWithAutostart(autostart: 'false', version: '')->getPreference(key: 'walkthrough_seen_version');

		$this->assertNull($response->getData()['value']);
	}//end testWalkthroughSeenStaysNullWithoutAnInstalledVersion()

	/**
	 * A stored seen version wins over the setting, and other keys never read it.
	 *
	 * @return void
	 */
	public function testAutostartOffLeavesStoredAndOtherKeysAlone(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturnMap([
			['alice', 'pipelinq', 'pref_walkthroughseenversion', '', '1.0.0'],
			['alice', 'pipelinq', 'pref_support-seen', '', ''],
		]);
		$controller = $this->controllerWithAutostart(autostart: 'false');

		$this->assertSame(['value' => '1.0.0'], $controller->getPreference(key: 'walkthrough_seen_version')->getData());
		$this->assertNull($controller->getPreference(key: 'support-seen')->getData()['value']);
	}//end testAutostartOffLeavesStoredAndOtherKeysAlone()

	// ---- getPreference -----------------------------------------------------

	/**
	 * @return void
	 */
	public function testGetPreferenceRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->config->expects($this->never())->method('getUserValue');

		$response = $this->controller->getPreference(key: 'support-seen');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Not logged in', $response->getData()['message']);
	}//end testGetPreferenceRequiresAuthentication()

	/**
	 * @return void
	 */
	public function testGetPreferenceReturnsStoredValue(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturn('2026-08-11');

		$response = $this->controller->getPreference(key: 'support-seen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['value' => '2026-08-11'], $response->getData());
	}//end testGetPreferenceReturnsStoredValue()

	/**
	 * An unset preference reads back as an explicit null, not an empty string.
	 *
	 * @return void
	 */
	public function testGetPreferenceReturnsNullWhenUnset(): void {
		$this->loginAs();
		$this->config->method('getUserValue')->willReturn('');

		$response = $this->controller->getPreference(key: 'support-seen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('value', $response->getData());
		$this->assertNull($response->getData()['value']);
	}//end testGetPreferenceReturnsNullWhenUnset()

	/**
	 * The read is scoped to the SESSION user and to the `pref_` namespace —
	 * the client-supplied key can never select another user's value nor an
	 * unprefixed Nextcloud user value.
	 *
	 * @return void
	 */
	public function testGetPreferenceIsScopedToCallingUserAndPrefNamespace(): void {
		$this->loginAs(uid: 'alice');

		$this->config->expects($this->once())
			->method('getUserValue')
			->with('alice', 'pipelinq', 'pref_supportseen', '')
			->willReturn('yes');

		$response = $this->controller->getPreference(key: 'support_seen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('yes', $response->getData()['value']);
	}//end testGetPreferenceIsScopedToCallingUserAndPrefNamespace()

	/**
	 * A traversal-shaped key cannot escape the `pref_` namespace: the unsafe
	 * characters are stripped and the remainder is still prefixed.
	 *
	 * @return void
	 */
	public function testGetPreferenceCannotEscapeThePrefNamespace(): void {
		$this->loginAs(uid: 'alice');

		$observed = '';
		$this->config->method('getUserValue')
			->willReturnCallback(
				function (string $userId, string $appName, string $key, string $default) use (&$observed): string {
					$observed = $key;
					return $default;
				}
			);

		$this->controller->getPreference(key: '../../core/lastupdatedat');

		$this->assertStringStartsWith('pref_', $observed);
		$this->assertSame('pref_corelastupdatedat', $observed);
	}//end testGetPreferenceCannotEscapeThePrefNamespace()

	/**
	 * @return void
	 */
	public function testGetPreferenceRejectsKeyWithNoSafeCharacters(): void {
		$this->loginAs();
		$this->config->expects($this->never())->method('getUserValue');

		$response = $this->controller->getPreference(key: '///');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Invalid key', $response->getData()['message']);
	}//end testGetPreferenceRejectsKeyWithNoSafeCharacters()

	// ---- setPreference -----------------------------------------------------

	/**
	 * @return void
	 */
	public function testSetPreferenceRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller->setPreference(key: 'support-seen', value: 'x');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Not logged in', $response->getData()['message']);
	}//end testSetPreferenceRequiresAuthentication()

	/**
	 * @return void
	 */
	public function testSetPreferenceRejectsKeyWithNoSafeCharacters(): void {
		$this->loginAs();
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller->setPreference(key: '@@@', value: 'x');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Invalid key', $response->getData()['message']);
	}//end testSetPreferenceRejectsKeyWithNoSafeCharacters()

	/**
	 * The write lands on the CALLING user's value only.
	 *
	 * @return void
	 */
	public function testSetPreferenceWritesOnlyToTheCallingUsersValue(): void {
		$this->loginAs(uid: 'alice');

		$this->config->expects($this->once())
			->method('setUserValue')
			->with('alice', 'pipelinq', 'pref_support-seen', 'yes');

		$response = $this->controller->setPreference(key: 'support-seen', value: 'yes');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['value' => 'yes'], $response->getData());
	}//end testSetPreferenceWritesOnlyToTheCallingUsersValue()

	/**
	 * A key that collides with an app-config key still writes a per-USER
	 * value under the `pref_` prefix — never the instance-wide app config.
	 *
	 * @return void
	 */
	public function testSetPreferenceCannotReachAnAppConfigKey(): void {
		$this->loginAs(uid: 'mallory');

		$this->config->expects($this->never())->method('setAppValue');
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('mallory', 'pipelinq', 'pref_register', 'hijacked');

		$response = $this->controller->setPreference(key: 'register', value: 'hijacked');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('hijacked', $response->getData()['value']);
	}//end testSetPreferenceCannotReachAnAppConfigKey()

	/**
	 * @return void
	 */
	public function testSetPreferenceWithEmptyValueDeletesAndReturnsNull(): void {
		$this->loginAs(uid: 'alice');

		$this->config->expects($this->once())
			->method('deleteUserValue')
			->with('alice', 'pipelinq', 'pref_support-seen');
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller->setPreference(key: 'support-seen', value: '');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('value', $response->getData());
		$this->assertNull($response->getData()['value']);
	}//end testSetPreferenceWithEmptyValueDeletesAndReturnsNull()

	/**
	 * Documents the observable consequence of stripping (rather than
	 * rejecting) unsafe characters: two DIFFERENT client keys are stored under
	 * ONE storage key, so the second write silently overwrites the first.
	 *
	 * @return void
	 */
	public function testDistinctClientKeysCollapseOntoOneStorageKey(): void {
		$this->loginAs(uid: 'alice');

		$keys = [];
		$this->config->method('setUserValue')
			->willReturnCallback(
				function (string $userId, string $appName, string $key, string $value) use (&$keys): void {
					$keys[] = $key;
				}
			);

		$this->controller->setPreference(key: 'a.b', value: 'first');
		$this->controller->setPreference(key: 'a/b', value: 'second');

		$this->assertSame(['pref_ab', 'pref_ab'], $keys);
	}//end testDistinctClientKeysCollapseOntoOneStorageKey()
}//end class
