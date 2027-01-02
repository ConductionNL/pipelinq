<?php

/**
 * Unit tests for PortalQuoteStatements.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Portal\PortalQuoteStatements;
use PHPUnit\Framework\TestCase;

/**
 * The statements a client accepts a quote with are one set of words, whichever class names them.
 */
class PortalQuoteStatementsTest extends TestCase {

	/**
	 * The ticked statements are the three on the form, each under its own field.
	 *
	 * @return void
	 */
	public function testThreeStatementsAreTickedByField(): void {
		$this->assertSame(
			expected: ['statementRead', 'statementTerms', 'statementPayment'],
			actual: array_keys(PortalQuoteStatements::TICKED)
		);
		$this->assertSame(expected: 'Ik ga akkoord met de algemene voorwaarden.', actual: PortalQuoteStatements::TICKED['statementTerms']);
	}//end testThreeStatementsAreTickedByField()

	/**
	 * The quote class keeps its old constants, with the same words.
	 *
	 * @return void
	 */
	public function testThePortalQuotesConstantsNameTheSameWords(): void {
		$this->assertSame(expected: PortalQuoteStatements::TICKED, actual: PortalQuotes::STATEMENTS);
		$this->assertSame(expected: PortalQuoteStatements::SIGNED, actual: PortalQuotes::SIGN_STATEMENT);
		$this->assertSame(expected: 'Ik heb dit document gelezen en ik onderteken het.', actual: PortalQuoteStatements::SIGNED);
	}//end testThePortalQuotesConstantsNameTheSameWords()
}//end class
