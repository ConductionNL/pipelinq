<?php

/**
 * Unit tests for the attached-files writer of the full export.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\FullExportAttachedFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * Files land under their object's id with a safe name; a failing read names the object.
 */
#[CoversClass(FullExportAttachedFiles::class)]
class FullExportAttachedFilesUnitTest extends TestCase {
	/**
	 * Build a file double with a name and content.
	 *
	 * @param string $name    The stored name.
	 * @param string $content The file body.
	 *
	 * @return object
	 */
	private function file(string $name, string $content): object {
		return new class ($name, $content) {
			public function __construct(private string $name, private string $content) {
			}

			public function getName(): string {
				return $this->name;
			}

			public function getContent(): string {
				return $this->content;
			}
		};
	}//end file()

	/**
	 * Files are added under their object id, path parts are stripped, unusable names and ids are skipped.
	 *
	 * @return void
	 */
	public function testFilesAreAddedUnderTheirObjectWithASafeName(): void {
		$reader = new class ($this) {
			public function __construct(private FullExportAttachedFilesUnitTest $test) {
			}

			public function getObjectFiles(string $objectUuid): array {
				return [$this->test->makeFile('..\\evil/a.txt', 'A'), $this->test->makeFile('..', 'B')];
			}
		};
		$path = tempnam(sys_get_temp_dir(), 'fe');
		$files = new FullExportAttachedFiles();
		$zip = $files->openArchive(path: $path);

		$count = $files->addAll(zip: $zip, schema: ['reader' => $reader, 'slug' => 'client', 'rows' => [['uuid' => 'u-1'], ['uuid' => '../x'], ['name' => 'no id']]]);
		$zip->close();

		$check = new ZipArchive();
		$check->open($path);
		$this->assertSame(expected: 1, actual: $count);
		$this->assertSame(expected: 'A', actual: $check->getFromName('files/u-1/a.txt'));
		$this->assertSame(expected: 1, actual: $check->numFiles);
		$check->close();
		unlink($path);
	}//end testFilesAreAddedUnderTheirObjectWithASafeName()

	/**
	 * Expose the file double to the reader double.
	 *
	 * @param string $name    The stored name.
	 * @param string $content The file body.
	 *
	 * @return object
	 */
	public function makeFile(string $name, string $content): object {
		return $this->file(name: $name, content: $content);
	}//end makeFile()

	/**
	 * A failing read names the schema and the object.
	 *
	 * @return void
	 */
	public function testAFailingReadNamesTheObject(): void {
		$reader = new class () {
			public function getObjectFiles(string $objectUuid): array {
				throw new RuntimeException('boom');
			}
		};
		$path = tempnam(sys_get_temp_dir(), 'fe');
		$files = new FullExportAttachedFiles();
		$zip = $files->openArchive(path: $path);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The attached files of client object u-9 could not be read: boom');

		try {
			$files->addAll(zip: $zip, schema: ['reader' => $reader, 'slug' => 'client', 'rows' => [['uuid' => 'u-9']]]);
		} finally {
			$zip->close();
			if (is_file($path) === true) {
				unlink($path);
			}
		}
	}//end testAFailingReadNamesTheObject()
}//end class
