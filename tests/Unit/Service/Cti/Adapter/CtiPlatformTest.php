<?php

/**
 * Unit tests for CtiPlatform.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-06-14-cti-screenpop-adapter/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\CtiPlatform;
use PHPUnit\Framework\TestCase;

/**
 * A telephony platform builds call results tagged with its name.
 */
class CtiPlatformTest extends TestCase {

	/**
	 * A placed call succeeds with the external call id and the platform name.
	 *
	 * @return void
	 */
	public function testPlacedSucceedsWithTheExternalCallId(): void {
		$result = (new CtiPlatform(platform: 'ringcentral', label: 'RingCentral'))->placed(externalCallId: 'call-7');

		$this->assertTrue(condition: $result->success);
		$this->assertSame(expected: 'call-7', actual: $result->externalCallId);
		$this->assertSame(expected: 'ringcentral', actual: $result->platform);
	}//end testPlacedSucceedsWithTheExternalCallId()

	/**
	 * A refused call fails with the error and the platform name.
	 *
	 * @return void
	 */
	public function testRefusedFailsWithTheError(): void {
		$result = (new CtiPlatform(platform: 'ringcentral', label: 'RingCentral'))->refused(error: 'No agent free.');

		$this->assertFalse(condition: $result->success);
		$this->assertSame(expected: 'No agent free.', actual: $result->error);
		$this->assertSame(expected: 'ringcentral', actual: $result->platform);
	}//end testRefusedFailsWithTheError()
}//end class
