<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\OpenRequestCategories;
use OCA\Pipelinq\Service\Portal\PortalException;
use PHPUnit\Framework\TestCase;

/**
 * The ticket categories a desk opened to clients, and the refusal of any other.
 *
 * @covers \OCA\Pipelinq\Service\Portal\OpenRequestCategories
 */
class OpenRequestCategoriesTest extends TestCase {
	/**
	 * @param array<int, array<string, mixed>> $rows The category objects.
	 * @param bool $hasSchema Whether the vocabulary schema exists.
	 */
	private function categories(array $rows, bool $hasSchema = true): OpenRequestCategories {
		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->method('hasSchema')->willReturn($hasSchema);
		$reader->method('findAll')->willReturn($rows);
		return new OpenRequestCategories($reader);
	}

	public function testNothingIsOpenWhenTheVocabularyIsMissing(): void {
		$this->assertSame([], $this->categories(rows: [['key' => 'a', 'exposeToCustomer' => true]], hasSchema: false)->all());
	}

	public function testOnlyActiveCategoriesExposedToCustomersWithAKeyAreOffered(): void {
		$all = $this->categories(rows: [
			['key' => 'billing', 'name' => 'Billing', 'exposeToCustomer' => true],
			['key' => 'internal', 'name' => 'Internal', 'exposeToCustomer' => false],
			['key' => 'hidden', 'name' => 'Hidden'],
			['key' => 'old', 'name' => 'Old', 'exposeToCustomer' => true, 'active' => false],
			['key' => '  ', 'name' => 'Blank', 'exposeToCustomer' => true],
		])->all();

		$this->assertSame([['key' => 'billing', 'name' => 'Billing', 'description' => '']], $all);
	}

	public function testTheNameFallsBackToTheKeyAndTheListIsSortedByName(): void {
		$all = $this->categories(rows: [
			['key' => 'zeta', 'name' => 'zeta', 'description' => 'Last', 'exposeToCustomer' => true],
			['key' => ' alpha ', 'exposeToCustomer' => true],
		])->all();

		$this->assertSame(['alpha', 'zeta'], array_column($all, 'key'));
		$this->assertSame('alpha', $all[0]['name']);
		$this->assertSame('Last', $all[1]['description']);
	}

	public function testAnyCategoryIsAcceptedWhileNoneIsOpen(): void {
		$this->categories(rows: [])->assertOpen(categoryId: 'whatever');
		$this->addToAssertionCount(1);
	}

	public function testAnOpenCategoryIsAccepted(): void {
		$this->categories(rows: [['key' => 'billing', 'exposeToCustomer' => true]])->assertOpen(categoryId: 'billing');
		$this->addToAssertionCount(1);
	}

	public function testAnotherCategoryIsRefusedOnceOneIsOpen(): void {
		$categories = $this->categories(rows: [['key' => 'billing', 'exposeToCustomer' => true]]);

		try {
			$categories->assertOpen(categoryId: 'internal');
			$this->fail('A category that is not open must be refused.');
		} catch (PortalException $e) {
			$this->assertSame(422, $e->getStatus());
			$this->assertSame('categoryNotAvailable', $e->getErrorCode());
		}
	}
}
