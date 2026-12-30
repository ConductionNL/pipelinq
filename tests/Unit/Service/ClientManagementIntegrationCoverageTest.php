<?php

/**
 * ClientManagementIntegration: each answer of onContactDeleted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ClientManagementIntegration;
use OCA\Pipelinq\Service\ConsentService;
use OCA\Pipelinq\Service\IntegriqConsentClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\ClientManagementIntegration::class)]
class ClientManagementIntegrationCoverageTest extends TestCase {

	/**
	 * An empty contact id touches nothing.
	 *
	 * @return void
	 */
	public function testEmptyContactIdIsANoOp(): void {
		$consent = $this->createMock(ConsentService::class);
		$consent->expects($this->never())->method('deleteForContact');
		$integriq = $this->createMock(IntegriqConsentClient::class);
		$integriq->expects($this->never())->method('eraseContact');

		$integration = new ClientManagementIntegration($consent, $this->createMock(LoggerInterface::class), $integriq);
		self::assertSame(0, $integration->onContactDeleted(''));
	}//end testEmptyContactIdIsANoOp()

	/**
	 * An unrecorded integriq erasure is logged; the local delete still runs and its count is returned.
	 *
	 * @return void
	 */
	public function testUnrecordedErasureIsLoggedAndLocalDeleteRuns(): void {
		$integriq = $this->createMock(IntegriqConsentClient::class);
		$integriq->expects($this->once())->method('eraseContact')->with('c-1')->willReturn(['recorded' => false, 'code' => 'unreachable']);
		$consent = $this->createMock(ConsentService::class);
		$consent->expects($this->once())->method('deleteForContact')->with('c-1')->willReturn(3);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ClientManagementIntegration.onContactDeleted: integriq did not clear the contact link',
			['contactId' => 'c-1', 'code' => 'unreachable']
		);

		self::assertSame(3, (new ClientManagementIntegration($consent, $logger, $integriq))->onContactDeleted('c-1'));
	}//end testUnrecordedErasureIsLoggedAndLocalDeleteRuns()

	/**
	 * A local delete that throws is logged and answers zero.
	 *
	 * @return void
	 */
	public function testFailingLocalDeleteAnswersZero(): void {
		$integriq = $this->createMock(IntegriqConsentClient::class);
		$integriq->method('eraseContact')->willReturn(['recorded' => true, 'code' => '']);
		$consent = $this->createMock(ConsentService::class);
		$consent->method('deleteForContact')->willThrowException(new RuntimeException('db'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ClientManagementIntegration.onContactDeleted: failed',
			['contactId' => 'c-1', 'exception' => 'db']
		);

		self::assertSame(0, (new ClientManagementIntegration($consent, $logger, $integriq))->onContactDeleted('c-1'));
	}//end testFailingLocalDeleteAnswersZero()
}//end class
