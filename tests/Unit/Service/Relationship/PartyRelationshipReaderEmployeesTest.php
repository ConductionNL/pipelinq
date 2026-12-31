<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Relationship;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\Relationship\PartyRelationshipReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An organisation reads every employee that points at it.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md
 */
#[CoversClass(PartyRelationshipReader::class)]
#[UsesClass(RegisterResolverService::class)]
class PartyRelationshipReaderEmployeesTest extends TestCase {

	/**
	 * All five employees of an organisation are returned, found by the `toContact` filter.
	 *
	 * @return void
	 */
	public function testAllEmployeesOfAnOrganisationAreReadThroughTheToContactFilter(): void {
		$rows = [];
		foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
			$rows[] = ['id' => 'r-'.$name, 'fromContact' => 'emp-'.$name, 'toContact' => 'utrecht', 'type' => 'werknemer', 'inverseType' => 'werkgever'];
		}

		$rows[] = ['id' => 'r-other', 'fromContact' => 'emp-x', 'toContact' => 'amsterdam', 'type' => 'werknemer', 'inverseType' => 'werkgever'];

		$queries = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($rows, &$queries): array {
				$queries[] = $config['filters'];
				$field     = 'toContact';
				if (isset($config['filters']['fromContact']) === true) {
					$field = 'fromContact';
				}

				return array_values(array: array_filter(array: $rows, callback: fn ($r) => $r[$field] === $config['filters'][$field]));
			}
		);

		$appConfig = $this->createConfiguredMock(IAppConfig::class, ['getValueString' => '5']);
		$reader    = new PartyRelationshipReader(
			objectService: $objects,
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		$current = $reader->read('utrecht')['current'];

		$this->assertCount(expectedCount: 5, haystack: $current);
		$this->assertSame(expected: ['emp-a', 'emp-b', 'emp-c', 'emp-d', 'emp-e'], actual: array_column(array: $current, column_key: 'party'));
		$this->assertSame(expected: ['werkgever'], actual: array_values(array: array_unique(array: array_column(array: $current, column_key: 'label'))));
		$this->assertContains(needle: 'utrecht', haystack: array_column(array: $queries, column_key: 'toContact'));
	}//end testAllEmployeesOfAnOrganisationAreReadThroughTheToContactFilter()
}//end class
