<?php

/**
 * Stored-object shape tests for the BrpClientStamping trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use OCA\Pipelinq\Service\Support\BrpClientStamping;
use PHPUnit\Framework\TestCase;

/**
 * A stored client or person is read as an array whatever shape the object service returns it in.
 *
 * @covers \OCA\Pipelinq\Service\Support\BrpClientStamping
 */
class BrpClientStampingStoredShapesTest extends TestCase {

	/**
	 * Build a host around a recording object service.
	 *
	 * @param array<string,string> $config  App config values by key.
	 * @param mixed                $found   What find() returns.
	 * @param mixed                $all     What findAll() returns.
	 * @param bool                 $failing Whether the object service throws.
	 *
	 * @return object The host; its public `saved` and `errors` arrays record what happened.
	 */
	private function host(array $config, mixed $found=null, mixed $all=[], bool $failing=false): object {
		$service = new class($found, $all, $failing) {
			public array $saved = [];

			public function __construct(private mixed $found, private mixed $all, private bool $failing) {
			}

			public function find(...$args): mixed {
				if ($this->failing === true) {
					throw new \RuntimeException('down');
				}

				return $this->found;
			}

			public function saveObject(...$args): mixed {
				$this->saved[] = $args['object'];
				return $args['object'];
			}

			public function findAll(...$args): mixed {
				if ($this->failing === true) {
					throw new \RuntimeException('down');
				}

				return $this->all;
			}
		};

		$appConfig = new class($config) {
			public function __construct(private array $config) {
			}

			public function getValueString(string $app, string $key, string $default=''): string {
				return ($this->config[$key] ?? $default);
			}
		};

		$logger = new class {
			public array $errors = [];

			public function error(string $message, array $context=[]): void {
				$this->errors[] = $message;
			}
		};

		return new class($service, $appConfig, $logger) {
			use BrpClientStamping;

			public function __construct(public object $service, public object $appConfig, public object $logger) {
			}

			public function getObjectService(): object {
				return $this->service;
			}

			private function savedOrFallback(mixed $saved, array $fallback): array {
				return (is_array($saved) === true) ? $saved : $fallback;
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A stored person is read as an array, serialised, or empty.
	 *
	 * @return void
	 */
	public function testPersonRowAndClientAsArrayShapes(): void {
		$host = $this->host([]);
		$serialisable = new class {
			public function jsonSerialize(): array {
				return ['k' => 'v'];
			}
		};

		$this->assertSame(['a' => 1], $host->call('personRow', ['a' => 1]));
		$this->assertSame(['k' => 'v'], $host->call('personRow', $serialisable));
		$this->assertSame([], $host->call('personRow', new \stdClass()));
		$this->assertSame(['k' => 'v'], $host->call('clientAsArray', $serialisable));
		$this->assertSame([], $host->call('clientAsArray', 'text'));
	}//end testPersonRowAndClientAsArrayShapes()
}//end class
