<?php

/**
 * Unit tests for IdentityResolver.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Kernel\Contracts\ContactVcardServiceInterface;
use OCA\Pipelinq\Repair\IdentityCollection;
use OCA\Pipelinq\Repair\IdentityObjectStore;
use OCA\Pipelinq\Repair\IdentityResolver;
use OCA\Pipelinq\Repair\IdentityTally;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * IdentityResolver skips linked objects, links new ones through the vCard sync and tallies by kind.
 */
final class IdentityResolverTest extends TestCase {
	public function testClientsAreSkippedLinkedOrLeftUnresolved(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['client-s'] = [
			['id' => 'c1', 'contactsUid' => 'u-old'],
			['id' => 'c2', '@self' => ['slug' => 'c2-slug']],
			['name' => 'no id'],
		];
		$tally = new IdentityTally();

		$this->resolver(syncUid: 'u-new')->resolveClients(clients: new IdentityCollection(objectService: $service, register: 'r', schema: 'client-s'), tally: $tally);

		$summary = $tally->summary(momentsRekeyed: 0);
		self::assertSame([1, 0, 1, 1], [$summary['clientsLinked'], $summary['contactsLinked'], $summary['skipped'], $summary['unresolved']]);
		self::assertSame(['c1' => 'u-old', 'c2' => 'u-new', 'c2-slug' => 'u-new'], $tally->clientUidByRef());
	}//end testClientsAreSkippedLinkedOrLeftUnresolved()

	public function testContactsAreLinkedButGiveNoClientReferences(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['contact-s'] = [['id' => 'k1']];
		$tally = new IdentityTally();

		$this->resolver(syncUid: 'u-k')->resolveContacts(contacts: new IdentityCollection(objectService: $service, register: 'r', schema: 'contact-s'), tally: $tally);

		self::assertSame(1, $tally->summary(momentsRekeyed: 0)['contactsLinked']);
		self::assertSame([], $tally->clientUidByRef());
	}//end testContactsAreLinkedButGiveNoClientReferences()

	public function testAnUnconfiguredCollectionIsNotRead(): void {
		$service = new FakeIdentityObjectService();

		$this->resolver(syncUid: 'u')->resolveClients(clients: new IdentityCollection(objectService: $service, register: 'r', schema: ''), tally: new IdentityTally());

		self::assertSame([], $service->reads);
	}//end testAnUnconfiguredCollectionIsNotRead()

	/**
	 * A client whose email already matches an addressbook contact reuses that contact's UID,
	 * stores it on the client and never makes a second contact through the vCard sync.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md#scenario-an-existing-contact-is-matched-not-duplicated-via-the-registry
	 *
	 * @return void
	 */
	public function testAnExistingContactIsMatchedAndNeverDuplicated(): void {
		$service = new FakeIdentityObjectService();
		$service->rows['client-s'] = [['id' => 'c1', 'email' => 'jan@example.nl']];
		$tally = new IdentityTally();

		$manager = new class() {
			/**
			 * @param string             $term       The pattern.
			 * @param array<int, string> $properties The properties.
			 * @param array<mixed>       $options    The options.
			 *
			 * @return array<int, array<string, string>>
			 */
			public function search(string $term, array $properties, array $options): array {
				return [['UID' => 'u-existing']];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::atLeastOnce())->method('get')->with('OCP\Contacts\IManager')->willReturn($manager);
		$vcards = $this->createMock(ContactVcardServiceInterface::class);
		$vcards->expects(self::never())->method('syncToContacts');
		$logger   = $this->createMock(LoggerInterface::class);
		$resolver = new IdentityResolver(
			container: $container,
			contactVcardService: $vcards,
			appConfig: $this->createMock(IAppConfig::class),
			store: new IdentityObjectStore(logger: $logger),
			logger: $logger
		);

		$resolver->resolveClients(clients: new IdentityCollection(objectService: $service, register: 'r', schema: 'client-s'), tally: $tally);

		self::assertSame(['c1' => 'u-existing'], $tally->clientUidByRef());
		self::assertSame(1, $tally->summary(momentsRekeyed: 0)['clientsLinked']);
		self::assertCount(1, $service->saved);
		self::assertSame('u-existing', $service->saved[0][3]['contactsUid']);
		self::assertSame('jan@example.nl', $service->saved[0][3]['email']);
	}//end testAnExistingContactIsMatchedAndNeverDuplicated()

	/**
	 * A resolver without a Contacts manager, whose vCard sync answers $syncUid.
	 *
	 * @param string $syncUid The UID the vCard sync returns.
	 *
	 * @return IdentityResolver
	 */
	private function resolver(string $syncUid): IdentityResolver {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no contacts'));
		$vcards = $this->createMock(ContactVcardServiceInterface::class);
		$vcards->method('syncToContacts')->willReturn($syncUid);
		$logger = $this->createMock(LoggerInterface::class);

		return new IdentityResolver(
			container: $container,
			contactVcardService: $vcards,
			appConfig: $this->createMock(IAppConfig::class),
			store: new IdentityObjectStore(logger: $logger),
			logger: $logger
		);
	}//end resolver()
}//end class
