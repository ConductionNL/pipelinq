<?php

/**
 * Unit tests for QuoteDocumentData.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteDocumentData;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The open quote, salutation, address, line descriptions, VAT labels and sender.
 *
 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-quote-pdf-carries-what-board-docofferte-prints-req-qpdf-001
 */
class QuoteDocumentDataTest extends TestCase {

	/**
	 * Two drafts of the same version: the one listed last is the open quote.
	 *
	 * @return void
	 */
	public function testTheLastListedQuoteWinsAVersionTie(): void {
		$quotes = [
			['title' => 'first', 'status' => 'draft', 'version' => 3],
			['title' => 'second', 'status' => 'draft', 'version' => 3],
		];
		$this->assertSame(expected: 'second', actual: (new QuoteDocumentData())->openQuote(quotes: $quotes)['title']);
	}//end testTheLastListedQuoteWinsAVersionTie()

	/**
	 * A draft wins over a sent quote, the highest version wins, closed ones never count.
	 *
	 * @return void
	 */
	public function testTheOpenQuoteIsTheNewestDraftElseSent(): void {
		$quotes = [
			['title' => 'sent', 'status' => 'sent', 'version' => 4],
			['title' => 'draft 1', 'status' => 'draft', 'version' => 1],
			['title' => 'draft 2', 'status' => 'draft', 'version' => 2],
			['title' => 'accepted', 'status' => 'accepted', 'version' => 9],
		];
		$this->assertSame(expected: 'draft 2', actual: (new QuoteDocumentData())->openQuote(quotes: $quotes)['title']);
		$this->assertSame(expected: 'sent', actual: (new QuoteDocumentData())->openQuote(quotes: [$quotes[0], $quotes[3]])['title']);
		$this->assertNull(actual: (new QuoteDocumentData())->openQuote(quotes: [$quotes[3]]));
		$this->assertSame(expected: 2, actual: (new QuoteDocumentData())->metadata(lead: [], quote: ['version' => '2'])['version']);
		// A title that is not text falls back to the lead's; a numeric one is kept as text.
		$this->assertSame(
			expected: ['title' => 'Lead title', 'version' => 1, 'adviser' => '42', 'paymentTerm' => ''],
			actual: (new QuoteDocumentData())->metadata(lead: ['title' => 'Lead title'], quote: ['title' => ['nl' => 'x'], 'assignee' => 42, 'paymentTerm' => null, 'version' => 1])
		);
	}//end testTheOpenQuoteIsTheNewestDraftElseSent()

	/**
	 * Preferred name first, then first name, then the first word; an organisation is greeted by its name.
	 *
	 * @return void
	 */
	public function testTheSalutationName(): void {
		$kees = ['preferredName' => 'Kees', 'name' => 'Cornelis Bakker'];
		$shop = ['name' => 'Bakkerij De Graaf', 'type' => 'organization'];
		$this->assertSame(expected: 'Kees', actual: (new QuoteDocumentData())->salutationName(contact: $kees, client: null));
		$this->assertSame(expected: 'Cornelis', actual: (new QuoteDocumentData())->salutationName(contact: ['name' => 'Cornelis Bakker'], client: null));
		$this->assertSame(expected: 'Bakkerij De Graaf', actual: (new QuoteDocumentData())->salutationName(contact: ['name' => ' '], client: $shop));
		$this->assertSame(expected: '', actual: (new QuoteDocumentData())->salutationName(contact: null, client: null));
	}//end testTheSalutationName()

	/**
	 * A structured address gives street and "postcode city"; the client's comes before the contact's.
	 *
	 * @return void
	 */
	public function testAStructuredAddress(): void {
		$this->assertSame(
			expected: ['Havenweg 12', '1234 ZW Zuidwaard'],
			actual: (new QuoteDocumentData())->address(
				contact: ['address' => 'Elders 1, 1111 AA Elders'],
				client: ['address' => ['street' => 'Havenweg', 'number' => 12, 'postcode' => '1234 ZW', 'city' => 'Zuidwaard']]
			)
		);
		$this->assertSame(
			expected: ['Elders 1', '1111 AA Elders'],
			actual: (new QuoteDocumentData())->address(contact: ['address' => "Elders 1\n1111 AA Elders"], client: ['address' => 7])
		);
	}//end testAStructuredAddress()

	/**
	 * An address that is not valid UTF-8 cannot be split, so it gives no lines and the next party's address counts.
	 *
	 * @return void
	 */
	public function testAnUnsplittableAddressGivesNoLines(): void {
		$this->assertSame(expected: [], actual: (new QuoteDocumentData())->address(contact: null, client: ['address' => "Elders \xC3\x28 1"]));
		$this->assertSame(
			expected: ['Elders 1', '1111 AA Elders'],
			actual: (new QuoteDocumentData())->address(contact: ['address' => 'Elders 1, 1111 AA Elders'], client: ['address' => "\xFF"])
		);
	}//end testAnUnsplittableAddressGivesNoLines()

	/**
	 * A line takes its product's description when it has no notes; a fractional rate keeps its decimals.
	 *
	 * @return void
	 */
	public function testDescriptionsAndLabels(): void {
		$lines = (new QuoteDocumentData())->describedLines(
			lines: [['product' => ['description' => 'Monokristallijn']], ['description' => 'Eigen tekst', 'notes' => 'niet']]
		);
		$this->assertSame(expected: ['Monokristallijn', 'Eigen tekst'], actual: array_column($lines, 'description'));

		$totals = (new QuoteDocumentData())->labelledTotals(totals: ['rates' => [['rate' => 5.5], ['rate' => 21.0]]]);
		$this->assertSame(expected: ['5.5%', '21%'], actual: array_column($totals['rates'], 'label'));
	}//end testDescriptionsAndLabels()

	/**
	 * With nothing set the sender is empty, so the template prints no labels.
	 *
	 * @spec openspec/changes/archive/2026-12-11-quote-pdf-follows-the-board/specs/product-catalog-quoting/spec.md#requirement-the-sender-comes-from-the-administration-s-settings-req-qpdf-003
	 *
	 * @return void
	 */
	public function testAnEmptySenderHasNoKeys(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$this->assertSame(expected: [], actual: (new QuoteDocumentData())->sender(appConfig: $config));
	}//end testAnEmptySenderHasNoKeys()
}//end class
