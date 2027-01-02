<?php

/**
 * Tests for the OpenRegister autoload prelude.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\AppInfo;

use OCA\Pipelinq\AppInfo\OpenRegisterAutoloader;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The prelude must work on Nextcloud 35, which removed the private
 * `OC_App::registerAutoloading()` it used to call, so it may only use public
 * API and plain PHP — and it must never throw.
 */
class OpenRegisterAutoloaderTest extends TestCase {

	/**
	 * Temporary fake openregister app directory.
	 *
	 * @var string
	 */
	private string $appPath;

	protected function setUp(): void {
		parent::setUp();
		$this->appPath = sys_get_temp_dir().'/pipelinq-or-'.bin2hex(random_bytes(4));
		mkdir($this->appPath.'/lib/Nc35Fake', 0777, true);
		file_put_contents(
			$this->appPath.'/lib/Nc35Fake/Probe.php',
			"<?php\nnamespace OCA\\OpenRegister\\Nc35Fake;\nfinal class Probe {}\n"
		);

	}//end setUp()

	protected function tearDown(): void {
		OpenRegisterAutoloader::unregister();
		@unlink($this->appPath.'/lib/Nc35Fake/Probe.php');
		@rmdir($this->appPath.'/lib/Nc35Fake');
		@rmdir($this->appPath.'/lib');
		@rmdir($this->appPath);
		parent::tearDown();

	}//end tearDown()

	public function testSourceUsesNoPrivateOcAppApi(): void {
		$source = (string) file_get_contents(__DIR__.'/../../../lib/AppInfo/OpenRegisterAutoloader.php');
		$code   = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);
		$this->assertStringNotContainsString('OC_App', $code);

	}//end testSourceUsesNoPrivateOcAppApi()

	public function testRegistersPsr4PrefixWhenEnabled(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->atLeastOnce())->method('isEnabledForAnyone')->with('openregister')->willReturn(true);
		$appManager->expects($this->atLeastOnce())->method('getAppPath')->with('openregister')->willReturn($this->appPath.'/');

		$this->assertTrue(OpenRegisterAutoloader::register(appManager: $appManager));
		$this->assertTrue(OpenRegisterAutoloader::register(appManager: $appManager));
		$this->assertTrue(class_exists('OCA\\OpenRegister\\Nc35Fake\\Probe'));

	}//end testRegistersPsr4PrefixWhenEnabled()

	public function testReturnsFalseWhenDisabled(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturn(false);
		$appManager->expects($this->never())->method('getAppPath');

		$this->assertFalse(OpenRegisterAutoloader::register(appManager: $appManager));

	}//end testReturnsFalseWhenDisabled()

	/**
	 * An app path without a lib directory registers nothing.
	 *
	 * @return void
	 */
	public function testReturnsFalseWhenTheAppHasNoLibDirectory(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willReturn(true);
		$appManager->expects($this->once())->method('getAppPath')->with('openregister')->willReturn($this->appPath.'/lib/Nc35Fake');

		$this->assertFalse(OpenRegisterAutoloader::register(appManager: $appManager));

	}//end testReturnsFalseWhenTheAppHasNoLibDirectory()

	public function testNeverThrows(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForAnyone')->willThrowException(new \RuntimeException('boom'));

		$this->assertFalse(OpenRegisterAutoloader::register(appManager: $appManager));

	}//end testNeverThrows()

	public function testClassFileOnlyAnswersForOpenRegister(): void {
		$this->assertSame(
			'/x/lib/Db/Schema.php',
			OpenRegisterAutoloader::classFile(appPath: '/x', class: 'OCA\\OpenRegister\\Db\\Schema')
		);
		$this->assertNull(OpenRegisterAutoloader::classFile(appPath: '/x', class: 'OCA\\Pipelinq\\Foo'));
		$this->assertNull(OpenRegisterAutoloader::classFile(appPath: '/x', class: 'OCA\\OpenRegister\\'));

	}//end testClassFileOnlyAnswersForOpenRegister()
}//end class
