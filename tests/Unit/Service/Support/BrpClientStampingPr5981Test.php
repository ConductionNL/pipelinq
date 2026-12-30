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
use OCA\Pipelinq\Service\Support\BrpActorAndStorage;
use OCA\Pipelinq\Service\Support\BrpClientStamping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A verified BRP lookup stamps the client and the contact, and the latest
 * stored person of a contact is found again.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\BrpClientStamping::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnAudit\LookupResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\LookupLinks::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\PersonFetch::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\BrpActorAndStorage::class)]
class BrpClientStampingPr5981Test extends TestCase {

	/**
	 * Build a host with a fake config, logger and object service.
	 *
	 * @param array<string, string> $config  App config values by key.
	 * @param mixed                 $found   What find answers (array, null or an Exception).
	 * @param mixed                 $all     What findAll answers (array or an Exception).
	 *
	 * @return object The host; `saved` and `errors` record what happened.
	 */
	private function host(array $config, mixed $found = null, mixed $all = []): object {
		return new class($config, $found, $all) {
			use BrpActorAndStorage;
			use BrpClientStamping;

			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/** @var array<int, string> */
			public array $errors = [];

			/** @var array<int, array<string, mixed>> */
			public array $findAllConfigs = [];

			public object $appConfig;

			public object $logger;

			public object $registerResolver;

			private object $objectService;

			/**
			 * @param array<string, string> $config The config.
			 * @param mixed                 $found  The find answer.
			 * @param mixed                 $all    The findAll answer.
			 */
			public function __construct(array $config, mixed $found, mixed $all) {
				$self = $this;
				$this->appConfig = new class($config) {
					public function __construct(private array $config) {
					}

					public function getValueString(string $app, string $key, string $default = ''): string {
						return ($this->config[$key] ?? $default);
					}
				};
				$this->registerResolver = new class($config) {
					public function __construct(private array $config) {
					}

					public function resolve(string $logicalName = 'default'): string {
						return ($this->config['register'] ?? '');
					}
				};
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function error(string $message, array $context = []): void {
						$this->host->errors[] = $message;
					}
				};
				$this->objectService = new class($self, $found, $all) {
					public function __construct(private object $host, private mixed $found, private mixed $all) {
					}

					public function find(mixed ...$args): mixed {
						if ($this->found instanceof \Throwable) {
							throw $this->found;
						}

						return $this->found;
					}

					public function findAll(array $config = []): mixed {
						$this->host->findAllConfigs[] = $config;
						if ($this->all instanceof \Throwable) {
							throw $this->all;
						}

						return $this->all;
					}

					public function saveObject(mixed ...$args): array {
						$this->host->saved[] = ['object' => $args['object'], 'uuid' => $args['options']->uuid];
						return $args['object'];
					}
				};
			}

			/**
			 * @return object The fake object service.
			 */
			private function getObjectService(): object {
				return $this->objectService;
			}

			/**
			 * Call any private trait method.
			 *
			 * @param string            $name The method.
			 * @param array<int, mixed> $args The arguments.
			 *
			 * @return mixed What it answers.
			 */
			public function call(string $name, array $args): mixed {
				return $this->$name(...$args);
			}
		};
	}

	/**
	 * A fixed lookup time.
	 *
	 * @return DateTimeImmutable The moment.
	 */
	private function at(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-01T10:00:00+00:00');
	}

	/**
	 * A fetch of a person.
	 *
	 * @param array<string, mixed>|null $person The person.
	 *
	 * @return PersonFetch The fetch.
	 */
	private function fetch(?array $person): PersonFetch {
		return new PersonFetch(person: $person, result: new LookupResult(outcome: 'succeeded'), fromCache: false, durationMs: null);
	}

	/**
	 * The client gets the verification time, the BRP source and the check id.
	 *
	 * @return void
	 */
	public function testClientIsStampedWithVerificationAndKeepsItsFields(): void {
		$host = $this->host(['register' => 'r', 'client_schema' => 's'], ['name' => 'Acme']);
		$host->call('stampClientIdentity', [new LookupLinks(contactId: 'c1', clientId: 'cl1', identityCheck: 'chk-9'), $this->at()]);

		$this->assertCount(1, $host->saved);
		$this->assertSame('cl1', $host->saved[0]['uuid']);
		$this->assertSame(
			['name' => 'Acme', 'identityVerifiedAt' => '2026-12-01T10:00:00+00:00', 'identityVerifiedVia' => 'BRP', 'identityCheck' => 'chk-9'],
			$host->saved[0]['object']
		);
	}

	/**
	 * Without an identity check id the field is left out.
	 *
	 * @return void
	 */
	public function testClientWithoutIdentityCheckGetsNoCheckField(): void {
		$host = $this->host(['register' => 'r', 'client_schema' => 's'], ['name' => 'Acme']);
		$host->call('stampClientIdentity', [new LookupLinks(contactId: 'c1', clientId: 'cl1', identityCheck: ''), $this->at()]);

		$this->assertArrayNotHasKey('identityCheck', $host->saved[0]['object']);
	}

	/**
	 * With no register or no client schema configured nothing is saved.
	 *
	 * @return void
	 */
	public function testClientIsNotStampedWithoutConfiguredRegisterAndSchema(): void {
		$host = $this->host(['register' => 'r'], ['name' => 'Acme']);
		$host->call('stampClientIdentity', [new LookupLinks(contactId: 'c1', clientId: 'cl1', identityCheck: ''), $this->at()]);

		$this->assertSame([], $host->saved);
	}

	/**
	 * A client that does not exist is not created by the stamp.
	 *
	 * @return void
	 */
	public function testMissingClientIsNotCreated(): void {
		$host = $this->host(['register' => 'r', 'client_schema' => 's'], null);
		$host->call('stampClientIdentity', [new LookupLinks(contactId: 'c1', clientId: 'cl1', identityCheck: ''), $this->at()]);

		$this->assertSame([], $host->saved);
	}

	/**
	 * A failing store is logged and does not escape.
	 *
	 * @return void
	 */
	public function testClientStampFailureIsLoggedNotThrown(): void {
		$host = $this->host(['register' => 'r', 'client_schema' => 's'], new \RuntimeException('down'));
		$host->call('stampClientIdentity', [new LookupLinks(contactId: 'c1', clientId: 'cl1', identityCheck: ''), $this->at()]);

		$this->assertSame(['client identity stamp failed'], $host->errors);
		$this->assertSame([], $host->saved);
	}

	/**
	 * The contact gets the verified flag, the BRP person id and the secrecy flag.
	 *
	 * @return void
	 */
	public function testContactIsStampedWithVerifiedBsnAndSecrecy(): void {
		$host = $this->host(['register' => 'r', 'contact_schema' => 'ct'], ['name' => 'Jan']);
		$person = ['@self' => ['id' => 'p-1'], 'indicationSecret' => '1'];
		$host->call('stampContactWithVerifiedBsn', ['c1', $this->fetch($person)]);

		$this->assertSame('c1', $host->saved[0]['uuid']);
		$this->assertSame(
			['name' => 'Jan', 'verifiedBSN' => true, 'brpPersonId' => 'p-1', 'secrecy' => true],
			$host->saved[0]['object']
		);
	}

	/**
	 * The plain person id is used when the person has no @self block.
	 *
	 * @return void
	 */
	public function testContactFallsBackToPlainPersonId(): void {
		$host = $this->host(['register' => 'r', 'contact_schema' => 'ct'], ['name' => 'Jan']);
		$host->call('stampContactWithVerifiedBsn', ['c1', $this->fetch(['id' => 'p-2'])]);

		$this->assertSame('p-2', $host->saved[0]['object']['brpPersonId']);
		$this->assertFalse($host->saved[0]['object']['secrecy']);
	}

	/**
	 * No contact id, no person id or no schema means no stamp.
	 *
	 * @return void
	 */
	public function testContactIsNotStampedWithoutIdsOrSchema(): void {
		$host = $this->host(['register' => 'r', 'contact_schema' => 'ct'], ['name' => 'Jan']);
		$host->call('stampContactWithVerifiedBsn', ['', $this->fetch(['id' => 'p-2'])]);
		$host->call('stampContactWithVerifiedBsn', ['c1', $this->fetch(null)]);

		$noSchema = $this->host(['register' => 'r'], ['name' => 'Jan']);
		$noSchema->call('stampContactWithVerifiedBsn', ['c1', $this->fetch(['id' => 'p-2'])]);

		$this->assertSame([], $host->saved);
		$this->assertSame([], $noSchema->saved);
	}

	/**
	 * A contact that does not exist is not created, and a failing store is logged.
	 *
	 * @return void
	 */
	public function testContactStampSkipsMissingAndLogsFailure(): void {
		$missing = $this->host(['register' => 'r', 'contact_schema' => 'ct'], null);
		$missing->call('stampContactWithVerifiedBsn', ['c1', $this->fetch(['id' => 'p-2'])]);
		$this->assertSame([], $missing->saved);

		$failing = $this->host(['register' => 'r', 'contact_schema' => 'ct'], new \RuntimeException('down'));
		$failing->call('stampContactWithVerifiedBsn', ['c1', $this->fetch(['id' => 'p-2'])]);
		$this->assertSame(['contact stamp with verifiedBSN failed'], $failing->errors);
	}

	/**
	 * The most recently fetched person linked to the contact is answered.
	 *
	 * @return void
	 */
	public function testLatestPersonForContactIsTheMostRecentlyFetched(): void {
		$rows = [
			['id' => 'old', 'fetchedOn' => '2026-01-01'],
			['id' => 'new', 'fetchedOn' => '2026-06-01'],
			['id' => 'mid', 'fetchedOn' => '2026-03-01'],
		];
		$host = $this->host(['register' => 'r', 'brpPersoon_schema' => 'bp'], null, $rows);

		$this->assertSame('new', $host->call('findLatestPersonForContact', ['c1'])['id']);
		$this->assertSame(
			['filters' => ['gekoppeldContact' => 'c1', 'register' => 'r', 'schema' => 'bp']],
			$host->findAllConfigs[0]
		);
	}

	/**
	 * Without the person schema nothing is searched; a failing search is logged and answers null.
	 *
	 * @return void
	 */
	public function testLatestPersonIsNullWithoutSchemaAndOnFailure(): void {
		$none = $this->host(['register' => 'r'], null, [['id' => 'x']]);
		$this->assertNull($none->call('findLatestPersonForContact', ['c1']));
		$this->assertSame([], $none->findAllConfigs);

		$failing = $this->host(['register' => 'r', 'brpPersoon_schema' => 'bp'], null, new \RuntimeException('down'));
		$this->assertNull($failing->call('findLatestPersonForContact', ['c1']));
		$this->assertSame(['findLatestPersoonForContact failed'], $failing->errors);
	}

	/**
	 * Rows given as objects with jsonSerialize are read; other values read as empty.
	 *
	 * @return void
	 */
	public function testPersonRowReadsArraysAndJsonSerializableObjects(): void {
		$host = $this->host([]);
		$object = new class() implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'o1'];
			}
		};

		$this->assertSame(['id' => 'a'], $host->call('personRow', [['id' => 'a']]));
		$this->assertSame(['id' => 'o1'], $host->call('personRow', [$object]));
		$this->assertSame([], $host->call('personRow', [new \stdClass()]));
		$this->assertSame(['id' => 'o1'], $host->call('clientAsArray', [$object]));
		$this->assertSame([], $host->call('clientAsArray', ['text']));
	}
}
