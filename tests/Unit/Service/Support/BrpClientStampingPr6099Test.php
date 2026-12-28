<?php

/**
 * Unit tests for stamping a looked-up person's identity on the client and contact.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- the host class supplies what the trait expects of its user.

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use OCA\Pipelinq\Service\Support\BrpActorAndStorage;
use OCA\Pipelinq\Service\Support\BrpClientStamping;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Host for the trait: the config, logger and object service it reads from its user.
 */
final class BrpClientStampingHost {
	use BrpClientStamping;
	use BrpActorAndStorage;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig             $appConfig The config.
	 * @param LoggerInterface        $logger    The logger.
	 * @param ObjectServiceInterface $objects   The object service.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objects,
	) {
	}//end __construct()

	/**
	 * The object service.
	 *
	 * @return ObjectServiceInterface
	 */
	private function getObjectService(): ObjectServiceInterface {
		return $this->objects;
	}//end getObjectService()

	/**
	 * Call a trait method by name.
	 *
	 * @param string $method The method.
	 * @param array  $args   Its named arguments.
	 *
	 * @return mixed
	 */
	public function call(string $method, array $args): mixed {
		return $this->$method(...$args);
	}//end call()
}//end class

/**
 * Stamping the client and contact, and finding the newest fetched person of a contact.
 *
 * @covers \OCA\Pipelinq\Service\Support\BrpClientStamping
 */
final class BrpClientStampingPr6099Test extends TestCase {

	/**
	 * The config mock.
	 *
	 * @var mixed
	 */
	private IAppConfig&MockObject $config;

	/**
	 * The logger mock.
	 *
	 * @var mixed
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The object service mock.
	 *
	 * @var mixed
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The host under test.
	 *
	 * @var mixed
	 */
	private BrpClientStampingHost $host;

	/**
	 * Build the host over mocks with every register and schema key configured.
	 *
	 * @param array<string,string> $values The config values; defaults fill the rest.
	 *
	 * @return void
	 */
	private function build(array $values=[]): void {
		$values += ['register' => 'reg', 'client_schema' => 'cli', 'contact_schema' => 'con', 'brpPersoon_schema' => 'brp'];

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($values[$key] ?? $default)
		);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->host    = new BrpClientStampingHost($this->config, $this->logger, $this->objects);
	}//end build()

	/**
	 * An object entity that serialises to the given row.
	 *
	 * @param array $row The row.
	 *
	 * @return ObjectEntityInterface|null
	 */
	private function entity(array $row): ?ObjectEntityInterface {
		if ($row === []) {
			return null;
		}

		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($row);

		return $entity;
	}//end entity()

	/**
	 * The client gets the verification time, the BRP source and the identity check, and keeps its other fields.
	 *
	 * @return void
	 */
	public function testTheClientIsStampedAndKeepsItsOtherFields(): void {
		$this->build();
		$this->objects->method('find')->willReturn($this->entity(['name' => 'Jan']));
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(
				static fn (array $o): bool => $o['name'] === 'Jan' && $o['identityVerifiedVia'] === 'BRP'
					&& $o['identityVerifiedAt'] === '2026-12-01T10:00:00+00:00' && $o['identityCheck'] === 'chk-1'
			),
			$this->anything(),
			$this->anything()
		);

		$links = new LookupLinks('c1', 'cl1', 'chk-1');
		$this->host->call('stampClientIdentity', ['links' => $links, 'verifiedAt' => new DateTimeImmutable('2026-12-01T10:00:00+00:00')]);
	}//end testTheClientIsStampedAndKeepsItsOtherFields()

	/**
	 * Without an identity check the field is left out; without configuration or a client nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutConfigurationOrClient(): void {
		$this->build(['client_schema' => '']);
		$this->objects->expects($this->never())->method('saveObject');
		$this->host->call('stampClientIdentity', ['links' => new LookupLinks('c1', 'cl1', ''), 'verifiedAt' => new DateTimeImmutable()]);

		$this->build();
		$this->objects->method('find')->willReturn($this->entity([]));
		$this->objects->expects($this->never())->method('saveObject');
		$this->host->call('stampClientIdentity', ['links' => new LookupLinks('c1', 'cl1', ''), 'verifiedAt' => new DateTimeImmutable()]);
	}//end testNothingIsWrittenWithoutConfigurationOrClient()

	/**
	 * A failing save is logged and does not escape.
	 *
	 * @return void
	 */
	public function testAFailingClientStampIsLogged(): void {
		$this->build();
		$this->objects->method('find')->willReturn($this->entity(['name' => 'Jan']));
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')->with('client identity stamp failed', ['clientId' => 'cl1', 'error' => 'down']);

		$this->host->call('stampClientIdentity', ['links' => new LookupLinks('c1', 'cl1', ''), 'verifiedAt' => new DateTimeImmutable()]);
	}//end testAFailingClientStampIsLogged()

	/**
	 * Without an identity check no identityCheck field is added.
	 *
	 * @return void
	 */
	public function testAClientWithoutAnIdentityCheckGetsNoCheckField(): void {
		$this->build();
		$this->objects->method('find')->willReturn($this->entity(['name' => 'Jan']));
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $o): bool => array_key_exists('identityCheck', $o) === false && $o['identityVerifiedVia'] === 'BRP'),
			$this->anything(),
			$this->anything()
		);

		$this->host->call('stampClientIdentity', ['links' => new LookupLinks('c1', 'cl1', ''), 'verifiedAt' => new DateTimeImmutable()]);
	}//end testAClientWithoutAnIdentityCheckGetsNoCheckField()

	/**
	 * The contact gets verifiedBSN, the BRP person id and the secrecy flag of the fetched person.
	 *
	 * @return void
	 */
	public function testTheContactIsStampedWithTheVerifiedBsnAndSecrecy(): void {
		$this->build();
		$this->objects->method('find')->willReturn($this->entity(['naam' => 'Jan']));
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $o): bool => $o === ['naam' => 'Jan', 'verifiedBSN' => true, 'brpPersonId' => 'p-9', 'secrecy' => true]),
			$this->anything(),
			$this->anything()
		);

		$fetch = new PersonFetch(['@self' => ['id' => 'p-9'], 'indicationSecret' => '1'], new LookupResult('succeeded'), false, 5);
		$this->host->call('stampContactWithVerifiedBsn', ['contactId' => 'c1', 'fetch' => $fetch]);
	}//end testTheContactIsStampedWithTheVerifiedBsnAndSecrecy()

	/**
	 * A fetch without a person id, or a stamp without a contact id, writes nothing.
	 *
	 * @return void
	 */
	public function testAContactWithoutAnIdOrAPersonIsLeftAlone(): void {
		$this->build();
		$this->objects->expects($this->never())->method('saveObject');

		$noId = new PersonFetch(['name' => 'x'], new LookupResult('succeeded'), false, 5);
		$this->host->call('stampContactWithVerifiedBsn', ['contactId' => 'c1', 'fetch' => $noId]);

		$withId = new PersonFetch(['id' => 'p-1'], new LookupResult('succeeded'), false, 5);
		$this->host->call('stampContactWithVerifiedBsn', ['contactId' => '', 'fetch' => $withId]);
	}//end testAContactWithoutAnIdOrAPersonIsLeftAlone()

	/**
	 * A failing contact stamp is logged with the contact id.
	 *
	 * @return void
	 */
	public function testAFailingContactStampIsLogged(): void {
		$this->build();
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('error')->with(
			'contact stamp with verifiedBSN failed',
			['contactId' => 'c1', 'error' => 'gone']
		);

		$this->host->call('stampContact', ['target' => ['id' => 'c1', 'register' => 'reg', 'schema' => 'con'], 'stamp' => ['verifiedBSN' => true]]);
	}//end testAFailingContactStampIsLogged()

	/**
	 * Of several fetched persons the one with the latest fetchedOn is returned, and none gives null.
	 *
	 * @return void
	 */
	public function testTheNewestFetchedPersonIsReturned(): void {
		$this->build();
		$this->objects->method('findAll')->willReturn([
			['id' => 'old', 'fetchedOn' => '2026-01-01'],
			['id' => 'new', 'fetchedOn' => '2026-06-01'],
			['id' => 'mid', 'fetchedOn' => '2026-03-01'],
		]);
		$this->assertSame('new', $this->host->call('findLatestPersonForContact', ['contactId' => 'c1'])['id']);

		$this->build();
		$this->objects->method('findAll')->willReturn([]);
		$this->assertNull($this->host->call('findLatestPersonForContact', ['contactId' => 'c1']));

		$this->build(['brpPersoon_schema' => '']);
		$this->objects->expects($this->never())->method('findAll');
		$this->assertNull($this->host->call('findLatestPersonForContact', ['contactId' => 'c1']));
	}//end testTheNewestFetchedPersonIsReturned()

	/**
	 * The lookup filters on the linked contact within the configured register and schema; a failing search gives null.
	 *
	 * @return void
	 */
	public function testThePersonSearchFiltersOnTheLinkedContact(): void {
		$this->build();
		$filters = ['gekoppeldContact' => 'c1', 'register' => 'reg', 'schema' => 'brp'];
		$this->objects->expects($this->once())->method('findAll')->with(['filters' => $filters])->willReturn([]);
		$this->host->call('findLatestPersonForContact', ['contactId' => 'c1']);

		$this->build();
		$this->objects->method('findAll')->willThrowException(new RuntimeException('x'));
		$this->logger->expects($this->once())->method('error');
		$this->assertNull($this->host->call('findLatestPersonForContact', ['contactId' => 'c1']));
	}//end testThePersonSearchFiltersOnTheLinkedContact()
}//end class
