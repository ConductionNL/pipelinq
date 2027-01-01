<?php

/**
 * Behavioural tests for the BrpRemoteFetch trait.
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

use OCA\Pipelinq\Service\BsnAudit\LookupReason;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\HaalCentraalException;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\LookupQuery;
use OCA\Pipelinq\Service\Support\BrpRemoteFetch;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Fetching a person from the cache or the BRP and shaping the answer.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\BrpRemoteFetch::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnAudit\LookupReason::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnAudit\LookupResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnValidationService::class)]
#[UsesClass(\OCA\Pipelinq\Service\HaalCentraalException::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\LookupLinks::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\LookupQuery::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\PersonFetch::class)]
class BrpRemoteFetchTest extends TestCase {

	/**
	 * Build a host with a fake cache, BRP client, opt-out store and logger.
	 *
	 * @param array<string, mixed>|null $cached The person in the cache.
	 * @param mixed                     $remote What the BRP answers: an array, null, or a Throwable to throw.
	 *
	 * @return object The host.
	 */
	private function host(?array $cached = null, mixed $remote = null): object {
		return new class($cached, $remote) {
			use BrpRemoteFetch;

			/** @var array<int, array<string, mixed>> */
			public array $cacheSets = [];

			/** @var array<int, array<int, string>> */
			public array $optOuts = [];

			/** @var array<int, string> */
			public array $errors = [];

			/** @var array<int, array<int, mixed>> */
			public array $remoteCalls = [];

			public object $cacheService;

			public object $haalCentraal;

			public object $optOut;

			public object $logger;

			/**
			 * @param array<string, mixed>|null $cached The cached person.
			 * @param mixed                     $remote The BRP answer.
			 */
			public function __construct(?array $cached, mixed $remote) {
				$self = $this;
				$this->cacheService = new class($self, $cached) {
					public function __construct(private object $host, private ?array $cached) {
					}

					public function get(string $bsn): ?array {
						return $this->cached;
					}

					public function set(array $person): array {
						$this->host->cacheSets[] = $person;
						return $person + ['cached' => true];
					}
				};
				$this->haalCentraal = new class($self, $remote) {
					public function __construct(private object $host, private mixed $remote) {
					}

					public function lookupPersoon(string $bsn, ?string $linked): ?array {
						$this->host->remoteCalls[] = [$bsn, $linked];
						if ($this->remote instanceof \Throwable) {
							throw $this->remote;
						}

						return $this->remote;
					}
				};
				$this->optOut = new class($self) {
					public function __construct(private object $host) {
					}

					public function recordFromBrpResponse(string $bsn, string $indication): void {
						$this->host->optOuts[] = [$bsn, $indication];
					}
				};
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function error(string $message, array $context = []): void {
						$this->host->errors[] = $message;
					}
				};
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A lookup query for a BSN, optionally naming a contact.
	 *
	 * @param string $contactId The linked contact.
	 *
	 * @return LookupQuery
	 */
	private function query(string $contactId = ''): LookupQuery {
		return new LookupQuery(
			rawBsn: '999990001',
			reason: new LookupReason(verzoekreden: 'zaak', purposeBinding: 'zorg', linkedRequest: 'req-1', vogScreening: false),
			basis: 'wettelijke taak',
			links: new LookupLinks(contactId: $contactId, clientId: '', identityCheck: ''),
		);
	}//end query()

	/**
	 * A cached person answers without asking the BRP.
	 *
	 * @return void
	 */
	public function testACachedPersonSkipsTheBrp(): void {
		$host = $this->host(['naam' => 'Jan']);

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertTrue($fetch->fromCache);
		$this->assertSame(['naam' => 'Jan'], $fetch->person);
		$this->assertSame('succeeded', $fetch->result->outcome);
		$this->assertSame(200, $fetch->result->responseCode);
		$this->assertSame([], $host->remoteCalls);
	}//end testACachedPersonSkipsTheBrp()

	/**
	 * Without a cached person the BRP is asked and its person is cached and returned.
	 *
	 * @return void
	 */
	public function testAnUncachedPersonIsFetchedAndCached(): void {
		$remote = [
			'naam' => 'Jan',
			'indicationSecret' => '1',
			'_correlationId' => 'c-1',
			'_responseDurationMs' => 42,
			'_responseStatus' => 200,
			'lookupRequestId' => 'old',
		];
		$host = $this->host(null, $remote);

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertSame([['999990001', 'req-1']], $host->remoteCalls);
		$this->assertSame('succeeded', $fetch->result->outcome);
		$this->assertSame('c-1', $fetch->result->correlationId);
		$this->assertSame(42, $fetch->durationMs);
		$this->assertTrue($fetch->person['cached']);
		$this->assertSame([['999990001', '1']], $host->optOuts);
	}//end testAnUncachedPersonIsFetchedAndCached()

	/**
	 * The opt-out flag defaults to 0 when the BRP answer has no indication.
	 *
	 * @return void
	 */
	public function testTheOptOutFlagDefaultsToZero(): void {
		$host = $this->host(null, ['naam' => 'Jan']);

		$host->call('fetchPerson', $this->query());

		$this->assertSame([['999990001', '0']], $host->optOuts);
	}//end testTheOptOutFlagDefaultsToZero()

	/**
	 * A person the BRP does not know is a 404 not-found and nothing is cached.
	 *
	 * @return void
	 */
	public function testAnUnknownPersonIsNotFound(): void {
		$host = $this->host(null, null);

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertNull($fetch->person);
		$this->assertSame('not-found', $fetch->result->outcome);
		$this->assertSame(404, $fetch->result->responseCode);
		$this->assertSame([], $host->cacheSets);
	}//end testAnUnknownPersonIsNotFound()

	/**
	 * A BRP failure with a status code is an error with that code and correlation id.
	 *
	 * @return void
	 */
	public function testABrpFailureKeepsItsStatusAndCorrelationId(): void {
		$host = $this->host(null, new HaalCentraalException('bad', 503, 'c-9'));

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertNull($fetch->person);
		$this->assertSame('error', $fetch->result->outcome);
		$this->assertSame(503, $fetch->result->responseCode);
		$this->assertSame('c-9', $fetch->result->correlationId);
		$this->assertSame([], $host->cacheSets);
	}//end testABrpFailureKeepsItsStatusAndCorrelationId()

	/**
	 * A BRP failure without a status code is a timeout.
	 *
	 * @return void
	 */
	public function testABrpFailureWithoutStatusIsATimeout(): void {
		$host = $this->host(null, new HaalCentraalException('slow'));

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertSame('timeout', $fetch->result->outcome);
		$this->assertSame(0, $fetch->result->responseCode);
	}//end testABrpFailureWithoutStatusIsATimeout()

	/**
	 * Any other failure is logged and answers a 500 error.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsLoggedAndAnswersAnError(): void {
		$host = $this->host(null, new \RuntimeException('boom'));

		$fetch = $host->call('fetchPerson', $this->query());

		$this->assertNull($fetch->person);
		$this->assertSame('error', $fetch->result->outcome);
		$this->assertSame(500, $fetch->result->responseCode);
		$this->assertSame(['Unexpected BRP lookup failure'], $host->errors);
	}//end testAnUnexpectedFailureIsLoggedAndAnswersAnError()

	/**
	 * The meta of a BRP answer defaults to status 200 and no correlation id or duration.
	 *
	 * @return void
	 */
	public function testRemoteMetaDefaults(): void {
		$fetch = $this->host()->call('remoteMeta', []);

		$this->assertSame(200, $fetch->result->responseCode);
		$this->assertNull($fetch->result->correlationId);
		$this->assertNull($fetch->durationMs);
		$this->assertFalse($fetch->fromCache);
	}//end testRemoteMetaDefaults()

	/**
	 * The cached person has no meta keys, a hashed BSN and the linked contact when there is one.
	 *
	 * @return void
	 */
	public function testRemotePersonShape(): void {
		$host = $this->host();
		$remote = ['naam' => 'Jan', '_correlationId' => 'c', '_responseDurationMs' => 1, '_responseStatus' => 200, 'lookupRequestId' => 'x', 'gekoppeldContact' => 'y'];

		$plain = $host->call('remotePerson', $remote, $this->query());
		$linked = $host->call('remotePerson', $remote, $this->query('contact-1'));

		$this->assertSame(['naam' => 'Jan', 'bsnHash' => BsnValidationService::hash('999990001')], $plain);
		$this->assertSame('contact-1', $linked['gekoppeldContact']);
	}//end testRemotePersonShape()
}//end class
