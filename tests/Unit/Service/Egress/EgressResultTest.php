<?php

/**
 * Unit tests for EgressResult.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Egress
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-every-outbound-read-leaves-through-an-openconnector-source
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Egress;

use OCA\Pipelinq\Service\Egress\EgressResult;
use PHPUnit\Framework\TestCase;

/**
 * The outcome of one outbound read.
 */
class EgressResultTest extends TestCase {

	/**
	 * A success carries its body and status and no failure.
	 *
	 * @return void
	 */
	public function testSuccessCarriesBodyAndStatus(): void {
		$result = EgressResult::success(body: 'hello', status: 201);

		$this->assertTrue(condition: $result->succeeded);
		$this->assertSame(expected: 201, actual: $result->status);
		$this->assertSame(expected: 'hello', actual: $result->body);
		$this->assertNull(actual: $result->failure);
	}//end testSuccessCarriesBodyAndStatus()

	/**
	 * A failure carries its code, reason and status, and no body.
	 *
	 * @return void
	 */
	public function testFailedCarriesCodeReasonAndStatus(): void {
		$result = EgressResult::failed(failure: EgressResult::REFUSED, reason: 'Answered 500.', status: 500);

		$this->assertFalse(condition: $result->succeeded);
		$this->assertSame(expected: 'refused', actual: $result->failure);
		$this->assertSame(expected: 'Answered 500.', actual: $result->reason);
		$this->assertSame(expected: 500, actual: $result->status);
		$this->assertSame(expected: '', actual: $result->body);
	}//end testFailedCarriesCodeReasonAndStatus()

	/**
	 * The failure vocabulary is closed at four codes.
	 *
	 * @return void
	 */
	public function testTheFailureVocabularyIsClosed(): void {
		$this->assertSame(expected: ['not_configured', 'unavailable', 'refused', 'unparsable'], actual: EgressResult::FAILURES);
	}//end testTheFailureVocabularyIsClosed()

	/**
	 * A JSON body decodes to an array; anything else is null.
	 *
	 * @return void
	 */
	public function testJsonDecodesOnlyAJsonArrayOnSuccess(): void {
		$this->assertSame(expected: ['a' => 1], actual: EgressResult::success(body: '{"a":1}')->json());
		$this->assertNull(actual: EgressResult::success(body: 'not json')->json());
		$this->assertNull(actual: EgressResult::success(body: '"text"')->json());
		$this->assertNull(actual: EgressResult::success(body: '')->json());
		$this->assertNull(actual: EgressResult::failed(failure: EgressResult::UNAVAILABLE, reason: 'down')->json());
	}//end testJsonDecodesOnlyAJsonArrayOnSuccess()
}//end class
