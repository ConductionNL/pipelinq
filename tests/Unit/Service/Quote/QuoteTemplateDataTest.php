<?php

/**
 * QuoteTemplateData: the header, recipient and priced blocks of a quote's template data.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Quote\QuoteTemplateData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each block of the template data, with and without the document's optional fields.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteTemplateData::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\PaymentInstalments::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteDocumentData::class)]
class QuoteTemplateDataTest extends TestCase {

	/**
	 * The header carries the quote's number and validity, the document's fields and today's date.
	 *
	 * @return void
	 */
	public function testTheHeaderCarriesTheQuoteAndDocumentFields(): void {
		$header = (new QuoteTemplateData())->quoteHeader(
			quote: ['number' => 'OFF-2026-007', 'validUntil' => '2027-01-31'],
			document: ['title' => 'Website', 'version' => '3', 'adviser' => 'Sanne']
		);

		$this->assertSame(
			expected: [
				'number' => 'OFF-2026-007',
				'title' => 'Website',
				'version' => 3,
				'adviser' => 'Sanne',
				'date' => (new DateTimeImmutable())->format('Y-m-d'),
				'validUntil' => '2027-01-31',
			],
			actual: $header
		);
	}//end testTheHeaderCarriesTheQuoteAndDocumentFields()

	/**
	 * Without document fields the header falls back to an empty title and adviser and version 1.
	 *
	 * @return void
	 */
	public function testTheHeaderFallsBackWithoutDocumentFields(): void {
		$header = (new QuoteTemplateData())->quoteHeader(quote: ['number' => 'OFF-1', 'validUntil' => ''], document: []);

		$this->assertSame(expected: '', actual: $header['title']);
		$this->assertSame(expected: 1, actual: $header['version']);
		$this->assertSame(expected: '', actual: $header['adviser']);
	}//end testTheHeaderFallsBackWithoutDocumentFields()

	/**
	 * The recipient gets the document's salutation name and address, without overriding its own fields.
	 *
	 * @return void
	 */
	public function testTheRecipientGetsTheSalutationAndAddress(): void {
		$data      = new QuoteTemplateData();
		$recipient = ['email' => 'jan@example.com', 'name' => 'Jan', 'source' => 'contact'];

		$this->assertSame(
			expected: $recipient + ['salutationName' => 'Jan de Vries', 'address' => ['city' => 'Utrecht']],
			actual: $data->recipientOf(recipient: $recipient, document: ['salutationName' => 'Jan de Vries', 'address' => ['city' => 'Utrecht']])
		);
		$this->assertSame(
			expected: $recipient + ['salutationName' => '', 'address' => []],
			actual: $data->recipientOf(recipient: $recipient, document: [])
		);
	}//end testTheRecipientGetsTheSalutationAndAddress()

	/**
	 * The priced block labels the VAT rates, describes the lines and splits the term into instalments.
	 *
	 * @return void
	 */
	public function testThePricedBlockLabelsDescribesAndSplits(): void {
		$priced = (new QuoteTemplateData())->pricedData(
			priced: [
				'totals' => ['rates' => [['rate' => 21]], 'totalInclVat' => 1000.0],
				'lines' => [['notes' => 'Design']],
			],
			term: '50% bij akkoord, 50% bij oplevering'
		);

		$this->assertSame(expected: '21%', actual: $priced['totals']['rates'][0]['label']);
		$this->assertSame(expected: 'Design', actual: $priced['lines'][0]['description']);
		$this->assertCount(expectedCount: 2, haystack: $priced['instalments']);
		$this->assertEqualsWithDelta(expected: 500.0, actual: $priced['instalments'][0]['amount'], delta: 0.001);
		$this->assertEqualsWithDelta(expected: 500.0, actual: $priced['instalments'][1]['amount'], delta: 0.001);
	}//end testThePricedBlockLabelsDescribesAndSplits()

	/**
	 * A term not in percentages gives no instalments.
	 *
	 * @return void
	 */
	public function testATermNotInPercentagesGivesNoInstalments(): void {
		$priced = (new QuoteTemplateData())->pricedData(
			priced: ['totals' => ['totalInclVat' => 100.0], 'lines' => []],
			term: '30 dagen na factuurdatum'
		);

		$this->assertSame(expected: [], actual: $priced['instalments']);
		$this->assertSame(expected: [], actual: $priced['lines']);
	}//end testATermNotInPercentagesGivesNoInstalments()
}//end class
