<?php

/**
 * Behavioural tests for the BrpClientStamping trait.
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
 * A verified BRP lookup is stamped on the client and contact; the latest stored person is found.
 *
 * @covers \OCA\Pipelinq\Service\Support\BrpClientStamping
 */
class BrpClientStampingPr6025Test extends TestCase {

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
	 * The configured register and client schema.
	 *
	 * @return array<string,string>
	 */
	private function config(): array {
		return [
			'register' => 'reg',
			'client_schema' => 'client',
			'contact_schema' => 'contact',
			'brpPersoon_schema' => 'brp',
		];
	}//end config()

	/**
	 * A client gets the BRP verification stamp and keeps its other fields.
	 *
	 * @return void
	 */
	public function testStampClientIdentityWritesStamp(): void {
		$host = $this->host($this->config(), found: ['name' => 'Acme', 'identityCheck' => 'old']);
		$at = new DateTimeImmutable('2026-12-01T10:00:00+00:00');
		$host->call('stampClientIdentity', new LookupLinks('c1', 'cl1', 'passport'), $at);

		$this->assertCount(1, $host->service->saved);
		$saved = $host->service->saved[0];
		$this->assertSame('Acme', $saved['name']);
		$this->assertSame('BRP', $saved['identityVerifiedVia']);
		$this->assertSame($at->format(DATE_ATOM), $saved['identityVerifiedAt']);
		$this->assertSame('passport', $saved['identityCheck']);
	}//end testStampClientIdentityWritesStamp()

	/**
	 * An empty identity check keeps the earlier one.
	 *
	 * @return void
	 */
	public function testEmptyIdentityCheckKeepsEarlierValue(): void {
		$host = $this->host($this->config(), found: ['identityCheck' => 'old']);
		$host->call('stampClientIdentity', new LookupLinks('c1', 'cl1', ''), new DateTimeImmutable());

		$this->assertSame('old', $host->service->saved[0]['identityCheck']);
	}//end testEmptyIdentityCheckKeepsEarlierValue()

	/**
	 * Nothing is saved without configuration, for a missing client, or when the service fails.
	 *
	 * @return void
	 */
	public function testStampClientIdentitySkipsAndLogs(): void {
		$links = new LookupLinks('c1', 'cl1', 'x');

		$unconfigured = $this->host(['register' => 'reg']);
		$unconfigured->call('stampClientIdentity', $links, new DateTimeImmutable());
		$this->assertSame([], $unconfigured->service->saved);

		$missing = $this->host($this->config(), found: null);
		$missing->call('stampClientIdentity', $links, new DateTimeImmutable());
		$this->assertSame([], $missing->service->saved);

		$failing = $this->host($this->config(), failing: true);
		$failing->call('stampClientIdentity', $links, new DateTimeImmutable());
		$this->assertSame(['client identity stamp failed'], $failing->logger->errors);
	}//end testStampClientIdentitySkipsAndLogs()

	/**
	 * A contact is marked BSN-verified with the BRP person id and the secrecy flag.
	 *
	 * @return void
	 */
	public function testStampContactWithVerifiedBsn(): void {
		$host = $this->host($this->config(), found: ['name' => 'Jan']);
		$fetch = new PersonFetch(['id' => 'p9', 'indicationSecret' => '1'], new LookupResult('succeeded'), false, 1);
		$host->call('stampContactWithVerifiedBsn', 'ct1', $fetch);

		$saved = $host->service->saved[0];
		$this->assertSame('Jan', $saved['name']);
		$this->assertTrue($saved['verifiedBSN']);
		$this->assertSame('p9', $saved['brpPersonId']);
		$this->assertTrue($saved['secrecy']);
	}//end testStampContactWithVerifiedBsn()

	/**
	 * Without a contact id or a person id nothing is stamped.
	 *
	 * @return void
	 */
	public function testStampContactNeedsBothIds(): void {
		$host = $this->host($this->config(), found: ['name' => 'Jan']);
		$fetch = new PersonFetch(['id' => 'p9'], new LookupResult('succeeded'), false, 1);
		$host->call('stampContactWithVerifiedBsn', '', $fetch);
		$host->call('stampContactWithVerifiedBsn', 'ct1', new PersonFetch(['name' => 'x'], new LookupResult('succeeded'), false, 1));

		$this->assertSame([], $host->service->saved);
	}//end testStampContactNeedsBothIds()

	/**
	 * The person with the latest fetchedOn wins; a tie keeps the first.
	 *
	 * @return void
	 */
	public function testFindLatestPersonForContactPicksNewest(): void {
		$all = [
			['id' => 'a', 'fetchedOn' => '2026-01-01'],
			['id' => 'b', 'fetchedOn' => '2026-03-01'],
			['id' => 'c', 'fetchedOn' => '2026-03-01'],
		];
		$host = $this->host($this->config(), all: $all);

		$this->assertSame('b', $host->call('findLatestPersonForContact', 'ct1')['id']);
	}//end testFindLatestPersonForContactPicksNewest()

	/**
	 * No config, no results or a failing service all give null.
	 *
	 * @return void
	 */
	public function testFindLatestPersonForContactNullCases(): void {
		$this->assertNull($this->host([])->call('findLatestPersonForContact', 'ct1'));
		$this->assertNull($this->host($this->config(), all: [])->call('findLatestPersonForContact', 'ct1'));

		$failing = $this->host($this->config(), failing: true);
		$this->assertNull($failing->call('findLatestPersonForContact', 'ct1'));
		$this->assertSame(['findLatestPersoonForContact failed'], $failing->logger->errors);
	}//end testFindLatestPersonForContactNullCases()

	/**
	 * A stored person is read as an array, serialised, or empty.
	 *
	 * @return void
	 */
	public function testPersonRowAndClientAsArrayShapes(): void {
		$host = $this->host($this->config());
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
