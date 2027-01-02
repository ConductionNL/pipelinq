<?php

/**
 * Unit tests for ShillinqArInvoices.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ShillinqArInvoices;
use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use PHPUnit\Framework\TestCase;

/**
 * The AR invoice location keeps the values the invoice reader always used.
 */
class ShillinqArInvoicesTest extends TestCase {

	/**
	 * The register, schema and probe class are shillinq's.
	 *
	 * @return void
	 */
	public function testTheLocationIsShillinqsArInvoiceSchema(): void {
		self::assertSame(expected: 'shillinq', actual: ShillinqArInvoices::REGISTER);
		self::assertSame(expected: 'ARInvoice', actual: ShillinqArInvoices::SCHEMA);
		self::assertSame(expected: 'OCA\\Shillinq\\AppInfo\\Application', actual: ShillinqArInvoices::PROBE_CLASS);
	}//end testTheLocationIsShillinqsArInvoiceSchema()

	/**
	 * The invoice reader's constants still answer the same values.
	 *
	 * @return void
	 */
	public function testTheReaderConstantsFollowTheLocation(): void {
		self::assertSame(expected: ShillinqArInvoices::REGISTER, actual: ShillinqInvoiceReader::SHILLINQ_REGISTER);
		self::assertSame(expected: ShillinqArInvoices::SCHEMA, actual: ShillinqInvoiceReader::AR_INVOICE_SCHEMA);
		self::assertSame(expected: ShillinqArInvoices::PROBE_CLASS, actual: ShillinqInvoiceReader::SHILLINQ_PROBE_CLASS);
	}//end testTheReaderConstantsFollowTheLocation()
}//end class
