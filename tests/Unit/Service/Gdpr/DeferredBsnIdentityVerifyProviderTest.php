<?php

/**
 * Unit tests for DeferredBsnIdentityVerifyProvider.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Gdpr;

use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyResult;
use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The stand-in registered at boot: the real provider is built on the first verification only.
 */
final class DeferredBsnIdentityVerifyProviderTest extends TestCase {

	/**
	 * The provider id is answered without building the real provider.
	 *
	 * @return void
	 */
	public function testTheIdNeedsNoRealProvider(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$provider = new DeferredBsnIdentityVerifyProvider(
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: PipelinqBsnIdentityVerifyProvider::PROVIDER_ID, actual: $provider->getProviderId());
	}//end testTheIdNeedsNoRealProvider()

	/**
	 * A verification is the real provider's, which is built once.
	 *
	 * @return void
	 */
	public function testAVerificationIsTheRealProvidersBuiltOnce(): void {
		$case   = ['bsn' => '999993653'];
		$result = IdentityVerifyResult::verified(providerId: PipelinqBsnIdentityVerifyProvider::PROVIDER_ID);
		$real   = $this->createMock(originalClassName: PipelinqBsnIdentityVerifyProvider::class);
		$real->expects($this->exactly(count: 2))->method('verify')->with('case-1', $case)->willReturn(value: $result);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(PipelinqBsnIdentityVerifyProvider::class)->willReturn(value: $real);

		$provider = new DeferredBsnIdentityVerifyProvider(
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: $result, actual: $provider->verify(caseUuid: 'case-1', case: $case));
		$this->assertSame(expected: $result, actual: $provider->verify(caseUuid: 'case-1', case: $case));
	}//end testAVerificationIsTheRealProvidersBuiltOnce()

	/**
	 * A real provider that cannot be built fails closed: never verified.
	 *
	 * @return void
	 */
	public function testAProviderThatCannotBeBuiltFailsClosed(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(exception: new RuntimeException(message: 'no BRP client'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$result = (new DeferredBsnIdentityVerifyProvider(container: $container, logger: $logger))
			->verify(caseUuid: 'case-1', case: ['bsn' => '999993653']);

		$this->assertSame(expected: IdentityVerifyResult::STATUS_FAILED, actual: $result->getStatus());
		$this->assertSame(expected: PipelinqBsnIdentityVerifyProvider::PROVIDER_ID, actual: $result->getProviderId());
	}//end testAProviderThatCannotBeBuiltFailsClosed()
}//end class
