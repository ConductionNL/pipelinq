<?php

/**
 * Unit tests for PortalLedgerInvoices.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalLedgerInvoices;
use OCA\Pipelinq\Tests\Unit\Service\Marketing\FakeShillinqInvoiceReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The bookkeeping invoices of the clients in a portal scope.
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalLedgerInvoices::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\MainRegisterReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsLoadService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ShillinqInvoiceReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PortalLedgerInvoicesTest extends TestCase {

	/**
	 * The ledger invoices of the scope over a client booked as cust-a.
	 *
	 * @param array<int, array<string, mixed>> $invoices What the ledger answers for cust-a.
	 *
	 * @return PortalLedgerInvoices
	 */
	private function invoices(array $invoices): PortalLedgerInvoices {
		$reader = new FakeMainRegisterReader(
			appConfig: InstalledAppConfig::wire(config: $this->createMock(originalClassName: IAppConfig::class))
		);
		$reader->seed('client', 'org-a', ['shillinqOrganisationRef' => 'cust-a']);
		$ledger = new FakeShillinqInvoiceReader();
		$ledger->invoices = ['cust-a' => $invoices];

		return new PortalLedgerInvoices(reader: $reader, ledger: $ledger);
	}//end invoices()

	/**
	 * Invoices without an id, and a second copy of one, are left out; blank texts answer null.
	 *
	 * @return void
	 */
	public function testIdlessAndDuplicateInvoicesAreLeftOutAndBlankTextsAreNull(): void {
		$ledger = $this->invoices(
			invoices: [
				['invoiceNumber' => 'F-none', 'invoiceDate' => '2026-05-01'],
				['id' => 'ar-1', 'invoiceNumber' => '  ', 'invoiceDate' => '', 'amount' => 5.0],
				['id' => 'ar-1', 'invoiceNumber' => 'F-dup', 'invoiceDate' => '2026-05-09'],
			]
		);

		$rows = $ledger->rowsFor(resolved: ['ownClientIds' => ['org-a']]);

		$this->assertSame(
			[
				[
					'sort' => '',
					'present' => [
						'id' => 'ar-1',
						'invoiceNumber' => null,
						'date' => null,
						'amount' => 5.0,
						'currency' => 'EUR',
						'status' => null,
						'source' => 'ledger',
						'delegatedFrom' => null,
					],
				],
			],
			$rows
		);
	}//end testIdlessAndDuplicateInvoicesAreLeftOutAndBlankTextsAreNull()

	/**
	 * An empty id finds nothing, an unknown one neither; a known one its invoice.
	 *
	 * @return void
	 */
	public function testFindForAnswersOnlyAKnownId(): void {
		$ledger = $this->invoices(invoices: [['id' => 'ar-1', 'invoiceNumber' => 'F-1']]);
		$scope = ['ownClientIds' => ['org-a']];

		$this->assertNull($ledger->findFor(resolved: $scope, id: ''));
		$this->assertNull($ledger->findFor(resolved: $scope, id: 'ar-9'));
		$this->assertSame('F-1', $ledger->findFor(resolved: $scope, id: 'ar-1')['invoiceNumber']);
	}//end testFindForAnswersOnlyAKnownId()
}//end class
