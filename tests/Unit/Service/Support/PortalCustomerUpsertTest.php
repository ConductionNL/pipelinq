<?php

/**
 * Behavioural tests for the PortalCustomerUpsert trait.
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

use OCA\Pipelinq\Service\Support\PortalCustomerUpsert;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Finding or creating the customer contact behind a portal booking.
 */
#[CoversTrait(\OCA\Pipelinq\Service\Support\PortalCustomerUpsert::class)]
class PortalCustomerUpsertTest extends TestCase {

	private const CUSTOMER = ['name' => 'Sanne de Vries', 'email' => 'sanne@example.nl', 'phone' => '0612345678'];

	/**
	 * A host with a fake object service.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The contact schema id.
	 * @param mixed  $found    What findAll answers, or a Throwable to throw.
	 * @param mixed  $saved    What saveObject answers, or a Throwable to throw.
	 *
	 * @return object The host.
	 */
	private function host(string $register = 'reg-1', string $schema = 'contact-1', mixed $found = [], mixed $saved = null): object {
		return new class($register, $schema, $found, $saved) {
			use PortalCustomerUpsert;

			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			/** @var array<int, string> */
			public array $warnings = [];

			public object $logger;

			private object $objects;

			/**
			 * @param string $register The register id.
			 * @param string $schema   The contact schema id.
			 * @param mixed  $found    The findAll answer.
			 * @param mixed  $saved    The saveObject answer.
			 */
			public function __construct(private string $register, private string $schema, mixed $found, mixed $saved) {
				$host = $this;
				$this->logger = new class($host) {
					/**
					 * @param object $host The host.
					 */
					public function __construct(private object $host) {
					}

					public function warning(string $message): void {
						$this->host->warnings[] = $message;
					}
				};
				$this->objects = new class($host, $found, $saved) {
					/**
					 * @param object $host  The host.
					 * @param mixed  $found The findAll answer.
					 * @param mixed  $saved The saveObject answer.
					 */
					public function __construct(private object $host, private mixed $found, private mixed $saved) {
					}

					/**
					 * @param array<string, mixed> $config The query.
					 *
					 * @return mixed
					 */
					public function findAll(array $config): mixed {
						$this->host->calls[] = ['findAll', $config];
						if ($this->found instanceof \Throwable) {
							throw $this->found;
						}

						return $this->found;
					}

					/**
					 * @param array<string, mixed> $object  The object.
					 * @param mixed                $options The options.
					 *
					 * @return mixed
					 */
					public function saveObject(array $object, mixed $options): mixed {
						$this->host->calls[] = ['saveObject', $object, $options];
						if ($this->saved instanceof \Throwable) {
							throw $this->saved;
						}

						return $this->saved;
					}
				};
			}

			private function registerId(): string {
				return $this->register;
			}

			private function schemaId(string $key): string {
				return ($key === 'contact_schema') ? $this->schema : 'wrong-key';
			}

			private function getObjectService(): object {
				return $this->objects;
			}

			/**
			 * @param mixed $object The row.
			 *
			 * @return array<string, mixed>|null
			 */
			private function toArray(mixed $object): ?array {
				return is_array($object) ? $object : null;
			}

			/**
			 * @param array<string, mixed> $object The row.
			 */
			private function idOf(array $object): string {
				return (string)($object['id'] ?? '');
			}

			/**
			 * @param array{name: string, email: string, phone: string} $customer The customer.
			 */
			public function upsert(array $customer): string {
				return $this->upsertCustomer(customer: $customer);
			}
		};
	}//end host()

	/**
	 * Without a register or contact schema the email stands in for the contact and nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutAContactSchemaTheEmailIsTheToken(): void {
		$noSchema   = $this->host(schema: '');
		$noRegister = $this->host(register: '');

		$this->assertSame(expected: 'email:sanne@example.nl', actual: $noSchema->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: 'email:sanne@example.nl', actual: $noRegister->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: [], actual: $noSchema->calls);
		$this->assertSame(expected: [], actual: $noRegister->calls);
	}//end testWithoutAContactSchemaTheEmailIsTheToken()

	/**
	 * The email token is cut at 240 characters.
	 *
	 * @return void
	 */
	public function testTheEmailTokenIsCut(): void {
		$email = str_repeat('a', 300).'@example.nl';

		$token = $this->host(schema: '')->upsert(customer: ['name' => 'X', 'email' => $email, 'phone' => '']);

		$this->assertSame(expected: 'email:'.str_repeat('a', 240), actual: $token);
	}//end testTheEmailTokenIsCut()

	/**
	 * An existing contact with this email is reused, found in one row of the contact schema.
	 *
	 * @return void
	 */
	public function testAnExistingContactIsReused(): void {
		$host = $this->host(found: ['results' => [['id' => 'c-1'], ['id' => 'c-2']]]);

		$this->assertSame(expected: 'c-1', actual: $host->upsert(customer: self::CUSTOMER));
		$this->assertCount(expectedCount: 1, haystack: $host->calls);
		$this->assertSame(
			expected: ['filters' => ['register' => 'reg-1', 'schema' => 'contact-1', 'email' => 'sanne@example.nl'], 'limit' => 1],
			actual: $host->calls[0][1]
		);
	}//end testAnExistingContactIsReused()

	/**
	 * A plain list answer is read the same as a results answer.
	 *
	 * @return void
	 */
	public function testAPlainListAnswerIsRead(): void {
		$this->assertSame(expected: 'c-3', actual: $this->host(found: [['id' => 'c-3']])->upsert(customer: self::CUSTOMER));
	}//end testAPlainListAnswerIsRead()

	/**
	 * A new customer is saved in the contact schema, cut to the field lengths and marked as from the portal.
	 *
	 * @return void
	 */
	public function testANewCustomerIsCreated(): void {
		$host     = $this->host(found: ['results' => []], saved: ['id' => 'c-new']);
		$customer = ['name' => str_repeat('n', 300), 'email' => 'piet@example.nl', 'phone' => str_repeat('6', 80)];

		$this->assertSame(expected: 'c-new', actual: $host->upsert(customer: $customer));
		[$name, $object, $options] = $host->calls[1];
		$this->assertSame(expected: 'saveObject', actual: $name);
		$this->assertSame(
			expected: ['name' => str_repeat('n', 255), 'email' => 'piet@example.nl', 'phone' => str_repeat('6', 64), 'source' => 'portal'],
			actual: $object
		);
		$this->assertSame(expected: 'reg-1', actual: $options->target->register);
		$this->assertSame(expected: 'contact-1', actual: $options->target->schema);
		$this->assertNull(actual: $options->uuid);
	}//end testANewCustomerIsCreated()

	/**
	 * A failing lookup is logged and a new contact is created instead.
	 *
	 * @return void
	 */
	public function testAFailingLookupCreatesTheContact(): void {
		$host = $this->host(found: new RuntimeException('down'), saved: ['id' => 'c-new']);

		$this->assertSame(expected: 'c-new', actual: $host->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: ['Pipelinq portal: customer lookup failed'], actual: $host->warnings);
	}//end testAFailingLookupCreatesTheContact()

	/**
	 * A found row that is no object, or has no id, does not count as a contact.
	 *
	 * @return void
	 */
	public function testAnUnusableFoundRowCreatesTheContact(): void {
		$this->assertSame(expected: 'c-new', actual: $this->host(found: ['results' => ['text']], saved: ['id' => 'c-new'])->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: 'c-new', actual: $this->host(found: 'text', saved: ['id' => 'c-new'])->upsert(customer: self::CUSTOMER));
	}//end testAnUnusableFoundRowCreatesTheContact()

	/**
	 * A failing save is logged and falls back to the email token, as does a save without an id.
	 *
	 * @return void
	 */
	public function testAFailingOrEmptySaveFallsBackToTheEmail(): void {
		$failing = $this->host(saved: new RuntimeException('down'));
		$empty   = $this->host(saved: ['name' => 'no id']);
		$none    = $this->host(saved: null);

		$this->assertSame(expected: 'email:sanne@example.nl', actual: $failing->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: ['Pipelinq portal: customer save failed'], actual: $failing->warnings);
		$this->assertSame(expected: 'email:sanne@example.nl', actual: $empty->upsert(customer: self::CUSTOMER));
		$this->assertSame(expected: 'email:sanne@example.nl', actual: $none->upsert(customer: self::CUSTOMER));
	}//end testAFailingOrEmptySaveFallsBackToTheEmail()
}//end class
