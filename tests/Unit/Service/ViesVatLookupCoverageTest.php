<?php

/**
 * Coverage tests for ViesVatLookup's refusals and failures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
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

use OCA\Pipelinq\Service\ClientIdentifierChecks;
use OCA\Pipelinq\Service\ViesVatLookup;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A VIES service class the container may answer, whose check fails.
 */
class ViesVatLookupCoverageFailingVies {

	/**
	 * Always fails, as VIES does when its upstream is down.
	 *
	 * @param string $administrationId The administration.
	 * @param string $vatId            The VAT number.
	 *
	 * @return array<string,mixed>
	 */
	public function validate(string $administrationId, string $vatId): array {
		throw new RuntimeException('VIES upstream down');
	}//end validate()
}//end class

/**
 * Unresolvable, unknown and failing VIES services degrade to unchecked or unavailable.
 */
#[CoversClass(\OCA\Pipelinq\Service\ViesVatLookup::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
class ViesVatLookupCoverageTest extends TestCase {

	/**
	 * The lookup with shillinq enabled, over the given container answer and class.
	 *
	 * @param mixed                $answer The container's answer, or a Throwable to throw.
	 * @param string               $class  The VIES class name.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return ViesVatLookup
	 */
	private function lookup(mixed $answer, string $class=ViesVatLookupCoverageFailingVies::class, ?LoggerInterface $logger=null): ViesVatLookup {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($answer instanceof \Throwable) {
			$container->method('get')->willThrowException($answer);
		} else {
			$container->method('get')->willReturn($answer);
		}

		return new ViesVatLookup($container, $apps, $logger ?? new NullLogger(), $class);
	}//end lookup()

	/**
	 * A failing check is logged and reported unavailable.
	 *
	 * @return void
	 */
	public function testFailingCheckIsUnavailable(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: the VIES check failed',
			['exception' => 'VIES upstream down']
		);

		self::assertSame(
			['checkStatus' => ClientIdentifierChecks::STATUS_UNAVAILABLE, 'checkSource' => ViesVatLookup::SOURCE_VIES],
			$this->lookup(new ViesVatLookupCoverageFailingVies(), logger: $logger)->check('NL123456789B01')
		);
	}//end testFailingCheckIsUnavailable()

	/**
	 * An unknown class, an unresolvable service and a service without validate leave the number unchecked.
	 *
	 * @return void
	 */
	public function testMissingServiceLeavesNumberUnchecked(): void {
		$unchecked = ['checkStatus' => ClientIdentifierChecks::STATUS_UNCHECKED, 'checkSource' => ViesVatLookup::SOURCE_NO_SHILLINQ];

		self::assertSame($unchecked, $this->lookup(null, 'OCA\\Shillinq\\Service\\NoSuchVies')->check('NL1'));
		self::assertSame($unchecked, $this->lookup(new RuntimeException('not registered'))->check('NL1'));
		self::assertSame($unchecked, $this->lookup(new \stdClass())->check('NL1'));
	}//end testMissingServiceLeavesNumberUnchecked()
}//end class
