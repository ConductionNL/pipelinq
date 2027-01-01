<?php

/**
 * Behavioural tests for the ContainerObjectServiceLookup trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * The container's ObjectService is returned; a failure logs the given line.
 */
#[CoversTrait(\OCA\Pipelinq\Util\ContainerObjectServiceLookup::class)]
class ContainerObjectServiceLookupTest extends TestCase {

	/**
	 * Build a host over the given container and logger.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return object The host.
	 */
	private function host(ContainerInterface $container, LoggerInterface $logger): object {
		return new class($container, $logger) {
			use ContainerObjectServiceLookup;

			/**
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface    $logger    The logger.
			 */
			public function __construct(private ContainerInterface $container, private LoggerInterface $logger) {
			}

			/**
			 * @return object|null
			 */
			public function read(): ?object {
				return $this->objectServiceOrNull(failure: 'X: unavailable', errorKey: 'error');
			}
		};
	}//end host()

	/**
	 * @return void
	 */
	public function testLookup(): void {
		$service = new \stdClass();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($service);
		$this->assertSame($service, $this->host($container, $this->createStub(LoggerInterface::class))->read());

		$failing = $this->createStub(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('X: unavailable', ['error' => 'gone']);
		$this->assertNull($this->host($failing, $logger)->read());
	}//end testLookup()
}//end class
