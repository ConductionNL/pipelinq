<?php

/**
 * Unit tests for PosResponses.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PosResponses;
use OCA\Pipelinq\Service\InvalidTenderException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A refused tender answers its own message and status.
 */
#[CoversClass(\OCA\Pipelinq\Controller\PosResponses::class)]
#[UsesClass(\OCA\Pipelinq\Service\InvalidTenderException::class)]
class PosResponsesTest extends TestCase {

	/**
	 * A refused tender is answered with its message and status, and nothing is logged.
	 *
	 * @return void
	 */
	public function testARefusedTenderAnswersItsOwnStatus(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$responses = new PosResponses(l10n: $this->createMock(originalClassName: IL10N::class), logger: $logger);

		$response = $responses->run(
			respond: static function (): JSONResponse {
				throw new InvalidTenderException('The tenders do not add up to the total.', 409);
			},
			logLabel: 'split tender'
		);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'The tenders do not add up to the total.'], $response->getData());
	}//end testARefusedTenderAnswersItsOwnStatus()
}//end class
