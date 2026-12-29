<?php

/**
 * TemporaryFileRemoval: a temporary file is deleted, and a failed delete is logged, not thrown.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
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

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\TemporaryFileRemoval;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The trait on a small host class that holds a logger, as its users do.
 */
#[CoversClass(\OCA\Pipelinq\Util\TemporaryFileRemoval::class)]
class TemporaryFileRemovalTest extends TestCase {

	/**
	 * A host that exposes the trait's private method.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function host(LoggerInterface $logger): object {
		return new class($logger) {
			use TemporaryFileRemoval;

			/**
			 * @param LoggerInterface $logger The logger.
			 */
			public function __construct(private LoggerInterface $logger) {
			}

			/**
			 * @param File|null $file    The file.
			 * @param string    $failure The log message.
			 *
			 * @return void
			 */
			public function remove(?File $file, string $failure): void {
				$this->deleteTemporaryFile(file: $file, failure: $failure);
			}
		};
	}//end host()

	/**
	 * A written file is deleted and nothing is logged.
	 *
	 * @return void
	 */
	public function testAFileIsDeleted(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method(constraint: 'error');
		$file = $this->createMock(originalClassName: File::class);
		$file->expects($this->once())->method(constraint: 'delete');

		$this->host(logger: $logger)->remove(file: $file, failure: 'could not delete');
	}//end testAFileIsDeleted()

	/**
	 * No file means nothing to delete and nothing to log.
	 *
	 * @return void
	 */
	public function testNoFileDoesNothing(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method(constraint: 'error');

		$this->host(logger: $logger)->remove(file: null, failure: 'could not delete');
	}//end testNoFileDoesNothing()

	/**
	 * A failed delete is logged with the caller's message and the error, and not thrown.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsLoggedNotThrown(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method(constraint: 'error')
			->with('could not delete', ['exception' => 'disk gone']);
		$file = $this->createMock(originalClassName: File::class);
		$file->expects($this->once())->method(constraint: 'delete')->willThrowException(exception: new RuntimeException(message: 'disk gone'));

		$this->host(logger: $logger)->remove(file: $file, failure: 'could not delete');
	}//end testAFailedDeleteIsLoggedNotThrown()
}//end class
