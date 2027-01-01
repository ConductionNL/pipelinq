<?php

/**
 * Tests of the WritesDsarSourceMarker trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair\Support;

use OCA\Pipelinq\Repair\DsarMigrationSource;
use OCA\Pipelinq\Repair\Support\WritesDsarSourceMarker;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * A logger that keeps every line.
 */
final class MarkerRecordingLogger extends AbstractLogger {

	/**
	 * Lines logged so far, as [level, message, context].
	 *
	 * @var array<int, array{string, string, array<string, mixed>}>
	 */
	public array $lines = [];

	/**
	 * Keep one line.
	 *
	 * @param mixed              $level   The level.
	 * @param string|\Stringable $message The message.
	 * @param array              $context The context.
	 *
	 * @return void
	 */
	public function log($level, string|\Stringable $message, array $context=[]): void {
		$this->lines[] = [(string)$level, (string)$message, $context];
	}
}

/**
 * A host for the trait: it provides the logger and the acting user.
 */
final class MarkerHost {

	use WritesDsarSourceMarker;

	/**
	 * Build a host.
	 *
	 * @param MarkerRecordingLogger $logger The logger the trait writes to.
	 *
	 * @return void
	 */
	public function __construct(public MarkerRecordingLogger $logger) {
	}

	/**
	 * The acting user the trait asks the host for.
	 *
	 * @return IUser|null
	 */
	private function resolveActingUser(): ?IUser {
		return null;
	}

	/**
	 * Expose the trait's entry point.
	 *
	 * @param DsarMigrationSource  $source  The source.
	 * @param array<string, mixed> $request The verzoek.
	 *
	 * @return void
	 */
	public function run(DsarMigrationSource $source, array $request): void {
		$this->writeMarker(source: $source, request: $request);
	}
}

/**
 * Tests of the source marker write-back.
 */
#[CoversTrait(WritesDsarSourceMarker::class)]
#[UsesClass(\OCA\Pipelinq\Repair\DsarMigrationSource::class)]
final class WritesDsarSourceMarkerTest extends TestCase {

	/**
	 * The verzoek is saved back without its null properties, keyed on its id.
	 *
	 * @return void
	 */
	public function testMarkerIsSavedWithoutNullsUnderTheRequestId(): void {
		$service = new class {

			/**
			 * Every saveObject call, as its argument list.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Keep the call.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return void
			 */
			public function saveObject(...$args): void {
				$this->calls[] = $args;
			}
		};
		$logger = new MarkerRecordingLogger();
		(new MarkerHost($logger))->run(
			new DsarMigrationSource(objectService: $service, registerId: '7', requestSchema: '9'),
			['id' => 'abc', 'migratedTo' => 'case-1', 'uitkomst' => null]
		);

		$this->assertCount(expectedCount: 1, haystack: $service->calls);
		$saved = $service->calls[0];
		$this->assertSame(expected: ['id' => 'abc', 'migratedTo' => 'case-1'], actual: $saved[0]);
		$this->assertSame(expected: 'abc', actual: $saved[1]->uuid);
		$this->assertSame(expected: '7', actual: (string)$saved[1]->target->register);
		$this->assertSame(expected: '9', actual: (string)$saved[1]->target->schema);
		$this->assertSame(expected: [], actual: $logger->lines);
	}

	/**
	 * A failing save is logged as info and never rethrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndSwallowed(): void {
		$service = new class {

			/**
			 * Fail as an unreachable folder does.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return void
			 */
			public function saveObject(...$args): void {
				throw new \RuntimeException('folder is unreachable');
			}
		};
		$logger = new MarkerRecordingLogger();
		(new MarkerHost($logger))->run(
			new DsarMigrationSource(objectService: $service, registerId: '7', requestSchema: '9'),
			['id' => 'abc', 'migratedTo' => 'case-1']
		);

		$this->assertCount(expectedCount: 1, haystack: $logger->lines);
		$this->assertSame(expected: 'info', actual: $logger->lines[0][0]);
		$this->assertSame(expected: 'abc', actual: $logger->lines[0][2]['verzoek']);
		$this->assertSame(expected: 'case-1', actual: $logger->lines[0][2]['case']);
		$this->assertSame(expected: 'folder is unreachable', actual: $logger->lines[0][2]['exception']);
	}
}
