<?php

/**
 * Unit tests for ShillinqInvoiceTarget.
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

use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use OCA\Pipelinq\Service\ShillinqInvoiceTarget;
use PHPUnit\Framework\TestCase;

/**
 * Shillinq's register, schema and probe class are looked up by name, so the names must not change.
 */
class ShillinqInvoiceTargetTest extends TestCase {

	/**
	 * The target names shillinq's register, its AR invoice schema and its application class.
	 *
	 * @return void
	 */
	public function testTheTargetNamesShillinqsInvoices(): void {
		$this->assertSame(expected: 'shillinq', actual: ShillinqInvoiceTarget::REGISTER);
		$this->assertSame(expected: 'ARInvoice', actual: ShillinqInvoiceTarget::SCHEMA);
		$this->assertSame(expected: 'OCA\\Shillinq\\AppInfo\\Application', actual: ShillinqInvoiceTarget::PROBE_CLASS);
	}//end testTheTargetNamesShillinqsInvoices()

	/**
	 * The reader keeps its old constants, with the same values.
	 *
	 * @return void
	 */
	public function testTheReaderConstantsNameTheSameTarget(): void {
		$this->assertSame(expected: ShillinqInvoiceTarget::REGISTER, actual: ShillinqInvoiceReader::SHILLINQ_REGISTER);
		$this->assertSame(expected: ShillinqInvoiceTarget::SCHEMA, actual: ShillinqInvoiceReader::AR_INVOICE_SCHEMA);
		$this->assertSame(expected: ShillinqInvoiceTarget::PROBE_CLASS, actual: ShillinqInvoiceReader::SHILLINQ_PROBE_CLASS);
	}//end testTheReaderConstantsNameTheSameTarget()
}//end class
