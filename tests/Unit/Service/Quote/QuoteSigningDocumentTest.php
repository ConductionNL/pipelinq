<?php

/**
 * Unit tests for QuoteSigningDocument.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use PHPUnit\Framework\TestCase;

/**
 * Filinq's reference to the signed copy is read as the file it names.
 */
class QuoteSigningDocumentTest extends TestCase {

	/**
	 * `<fileId>:signed:<tag>` and a bare id give the file id; anything else gives none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testTheFileIdInFilinqsReference(): void {
		$this->assertSame(expected: 301, actual: QuoteSigningDocument::fileIdOf(fileRef: '301:signed:0127b411ddf105b1'));
		$this->assertSame(expected: 301, actual: QuoteSigningDocument::fileIdOf(fileRef: '301'));
		$this->assertNull(actual: QuoteSigningDocument::fileIdOf(fileRef: ''));
		$this->assertNull(actual: QuoteSigningDocument::fileIdOf(fileRef: 'libresign:abc'));
		$this->assertNull(actual: QuoteSigningDocument::fileIdOf(fileRef: '301:signed:'));
	}//end testTheFileIdInFilinqsReference()

	/**
	 * The signed copy is stored under the PDF's own name, without the copy number.
	 *
	 * @return void
	 */
	public function testTheSignedCopyKeepsThePdfsName(): void {
		$this->assertSame(expected: 'Offerte OFF-2026-0141.pdf', actual: QuoteSigningDocument::originalName(name: 'Offerte OFF-2026-0141 (3).pdf'));
		$this->assertSame(expected: 'Offerte OFF-2026-0141.pdf', actual: QuoteSigningDocument::originalName(name: 'Offerte OFF-2026-0141.pdf'));
		$this->assertSame(expected: 'Plan (2) definitief.pdf', actual: QuoteSigningDocument::originalName(name: 'Plan (2) definitief.pdf'));
	}//end testTheSignedCopyKeepsThePdfsName()
}//end class
