<?php

/**
 * The system account gets a default address book once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SystemAccountAddressBook;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class SystemAccountAddressBookTest extends TestCase {

	/**
	 * The book over a fake CardDAV backend.
	 *
	 * @param array<int, mixed>   $books   The books the backend says the account has.
	 * @param array<int, mixed>   $created Collects the creations.
	 * @param RuntimeException|null $throw What creating throws.
	 *
	 * @return SystemAccountAddressBook
	 */
	private function book(array $books, array &$created, ?RuntimeException $throw=null): SystemAccountAddressBook {
		$backend = new class ($books, $created, $throw) {

			/**
			 * @param array<int, mixed>      $books   The books.
			 * @param array<int, mixed>      $created Collects creations.
			 * @param RuntimeException|null $throw   What creating throws.
			 */
			public function __construct(private array $books, private array &$created, private ?RuntimeException $throw) {
			}//end __construct()

			/**
			 * @return array<int, mixed>
			 */
			public function getAddressBooksForUser(string $principal): array {
				return $this->books;
			}//end getAddressBooksForUser()

			/**
			 * @param array<string, string> $properties The properties.
			 */
			public function createAddressBook(string $principal, string $url, array $properties): int {
				if ($this->throw !== null) {
					throw $this->throw;
				}

				$this->created[] = [$principal, $url, $properties];

				return 1;
			}//end createAddressBook()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($backend);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pipelinq-system');
		$account = $this->createMock(SystemServiceAccount::class);
		$account->method('account')->willReturn($user);

		return new SystemAccountAddressBook($account, $container, $this->createMock(LoggerInterface::class));
	}//end book()

	/**
	 * An account without a book gets the default one.
	 */
	public function testAnAccountWithoutABookGetsOne(): void {
		$created = [];

		$this->assertSame('created', $this->book(books: [], created: $created)->ensure());
		$this->assertSame([['principals/users/pipelinq-system', 'contacts', ['{DAV:}displayname' => 'Contacts']]], $created);
	}//end testAnAccountWithoutABookGetsOne()

	/**
	 * An account with a book is left alone, so a second run changes nothing.
	 */
	public function testAnAccountWithABookIsLeftAlone(): void {
		$created = [];

		$this->assertSame('present', $this->book(books: [['id' => 1]], created: $created)->ensure());
		$this->assertSame([], $created);
	}//end testAnAccountWithABookIsLeftAlone()

	/**
	 * A backend that refuses is reported as unavailable, never thrown.
	 */
	public function testARefusingBackendIsUnavailable(): void {
		$created = [];

		$this->assertSame('unavailable', $this->book(books: [], created: $created, throw: new RuntimeException('no dav'))->ensure());
	}//end testARefusingBackendIsUnavailable()
}//end class
