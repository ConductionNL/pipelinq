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
}//end class
