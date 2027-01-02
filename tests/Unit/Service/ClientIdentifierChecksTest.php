<?php

/**
 * ClientIdentifierChecks: a scheme other than KvK is checked as a VAT number.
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

use OCA\Pipelinq\Service\ClientIdentifierChecks;
use OCA\Pipelinq\Service\ClientIdentifierFormat;
use OCA\Pipelinq\Service\KvkCompanyLookup;
use OCA\Pipelinq\Service\ViesVatLookup;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The scheme dispatch over mocked lookups.
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientIdentifierChecks::class)]
class ClientIdentifierChecksTest extends TestCase {

	/**
	 * The vat scheme goes to VIES with the normalised number, stamped now, and never to KvK.
	 *
	 * @return void
	 */
	public function testTheVatSchemeIsCheckedAtVies(): void {
		$format = $this->createMock(ClientIdentifierFormat::class);
		$format->expects($this->once())->method('normalise')->with('vat', 'nl 8000.01.234 b01')->willReturn('NL800001234B01');
		$kvk = $this->createMock(KvkCompanyLookup::class);
		$kvk->expects($this->never())->method('company');
		$vies = $this->createMock(ViesVatLookup::class);
		$vies->expects($this->once())->method('check')->with('NL800001234B01')
			->willReturn(['checkStatus' => ClientIdentifierChecks::STATUS_VALID, 'checkSource' => 'VIES']);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1765000000);

		$outcome = (new ClientIdentifierChecks($format, $kvk, $vies, $time))->checkScheme(scheme: 'vat', value: 'nl 8000.01.234 b01');

		$this->assertSame(
			['checkStatus' => ClientIdentifierChecks::STATUS_VALID, 'checkedAt' => '2025-12-06T05:46:40+00:00', 'checkSource' => 'VIES'],
			$outcome
		);
	}//end testTheVatSchemeIsCheckedAtVies()
}//end class
