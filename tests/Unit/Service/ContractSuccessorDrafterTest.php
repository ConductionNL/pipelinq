<?php

/**
 * Unit tests for ContractSuccessorDrafter.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ContractService;
use OCA\Pipelinq\Service\ContractSuccessorDrafter;
use OCA\Pipelinq\Service\ContractSystemStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A renewed contract gets one successor draft.
 */
#[CoversClass(\OCA\Pipelinq\Service\ContractSuccessorDrafter::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ContractSuccessorDrafterTest extends TestCase {

	/**
	 * A contract without an id is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAContractWithoutAnIdIsRefused(): void {
		$store = $this->createMock(type: ContractSystemStore::class);
		$store->expects($this->never())->method('hasSuccessor');
		$drafter = new ContractSuccessorDrafter($this->createMock(type: ContractService::class), $store);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('A renewed contract without an id cannot get a successor draft.');

		$drafter->draftOnce(predecessor: ['title' => 'Hosting']);
	}//end testAContractWithoutAnIdIsRefused()

	/**
	 * A contract that already has a successor gets no second one.
	 *
	 * @return void
	 */
	public function testAnExistingSuccessorIsNotDraftedAgain(): void {
		$store = $this->createMock(type: ContractSystemStore::class);
		$store->expects($this->once())->method('hasSuccessor')->with('c-1')->willReturn(true);
		$store->expects($this->never())->method('save');
		$contracts = $this->createMock(type: ContractService::class);
		$contracts->expects($this->never())->method('buildSuccessorDraft');

		$this->assertFalse((new ContractSuccessorDrafter($contracts, $store))->draftOnce(predecessor: ['uuid' => 'c-1']));
	}//end testAnExistingSuccessorIsNotDraftedAgain()

	/**
	 * The successor is built from the predecessor and saved; a refused save throws.
	 *
	 * @return void
	 */
	public function testTheSuccessorIsSavedOrTheRefusalThrown(): void {
		$store = $this->createMock(type: ContractSystemStore::class);
		$store->method('hasSuccessor')->willReturn(false);
		$store->expects($this->exactly(2))->method('save')->with(['title' => 'Hosting 2027'])
			->willReturnOnConsecutiveCalls(['id' => 'c-2'], null);
		$contracts = $this->createMock(type: ContractService::class);
		$contracts->expects($this->exactly(count: 2))->method('buildSuccessorDraft')->with(['id' => 'c-1'])->willReturn(['title' => 'Hosting 2027']);
		$drafter = new ContractSuccessorDrafter($contracts, $store);

		$this->assertTrue($drafter->draftOnce(predecessor: ['id' => 'c-1']));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The successor draft of the renewed contract could not be saved.');
		$drafter->draftOnce(predecessor: ['id' => 'c-1']);
	}//end testTheSuccessorIsSavedOrTheRefusalThrown()
}//end class
