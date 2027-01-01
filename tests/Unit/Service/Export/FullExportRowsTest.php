<?php

/**
 * Unit tests for FullExportRows.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Export\FullExportRows;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The objects of one schema, as the full export reads them.
 *
 */
#[CoversClass(\OCA\Pipelinq\Service\Export\FullExportRows::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class FullExportRowsTest extends TestCase {

	/**
	 * The reader over an object service and fixed app config values.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param array<string, string>  $config  The app config values.
	 *
	 * @return FullExportRows The reader.
	 */
	private function rows(ObjectServiceInterface $objects, array $config): FullExportRows {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new FullExportRows(objectService: $objects, appConfig: $appConfig, registerResolver: new RegisterResolverService(appConfig: $appConfig));
	}//end rows()

	/**
	 * A schema this instance never configured holds no objects and reads none.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaIsNull(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');

		$this->assertNull($this->rows(objects: $objects, config: ['register' => 'r1'])->rowsOf(slug: 'lead'));
		$this->assertNull($this->rows(objects: $objects, config: ['lead_schema' => 's1'])->rowsOf(slug: 'lead'));
	}//end testUnconfiguredSchemaIsNull()

	/**
	 * Every page is read, past per-user rules, until a page comes back short.
	 *
	 * @return void
	 */
	public function testReadsEveryPagePastUserRules(): void {
		$calls   = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config, bool $_rbac = true, bool $_multitenancy = true) use (&$calls): array {
				$calls[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				$count   = 1;
				if ($config['offset'] === 0) {
					$count = 500;
				}

				return array_fill(0, $count, ['id' => 'o' . $config['offset']]);
			}
		);

		$rows = $this->rows(objects: $objects, config: ['register' => 'r1', 'lead_schema' => 's1'])->rowsOf(slug: 'lead');

		$this->assertCount(501, $rows);
		$this->assertSame(['id' => 'o500'], $rows[500]);
		$this->assertCount(2, $calls);
		$this->assertSame(['register' => 'r1', 'schema' => 's1'], $calls[0]['config']['filters']);
		$this->assertSame(500, $calls[1]['config']['offset']);
		$this->assertFalse($calls[0]['rbac']);
		$this->assertFalse($calls[0]['multitenancy']);
	}//end testReadsEveryPagePastUserRules()

	/**
	 * A page that cannot be read fails the read and names the schema.
	 *
	 * @return void
	 */
	public function testFailedPageNamesTheSchema(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new \Exception('database gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The objects of schema lead could not be read: database gone');
		$this->rows(objects: $objects, config: ['register' => 'r1', 'lead_schema' => 's1'])->rowsOf(slug: 'lead');
	}//end testFailedPageNamesTheSchema()
}//end class
