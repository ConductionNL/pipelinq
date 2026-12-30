<?php

/**
 * Tail tests for ConfigFileLoaderService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A register file that is not JSON is refused with the parser's reason.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
class ConfigFileLoaderServiceTail2Test extends TestCase {

	/**
	 * The fake app root.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Remove the fake app root.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->root !== '') {
			@unlink($this->root . '/lib/Settings/pipelinq_register.json');
			@rmdir($this->root . '/lib/Settings');
			@rmdir($this->root . '/lib');
			@rmdir($this->root);
		}
	}//end tearDown()

	/**
	 * An unparsable register file throws instead of importing nothing.
	 *
	 * @return void
	 */
	public function testAnUnparsableRegisterFileIsRefused(): void {
		$this->root = sys_get_temp_dir() . '/pq-cfl-tail2-' . uniqid('', true);
		mkdir($this->root . '/lib/Settings', 0777, true);
		file_put_contents($this->root . '/lib/Settings/pipelinq_register.json', '{"components": ');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->root);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid JSON in configuration file: Syntax error');

		(new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
	}//end testAnUnparsableRegisterFileIsRefused()
}//end class
