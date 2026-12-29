<?php

/**
 * Behavioural tests for the IngestVendorContacts trait.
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

use OCA\Pipelinq\Service\Support\IngestVendorContacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Finding the contact behind a vendor by KvK, VAT or e-mail, and creating one when none matches.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\IngestVendorContacts::class)]
class IngestVendorContactsTest extends TestCase {

	/**
	 * Build a host with a fake contacts manager, vcard service and logger.
	 *
	 * @param array<string, array<int, array<string, string>>> $index     Search term to results.
	 * @param bool                                             $enabled   Whether the contacts manager is enabled.
	 * @param string|null                                      $synced    What the vcard service answers.
	 * @param bool                                             $throwing  Whether getting the manager throws.
	 *
	 * @return object The host.
	 */
	private function host(array $index = [], bool $enabled = true, ?string $synced = null, bool $throwing = false): object {
		return new class($index, $enabled, $synced, $throwing) {
			use IngestVendorContacts;

			/** @var array<int, string> */
			public array $searched = [];

			/** @var array<int, string> */
			public array $logged = [];

			/** @var array<int, array<int, mixed>> */
			public array $synced = [];

			public object $container;

			public object $logger;

			public object $contactVcardService;

			/**
			 * @param array<string, array<int, array<string, string>>> $index    Search term to results.
			 * @param bool                                             $enabled  Whether enabled.
			 * @param string|null                                      $answer   The vcard answer.
			 * @param bool                                             $throwing Whether the container throws.
			 */
			public function __construct(array $index, bool $enabled, ?string $answer, bool $throwing) {
				$self = $this;
				$manager = new class($self, $index, $enabled) {
					public function __construct(private object $host, private array $index, private bool $enabled) {
					}

					public function isEnabled(): bool {
						return $this->enabled;
					}

					public function search(string $term, array $fields, array $options): array {
						$this->host->searched[] = $term;
						return ($this->index[$term] ?? []);
					}
				};
				$this->container = new class($manager, $throwing) {
					public function __construct(private object $manager, private bool $throwing) {
					}

					public function get(string $id): object {
						if ($this->throwing === true) {
							throw new \RuntimeException('no container');
						}

						return $this->manager;
					}
				};
				$this->logger = new class($self) {
					public function __construct(private object $host) {
					}

					public function warning(string $message, array $context = []): void {
						$this->host->logged[] = 'warning: ' . $message;
					}

					public function error(string $message, array $context = []): void {
						$this->host->logged[] = 'error: ' . $message;
					}

					public function info(string $message, array $context = []): void {
						$this->host->logged[] = 'info: ' . $message;
					}
				};
				$this->contactVcardService = new class($self, $answer) {
					public function __construct(private object $host, private ?string $answer) {
					}

					public function syncToContacts(string $type, string $id): ?string {
						$this->host->synced[] = [$type, $id];
						return $this->answer;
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
	 * The search terms keep the priority order and drop empty ones.
	 *
	 * @return void
	 */
	public function testSearchTermsKeepPriorityAndDropEmpty(): void {
		$terms = $this->host()->call('contactSearchTerms', ['kvkNumber' => '123', 'vatNumber' => '', 'email' => 'a@b.nl']);

		$this->assertSame(['123', 'a@b.nl'], array_values($terms));
	}//end testSearchTermsKeepPriorityAndDropEmpty()

	/**
	 * The first result with a non-empty UID wins; no result or an empty UID gives null.
	 *
	 * @return void
	 */
	public function testFirstResultUid(): void {
		$host = $this->host();

		$this->assertSame('u1', $host->call('firstResultUid', [['UID' => 'u1'], ['UID' => 'u2']]));
		$this->assertNull($host->call('firstResultUid', []));
		$this->assertNull($host->call('firstResultUid', [['UID' => '']]));
		$this->assertNull($host->call('firstResultUid', [['FN' => 'No uid']]));
	}//end testFirstResultUid()

	/**
	 * A KvK match is found first and the later terms are not searched.
	 *
	 * @return void
	 */
	public function testAKvkMatchStopsTheSearch(): void {
		$host = $this->host(['123' => [['UID' => 'kvk-uid']], 'NL001' => [['UID' => 'vat-uid']]]);

		$uid = $host->call('resolveOrCreateContact', ['kvkNumber' => '123', 'vatNumber' => 'NL001', 'email' => 'a@b.nl']);

		$this->assertSame('kvk-uid', $uid);
		$this->assertSame(['123'], $host->searched);
		$this->assertSame([], $host->synced);
	}//end testAKvkMatchStopsTheSearch()

	/**
	 * Without a KvK or VAT match the e-mail address finds the contact.
	 *
	 * @return void
	 */
	public function testTheEmailAddressIsTheLastResort(): void {
		$host = $this->host(['a@b.nl' => [['UID' => 'mail-uid']]]);

		$uid = $host->call('resolveOrCreateContact', ['kvkNumber' => '123', 'vatNumber' => 'NL001', 'email' => 'a@b.nl']);

		$this->assertSame('mail-uid', $uid);
		$this->assertSame(['123', 'NL001', 'a@b.nl'], $host->searched);
	}//end testTheEmailAddressIsTheLastResort()

	/**
	 * A disabled contacts manager gives null and a warning, without searching.
	 *
	 * @return void
	 */
	public function testADisabledContactsManagerGivesNull(): void {
		$host = $this->host(['123' => [['UID' => 'x']]], false);

		$this->assertNull($host->call('resolveOrCreateContact', ['kvkNumber' => '123']));
		$this->assertSame([], $host->searched);
		$this->assertSame(['warning: PVM ingest: Contacts IManager not available'], $host->logged);
	}//end testADisabledContactsManagerGivesNull()

	/**
	 * A failure while resolving is logged and gives null.
	 *
	 * @return void
	 */
	public function testAFailureGivesNullAndIsLogged(): void {
		$host = $this->host([], true, null, true);

		$this->assertNull($host->call('resolveOrCreateContact', ['kvkNumber' => '123']));
		$this->assertSame(['error: PVM ingest: contact resolution failed'], $host->logged);
	}//end testAFailureGivesNullAndIsLogged()

	/**
	 * With no match the vcard service creates the contact and its UID is used.
	 *
	 * @return void
	 */
	public function testNoMatchCreatesAContact(): void {
		$host = $this->host([], true, 'created-uid');

		$uid = $host->call('resolveOrCreateContact', ['kvkNumber' => '123']);

		$this->assertSame('created-uid', $uid);
		$this->assertCount(1, $host->synced);
		$this->assertSame('contact', $host->synced[0][0]);
		$this->assertStringStartsWith('pvm-ingest-', $host->synced[0][1]);
	}//end testNoMatchCreatesAContact()

	/**
	 * When the vcard service writes nothing the UID is derived from name and KvK number.
	 *
	 * @return void
	 */
	public function testAGeneratedUidWhenNothingCouldBeWritten(): void {
		$host = $this->host([], true, '');
		$vendor = ['name' => 'Acme', 'kvkNumber' => '123'];

		$uid = $host->call('resolveOrCreateContact', $vendor);

		$this->assertSame('pvm-' . md5('Acme123'), $uid);
		$this->assertSame($uid, $host->call('generatedContactUid', $vendor));
		$this->assertNotSame($uid, $host->call('generatedContactUid', ['name' => 'Other', 'kvkNumber' => '123']));
	}//end testAGeneratedUidWhenNothingCouldBeWritten()
}//end class
