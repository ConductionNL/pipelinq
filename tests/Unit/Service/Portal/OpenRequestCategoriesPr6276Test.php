<?php

/**
 * Tests for OpenRequestCategories.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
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
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\OpenRequestCategories;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The categories a desk opened to clients, and the refusal of any other.
 */
final class OpenRequestCategoriesPr6276Test extends TestCase {

	private FakeMainRegisterReader $reader;

	private OpenRequestCategories $categories;

	protected function setUp(): void {
		$this->reader     = new FakeMainRegisterReader(InstalledAppConfig::wire($this->createMock(IAppConfig::class)));
		$this->categories = new OpenRequestCategories($this->reader);
	}//end setUp()

	public function testWithoutTheVocabularyNoCategoryIsOpen(): void {
		$this->assertSame([], $this->categories->all());
	}//end testWithoutTheVocabularyNoCategoryIsOpen()

	public function testOnlyActiveCategoriesOpenedToClientsAreListedByName(): void {
		$this->reader->seed('ticketCategory', 'c1', ['key' => 'overlast', 'name' => 'Overlast', 'exposeToCustomer' => true]);
		$this->reader->seed('ticketCategory', 'c2', ['key' => 'afval', 'name' => 'Afval', 'description' => 'Containers', 'exposeToCustomer' => true]);
		$this->reader->seed('ticketCategory', 'c3', ['key' => 'intern', 'name' => 'Intern']);
		$this->reader->seed('ticketCategory', 'c4', ['key' => 'oud', 'name' => 'Oud', 'exposeToCustomer' => true, 'active' => false]);
		$this->reader->seed('ticketCategory', 'c5', ['key' => '  ', 'name' => 'Zonder sleutel', 'exposeToCustomer' => true]);

		$this->assertSame(
			[
				['key' => 'afval', 'name' => 'Afval', 'description' => 'Containers'],
				['key' => 'overlast', 'name' => 'Overlast', 'description' => ''],
			],
			$this->categories->all()
		);
	}//end testOnlyActiveCategoriesOpenedToClientsAreListedByName()

	public function testACategoryWithoutANameIsListedUnderItsKey(): void {
		$this->reader->seed('ticketCategory', 'c1', ['key' => 'zorg', 'exposeToCustomer' => true]);

		$this->assertSame([['key' => 'zorg', 'name' => 'zorg', 'description' => '']], $this->categories->all());
	}//end testACategoryWithoutANameIsListedUnderItsKey()

	public function testAnOpenCategoryIsAccepted(): void {
		$this->reader->seed('ticketCategory', 'c1', ['key' => 'overlast', 'name' => 'Overlast', 'exposeToCustomer' => true]);

		$this->categories->assertOpen('overlast');

		$this->addToAssertionCount(1);
	}//end testAnOpenCategoryIsAccepted()

	public function testAnyCategoryIsAcceptedWhileTheDeskHasOpenedNone(): void {
		$this->reader->seed('ticketCategory', 'c1', ['key' => 'intern', 'name' => 'Intern']);

		$this->categories->assertOpen('whatever');

		$this->addToAssertionCount(1);
	}//end testAnyCategoryIsAcceptedWhileTheDeskHasOpenedNone()

	public function testAClosedCategoryIsRefusedOnceTheDeskOpenedOthers(): void {
		$this->reader->seed('ticketCategory', 'c1', ['key' => 'overlast', 'name' => 'Overlast', 'exposeToCustomer' => true]);
		$this->reader->seed('ticketCategory', 'c2', ['key' => 'intern', 'name' => 'Intern']);

		try {
			$this->categories->assertOpen('intern');
			$this->fail('A category the desk did not open must be refused.');
		} catch (PortalException $e) {
			$this->assertSame(422, $e->getStatus());
			$this->assertSame('categoryNotAvailable', $e->getErrorCode());
		}
	}//end testAClosedCategoryIsRefusedOnceTheDeskOpenedOthers()
}//end class
