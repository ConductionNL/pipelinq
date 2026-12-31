<?php

/**
 * KvkCompanyLookup: facts of a company whose activities are not a list.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\CompanyRegistryLeaf;
use OCA\Pipelinq\Service\ClientIdentifierChecks;
use OCA\Pipelinq\Service\KvkCompanyLookup;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The company facts over a mocked registry leaf.
 */
#[CoversClass(\OCA\Pipelinq\Service\KvkCompanyLookup::class)]
class KvkCompanyLookupTest extends TestCase {

	/**
	 * Activities that are not a list give no industry; the place is still a fact.
	 *
	 * @return void
	 */
	public function testActivitiesThatAreNotAListGiveNoIndustry(): void {
		$lookup = new KvkCompanyLookup($this->createMock(CompanyRegistryLeaf::class));

		$facts = $lookup->facts(company: ['adres' => ['plaats' => ' Tilburg '], 'sbiActiviteiten' => 'Bakkerij']);

		$this->assertSame(['place' => 'Tilburg'], $facts);
	}//end testActivitiesThatAreNotAListGiveNoIndustry()

	/**
	 * The legacy activities key is read when the current one is absent.
	 *
	 * @return void
	 */
	public function testTheLegacyActivitiesKeyIsRead(): void {
		$lookup = new KvkCompanyLookup($this->createMock(CompanyRegistryLeaf::class));

		$facts = $lookup->facts(company: ['spiActiviteiten' => [['sbiOmschrijving' => 'Bakkerij'], 'junk', ['sbiOmschrijving' => 'Bakkerij']]]);

		$this->assertSame(['industry' => ['Bakkerij']], $facts);
	}//end testTheLegacyActivitiesKeyIsRead()

	/**
	 * A register that cannot be reached reads as unavailable, with no company data attached.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md#scenario-kvk-api-unavailable
	 */
	public function testAnUnreachableRegisterIsUnavailableAndStoresNoData(): void {
		$leaf = $this->createMock(CompanyRegistryLeaf::class);
		$leaf->method('kvkCompany')->willReturn(null);

		$outcome = (new KvkCompanyLookup($leaf))->company(number: '12345678');

		$this->assertSame(['checkStatus' => ClientIdentifierChecks::STATUS_UNAVAILABLE, 'company' => null], $outcome);
	}//end testAnUnreachableRegisterIsUnavailableAndStoresNoData()

	/**
	 * An answer holding the number is valid with its row; an answer without it is invalid with no row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-management/spec.md
	 */
	public function testTheNumberInTheAnswerDecidesBetweenValidAndInvalid(): void {
		$row = ['kvkNummer' => '12345678', 'naam' => 'Acme B.V.'];
		$leaf = $this->createMock(CompanyRegistryLeaf::class);
		$leaf->method('kvkCompany')->willReturnOnConsecutiveCalls([['kvkNummer' => '99999999'], $row], [['kvkNummer' => '99999999']], []);
		$lookup = new KvkCompanyLookup($leaf);

		$this->assertSame(['checkStatus' => ClientIdentifierChecks::STATUS_VALID, 'company' => $row], $lookup->company(number: '12345678'));
		$this->assertSame(['checkStatus' => ClientIdentifierChecks::STATUS_INVALID, 'company' => null], $lookup->company(number: '12345678'));
		$this->assertSame(['checkStatus' => ClientIdentifierChecks::STATUS_INVALID, 'company' => null], $lookup->company(number: '12345678'));
	}//end testTheNumberInTheAnswerDecidesBetweenValidAndInvalid()
}//end class
