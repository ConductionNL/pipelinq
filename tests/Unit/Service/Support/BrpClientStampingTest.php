<?php

/**
 * Unit tests for the BrpClientStamping trait: what a BRP lookup stamps on the linked client and contact.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Helper of the BRP controller, the brp-lookup spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use OCA\Pipelinq\Service\Support\BrpClientStamping;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The identity stamp on a client, the verified-BSN stamp on a contact, and the latest stored BRP person of a contact.
 */
class BrpClientStampingTest extends TestCase {

	/**
	 * An app config answering the given values by key.
	 *
	 * @param array<string, string> $values The values.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(array $values): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		return $config;
	}

	/**
	 * A config with the register and every schema set.
	 *
	 * @return IAppConfig The config.
	 */
	private function fullConfig(): IAppConfig {
		return $this->config(['register' => 'reg', 'client_schema' => 'client', 'contact_schema' => 'contact', 'brpPersoon_schema' => 'person']);
	}

	/**
	 * A host of the trait over the collaborators.
	 *
	 * @param IAppConfig             $config  The app config.
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return object The host with public wrappers of the trait's methods.
	 */
	private function host(IAppConfig $config, ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($config, $objects, $logger) {
			use BrpClientStamping;

			public function __construct(
				private IAppConfig $appConfig,
				private ObjectServiceInterface $objects,
				private LoggerInterface $logger,
			) {
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $appConfig);
			}

			private object $registerResolver;

			private function getObjectService(): ObjectServiceInterface {
				return $this->objects;
			}

			private function savedOrFallback(mixed $saved, array $fallback): array {
				if (is_array($saved) === true) {
					return $saved;
				}

				return method_exists($saved, 'jsonSerialize') === true ? (array)$saved->jsonSerialize() : $fallback;
			}

			public function stampClient(LookupLinks $links, DateTimeImmutable $at): void {
				$this->stampClientIdentity($links, $at);
			}

			public function stampBsn(string $contactId, PersonFetch $fetch): void {
				$this->stampContactWithVerifiedBsn($contactId, $fetch);
			}

			public function latestPerson(string $contactId): ?array {
				return $this->findLatestPersonForContact($contactId);
			}
		};
	}

	/**
	 * A stored object that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntityInterface The object.
	 */
	private function stored(array $row): ObjectEntityInterface {
		return new class ($row) implements ObjectEntityInterface, \JsonSerializable {
			public function __construct(private array $row) {
			}

			public function getUuid(): ?string {
				return null;
			}

			public function getObject(): array {
				return $this->row;
			}

			public function getRegister(): ?string {
				return null;
			}

			public function getSchema(): ?string {
				return null;
			}

			public function getOrganisation(): ?string {
				return null;
			}

			public function getOwner(): ?string {
				return null;
			}

			public function jsonSerialize(): array {
				return $this->row;
			}
		};
	}

	/**
	 * A fetch holding the person.
	 *
	 * @param array<string, mixed>|null $person The person.
	 *
	 * @return PersonFetch The fetch.
	 */
	private function fetch(?array $person): PersonFetch {
		return new PersonFetch(person: $person, result: new LookupResult(outcome: 'succeeded'), fromCache: false, durationMs: 12);
	}

	/**
	 * A verified client gets the time and the BRP as the way it was verified, and keeps its other fields.
	 *
	 * @return void
	 */
	public function testAVerifiedClientIsStampedWithTheTimeAndTheBrp(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->stored(['name' => 'Anneke', 'identityCheck' => 'passport']));
		$saved = null;
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved = [$object, $options->uuid];
				return $object;
			}
		);

		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));
		$host->stampClient(new LookupLinks(contactId: 'c-1', clientId: 'cl-1', identityCheck: ''), new DateTimeImmutable('2026-12-27T10:00:00+00:00'));

		$this->assertSame('cl-1', $saved[1]);
		$this->assertSame('Anneke', $saved[0]['name']);
		$this->assertSame('2026-12-27T10:00:00+00:00', $saved[0]['identityVerifiedAt']);
		$this->assertSame('BRP', $saved[0]['identityVerifiedVia']);
		$this->assertSame('passport', $saved[0]['identityCheck'], 'an empty check keeps the earlier one');
	}

	/**
	 * What the employee checked replaces the earlier value.
	 *
	 * @return void
	 */
	public function testWhatTheEmployeeCheckedReplacesTheEarlierValue(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->stored(['name' => 'Anneke', 'identityCheck' => 'passport']));
		$objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $object): bool => $object['identityCheck'] === 'driving licence'),
			$this->anything()
		);

		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));
		$host->stampClient(new LookupLinks(contactId: 'c-1', clientId: 'cl-1', identityCheck: 'driving licence'), new DateTimeImmutable('2026-12-27T10:00:00+00:00'));
	}

	/**
	 * Without a configured register or client schema, or for a client that is not found, nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutAConfiguredSchemaOrAFoundClient(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$objects->expects($this->once())->method('find')->willReturn(null);
		$links = new LookupLinks(contactId: 'c-1', clientId: 'cl-1', identityCheck: 'x');
		$at = new DateTimeImmutable('2026-12-27T10:00:00+00:00');

		$this->host($this->config(['register' => 'reg']), $objects, $this->createMock(LoggerInterface::class))->stampClient($links, $at);
		$this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->stampClient($links, $at);
	}

	/**
	 * A failing save is logged with the client id and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingClientStampIsLoggedAndDoesNotEscape(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->stored(['name' => 'Anneke']));
		$objects->method('saveObject')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('client identity stamp failed', ['clientId' => 'cl-1', 'error' => 'db down']);

		$this->host($this->fullConfig(), $objects, $logger)->stampClient(
			new LookupLinks(contactId: 'c-1', clientId: 'cl-1', identityCheck: ''),
			new DateTimeImmutable('2026-12-27T10:00:00+00:00')
		);
	}

	/**
	 * A contact is marked BSN-verified, linked to its BRP person and flagged secret when the person is.
	 *
	 * @return void
	 */
	public function testAContactIsMarkedVerifiedAndLinkedToItsBrpPerson(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->stored(['name' => 'Anneke', 'verifiedBSN' => false]));
		$objects->expects($this->once())->method('saveObject')->with(
			['name' => 'Anneke', 'verifiedBSN' => true, 'brpPersonId' => 'p-9', 'secrecy' => true],
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'c-1')
		);

		$this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->stampBsn(
			'c-1',
			$this->fetch(['@self' => ['id' => 'p-9'], 'indicationSecret' => '1'])
		);
	}

	/**
	 * A person found by its plain id links the contact by that id, and no secrecy indication stamps no secrecy.
	 *
	 * @return void
	 */
	public function testAPlainPersonIdLinksTheContactWithoutSecrecy(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->stored(['name' => 'Jan']));
		$objects->expects($this->once())->method('saveObject')->with(
			['name' => 'Jan', 'verifiedBSN' => true, 'brpPersonId' => 'p-2', 'secrecy' => false],
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'c-1')
		);

		$this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->stampBsn('c-1', $this->fetch(['id' => 'p-2']));
	}

	/**
	 * A contact that is not found is not created, and a failing stamp is logged instead of thrown.
	 *
	 * @return void
	 */
	public function testAMissingContactIsNotCreatedAndAFailingStampIsLogged(): void {
		$missing = $this->createMock(ObjectServiceInterface::class);
		$missing->method('find')->willReturn(null);
		$missing->expects($this->never())->method('saveObject');
		$this->host($this->fullConfig(), $missing, $this->createMock(LoggerInterface::class))->stampBsn('c-1', $this->fetch(['id' => 'p-2']));

		$failing = $this->createMock(ObjectServiceInterface::class);
		$failing->method('find')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('contact stamp with verifiedBSN failed', $this->anything());
		$this->host($this->fullConfig(), $failing, $logger)->stampBsn('c-1', $this->fetch(['id' => 'p-2']));
	}

	/**
	 * Without a contact id or a person id nothing is written.
	 *
	 * @return void
	 */
	public function testNoContactOrNoPersonIdWritesNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$objects->expects($this->never())->method('saveObject');
		$host = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class));

		$host->stampBsn('', $this->fetch(['id' => 'p-9']));
		$host->stampBsn('c-1', $this->fetch(['name' => 'no id']));
		$host->stampBsn('c-1', $this->fetch(null));
	}

	/**
	 * Of the BRP persons stored for a contact the one fetched last is returned, and the first wins a tie.
	 *
	 * @return void
	 */
	public function testTheLatestFetchedPersonOfAContactIsReturned(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->with(
			['filters' => ['gekoppeldContact' => 'c-1', 'register' => 'reg', 'schema' => 'person']]
		)->willReturn([
			['id' => 'old', 'fetchedOn' => '2026-12-01T00:00:00+00:00'],
			['id' => 'new', 'fetchedOn' => '2026-12-20T00:00:00+00:00'],
			['id' => 'tie', 'fetchedOn' => '2026-12-20T00:00:00+00:00'],
		]);

		$person = $this->host($this->fullConfig(), $objects, $this->createMock(LoggerInterface::class))->latestPerson('c-1');

		$this->assertSame('new', $person['id']);
	}

	/**
	 * No configured person schema, or a failing search, finds no person; the failure is logged.
	 *
	 * @return void
	 */
	public function testNoPersonSchemaOrAFailingSearchFindsNoPerson(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('findLatestPersoonForContact failed', ['error' => 'down']);

		$this->assertNull($this->host($this->config(['register' => 'reg']), $objects, $this->createMock(LoggerInterface::class))->latestPerson('c-1'));
		$this->assertNull($this->host($this->fullConfig(), $objects, $logger)->latestPerson('c-1'));
	}
}
