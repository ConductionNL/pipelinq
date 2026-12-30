<?php

/**
 * Pins how ConfigFileLoaderService resolves, reads and parses the register file.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The register file is found through the app path, parsed, and refused when
 * missing or not JSON.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
class ConfigFileLoaderParsingContractTest extends TestCase {

	/**
	 * The fake app root, empty for none.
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
	 * A service whose app path for `pipelinq` is a fake root holding the
	 * given register file content (null: no file).
	 *
	 * @param string|null $content The raw register file content.
	 *
	 * @return ConfigFileLoaderService The service.
	 */
	private function serviceWithFile(?string $content): ConfigFileLoaderService {
		$this->root = sys_get_temp_dir() . '/pq-cfl-parse-' . uniqid(prefix: '', more_entropy: true);
		mkdir(directory: $this->root . '/lib/Settings', permissions: 0777, recursive: true);
		if ($content !== null) {
			file_put_contents(filename: $this->root . '/lib/Settings/pipelinq_register.json', data: $content);
		}

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->expects($this->once())
			->method('getAppPath')
			->with('pipelinq')
			->willReturn($this->root);

		return new ConfigFileLoaderService(appManager: $appManager);
	}//end serviceWithFile()

	/**
	 * The file is located through IAppManager::getAppPath('pipelinq') and its
	 * parsed array is returned.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file-format-compliance
	 *
	 * @return void
	 */
	public function testTheParsedFileIsReturnedFromTheAppPath(): void {
		$service = $this->serviceWithFile(content: '{"x-openregister":{"app":"pipelinq"},"components":{"schemas":{}}}');

		$this->assertSame(
			expected: ['x-openregister' => ['app' => 'pipelinq'], 'components' => ['schemas' => []]],
			actual: $service->loadConfigurationFile()
		);
	}//end testTheParsedFileIsReturnedFromTheAppPath()

	/**
	 * A missing file is refused with a RuntimeException.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file-format-compliance
	 *
	 * @return void
	 */
	public function testAMissingFileIsRefused(): void {
		$service = $this->serviceWithFile(content: null);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Configuration file not found');

		$service->loadConfigurationFile();
	}//end testAMissingFileIsRefused()

	/**
	 * A file that is not JSON is refused with a RuntimeException.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-register-configuration-file-format-compliance
	 *
	 * @return void
	 */
	public function testInvalidJsonIsRefused(): void {
		$service = $this->serviceWithFile(content: '{"components": ');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid JSON in configuration file');

		$service->loadConfigurationFile();
	}//end testInvalidJsonIsRefused()
}//end class
