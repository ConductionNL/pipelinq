<?php

/**
 * Behavioural tests for OpenRequestCategories.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\OpenRequestCategories;
use OCA\Pipelinq\Service\Portal\PortalException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The ticket categories a customer may pick, and the check on a picked one.
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\OpenRequestCategories::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalException::class)]
class OpenRequestCategoriesTest extends TestCase {

	/**
	 * The categories over a reader that holds the given rows, or no schema at all.
	 *
	 * @param array<int, array<string, mixed>>|null $rows The category rows, or null for no schema.
	 *
	 * @return OpenRequestCategories
	 */
	private function categories(?array $rows): OpenRequestCategories {
		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->method('hasSchema')->willReturn($rows !== null);
		$reader->method('findAll')->willReturn($rows ?? []);

		return new OpenRequestCategories(reader: $reader);
	}//end categories()

	/**
	 * Only active categories exposed to the customer are offered, sorted by name in byte order,
	 * so a name that defaults to its lowercase key comes last.
	 *
	 * @return void
	 */
	public function testOffersExposedActiveCategoriesSortedByName(): void {
		$rows = [
			['key' => 'tech', 'name' => 'Technisch', 'exposeToCustomer' => true, 'description' => 'Storing'],
			['key' => 'sales', 'name' => 'Verkoop', 'exposeToCustomer' => true, 'active' => true],
			['key' => 'internal', 'name' => 'Intern', 'exposeToCustomer' => false],
			['key' => 'unset', 'name' => 'Onbepaald'],
			['key' => 'old', 'name' => 'Oud', 'exposeToCustomer' => true, 'active' => false],
			['key' => '  ', 'name' => 'Zonder sleutel', 'exposeToCustomer' => true],
			['key' => 'bare', 'exposeToCustomer' => true],
		];

		$all = $this->categories(rows: $rows)->all();

		$this->assertSame(expected: ['tech', 'sales', 'bare'], actual: array_column($all, 'key'));
		$this->assertSame(expected: 'Storing', actual: $all[0]['description']);
		$this->assertSame(expected: 'bare', actual: $all[2]['name']);
	}//end testOffersExposedActiveCategoriesSortedByName()

	/**
	 * Without a category schema nothing is offered.
	 *
	 * @return void
	 */
	public function testOffersNothingWithoutASchema(): void {
		$this->assertSame(expected: [], actual: $this->categories(rows: null)->all());
	}//end testOffersNothingWithoutASchema()

	/**
	 * A picked category outside the offered ones is refused with a 422.
	 *
	 * @return void
	 */
	public function testRefusesACategoryThatIsNotOpen(): void {
		$row        = ['key' => 'tech', 'name' => 'Technisch', 'exposeToCustomer' => true];
		$categories = $this->categories(rows: [$row]);

		$categories->assertOpen(categoryId: 'tech');
		try {
			$categories->assertOpen(categoryId: 'internal');
			$this->fail(message: 'An internal category must be refused.');
		} catch (PortalException $refused) {
			$this->assertSame(expected: 422, actual: $refused->getStatus());
			$this->assertSame(expected: 'categoryNotAvailable', actual: $refused->getErrorCode());
		}
	}//end testRefusesACategoryThatIsNotOpen()

	/**
	 * When the portal offers no category at all, any pick passes.
	 *
	 * @return void
	 */
	public function testAnyPickPassesWhenNoCategoryIsOffered(): void {
		$this->categories(rows: [])->assertOpen(categoryId: 'anything');

		$this->addToAssertionCount(count: 1);
	}//end testAnyPickPassesWhenNoCategoryIsOffered()
}//end class
