<?php

/**
 * Tests for ExportActionResponse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bi-export-and-data-warehouse-sink/specs.md#REQ-BIE-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ExportActionResponse;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An export endpoint answers the action's data, a status for the service's OCS refusals, or a logged generic 500.
 */
class ExportActionResponseTest extends TestCase {

	/**
	 * The response runner over a logger that records whether it was used.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ExportActionResponse
	 */
	private function responder(LoggerInterface $logger): ExportActionResponse {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ExportActionResponse(l10n: $l10n, logger: $logger);
	}//end responder()

	/**
	 * A successful action answers its data with 200 and logs nothing.
	 *
	 * @return void
	 */
	public function testASuccessfulActionAnswersItsData(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = $this->responder(logger: $logger)->respond(action: static fn (): array => ['sinks' => []], label: 'ExportController::list');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['sinks' => []], actual: $response->getData());
	}//end testASuccessfulActionAnswersItsData()

	/**
	 * The service's OCS refusals keep their status and message and are not logged.
	 *
	 * @return void
	 */
	public function testOcsRefusalsKeepTheirStatusAndMessage(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$cases = [
			[new OCSNotFoundException('No such sink'), Http::STATUS_NOT_FOUND],
			[new OCSForbiddenException('Not allowed'), Http::STATUS_FORBIDDEN],
			[new OCSBadRequestException('Bad schedule'), Http::STATUS_UNPROCESSABLE_ENTITY],
		];
		foreach ($cases as [$failure, $status]) {
			$response = $this->responder(logger: $logger)->respond(
				action: static function () use ($failure): never {
					throw $failure;
				},
				label: 'ExportController::save'
			);

			self::assertSame(expected: $status, actual: $response->getStatus());
			self::assertSame(expected: ['error' => $failure->getMessage()], actual: $response->getData());
		}
	}//end testOcsRefusalsKeepTheirStatusAndMessage()

	/**
	 * Any other failure is logged under its label and answered as a generic 500 that leaks nothing.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsLoggedAndAnsweredGenerically(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'ExportController::run failed',
			['exception' => 'secret connection string']
		);

		$response = $this->responder(logger: $logger)->respond(
			action: static function (): never {
				throw new RuntimeException('secret connection string');
			},
			label: 'ExportController::run'
		);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'An unexpected error occurred'], actual: $response->getData());
	}//end testAnUnexpectedFailureIsLoggedAndAnsweredGenerically()
}//end class
