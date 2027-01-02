<?php

/**
 * Unit tests for IdentityContactMatcher.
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
use OCA\Pipelinq\Repair\IdentityContactMatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * IdentityContactMatcher searches email before ORG name, and makes a contact through the vCard sync.
 */
final class IdentityContactMatcherTest extends TestCase {
	/**
	 * Searches run, as [term, properties].
	 *
	 * @var array<int, array{0: string, 1: array<int, string>}>
	 */
	public array $searches = [];

	public function testEmailIsSearchedBeforeTheOrganisationName(): void {
		$matcher = $this->matcher(hits: ['Acme BV' => 'u-org']);

		$uid = $matcher->matchExisting(object: ['email' => 'jan@example.nl', 'type' => 'organization', 'name' => 'Acme BV']);

		self::assertSame('u-org', $uid);
		self::assertSame(
			[['jan@example.nl', ['EMAIL', 'UID']], ['Acme BV', ['ORG', 'X-KVK', 'UID']]],
			$this->searches
		);
	}//end testEmailIsSearchedBeforeTheOrganisationName()

	public function testAPersonIsNotSearchedByName(): void {
		$matcher = $this->matcher(hits: ['Jan' => 'u-jan']);

		self::assertNull($matcher->matchExisting(object: ['type' => 'person', 'name' => 'Jan']));
		self::assertSame([], $this->searches);
	}//end testAPersonIsNotSearchedByName()

	public function testAnUnresolvableContactsManagerMatchesNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no contacts'));
		$matcher = new IdentityContactMatcher(
			container: $container,
			contactVcardService: $this->createMock(ContactVcardServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertNull($matcher->matchExisting(object: ['email' => 'jan@example.nl']));
	}//end testAnUnresolvableContactsManagerMatchesNothing()

	public function testCreateViaSyncReturnsTheNewUidOrNull(): void {
		$vcards = $this->createMock(ContactVcardServiceInterface::class);
		$vcards->method('syncToContacts')->willReturnMap([['client', 'c1', 'u-new'], ['client', 'c2', '']]);
		$matcher = new IdentityContactMatcher(
			container: $this->createMock(ContainerInterface::class),
			contactVcardService: $vcards,
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertSame('u-new', $matcher->createViaSync(objectType: 'client', objectId: 'c1'));
		self::assertNull($matcher->createViaSync(objectType: 'client', objectId: 'c2'));
	}//end testCreateViaSyncReturnsTheNewUidOrNull()

	public function testAFailedSyncIsLoggedAndReturnsNull(): void {
		$vcards = $this->createMock(ContactVcardServiceInterface::class);
		$vcards->method('syncToContacts')->willThrowException(new RuntimeException('vcard down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('Identity unify: contact creation via ContactVcardService failed');
		$matcher = new IdentityContactMatcher(container: $this->createMock(ContainerInterface::class), contactVcardService: $vcards, logger: $logger);

		self::assertNull($matcher->createViaSync(objectType: 'contact', objectId: 'k1'));
	}//end testAFailedSyncIsLoggedAndReturnsNull()

	/**
	 * A matcher whose Contacts manager answers one UID per known term.
	 *
	 * @param array<string, string> $hits Term to UID.
	 *
	 * @return IdentityContactMatcher
	 */
	private function matcher(array $hits): IdentityContactMatcher {
		$test = $this;
		$manager = new class($test, $hits) {
			/**
			 * @param IdentityContactMatcherTest $test The test recording searches.
			 * @param array<string, string>      $hits Term to UID.
			 */
			public function __construct(private IdentityContactMatcherTest $test, private array $hits) {
			}

			/**
			 * @param string             $term       The pattern.
			 * @param array<int, string> $properties The properties.
			 * @param array<mixed>       $options    The options.
			 *
			 * @return array<int, array<string, string>>
			 */
			public function search(string $term, array $properties, array $options): array {
				$this->test->searches[] = [$term, $properties];
				if (isset($this->hits[$term]) === false) {
					return [['FN' => 'no uid']];
				}

				return [['UID' => $this->hits[$term]]];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::atLeastOnce())->method('get')->with('OCP\Contacts\IManager')->willReturn($manager);

		return new IdentityContactMatcher(
			container: $container,
			contactVcardService: $this->createMock(ContactVcardServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end matcher()
}//end class
