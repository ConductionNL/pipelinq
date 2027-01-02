<?php

/**
 * Unit tests for BrpDeathRecorder.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\BrpDeathRecorder;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A reported death marks the linked contact and sets the person's deletion date.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class BrpDeathRecorderTest extends TestCase {
	/**
	 * The BSN of the scenario.
	 */
	private const BSN = '123456782';

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock object service.
	 *
	 * @var ObjectServiceInterface
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * String settings the app config answers.
	 *
	 * @var array<string,string>
	 */
	private array $config = [
		'register' => 'pipelinq',
		'brpPersoon_schema' => 'brpPersoon',
		'contact_schema' => 'contact',
	];

	/**
	 * The integer the retention-days setting answers, or null for its default.
	 *
	 * @var integer|null
	 */
	private ?int $retentionDays = null;

	/**
	 * The logger the recorder gets, or null for a silent mock.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $logger = null;

	/**
	 * Saved objects, as [schema, uuid, object].
	 *
	 * @var array<int, array{0:string, 1:string, 2:array<string,mixed>}>
	 */
	private array $saved = [];

	/**
	 * Wire the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		$this->appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default = 0): int => $this->retentionDays ?? $default
		);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$this->saved[] = [$options->target->schema, $options->uuid, $object];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
	}//end setUp()

	/**
	 * The recorder under test.
	 *
	 * @return BrpDeathRecorder
	 */
	private function recorder(): BrpDeathRecorder {
		return new BrpDeathRecorder(
			$this->appConfig,
			$this->objectService,
			new RegisterResolverService($this->appConfig),
			$this->logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end recorder()

	/**
	 * The date of death of the scenario.
	 *
	 * @return DateTimeImmutable
	 */
	private static function deathDate(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC'));
	}//end deathDate()

	/**
	 * The person cached for the BSN is linked to contact c-1.
	 *
	 * @return void
	 */
	private function personLinkedToContact(): void {
		$this->objectService->expects(self::once())->method('findAll')->with(
			[
				'filters' => [
					'bsnHash' => hash('sha256', self::BSN),
					'register' => 'pipelinq',
					'schema' => 'brpPersoon',
				],
				'limit' => 500,
			]
		)->willReturn([['id' => 'p-1', 'bsnHash' => 'h', 'gekoppeldContact' => 'c-1']]);
		$contact = $this->createMock(ObjectEntityInterface::class);
		$contact->method('jsonSerialize')->willReturn(['id' => 'c-1', 'name' => 'A. Jansen', 'doNotContact' => false]);
		$this->objectService->method('find')->willReturn($contact);
	}//end personLinkedToContact()

	/**
	 * The contact gets the date of death and doNotContact (REQ-BSN-008-03).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testMarksTheLinkedContactDeceasedAndNotToBeContacted(): void {
		$this->personLinkedToContact();

		self::assertSame(1, $this->recorder()->record(self::BSN, self::deathDate()));

		$contact = array_values(array_filter($this->saved, static fn (array $s): bool => $s[0] === 'contact'));
		self::assertCount(1, $contact);
		self::assertSame('c-1', $contact[0][1]);
		self::assertSame('2026-12-01', $contact[0][2]['deceasedOn']);
		self::assertTrue($contact[0][2]['doNotContact']);
		self::assertSame('A. Jansen', $contact[0][2]['name']);
	}//end testMarksTheLinkedContactDeceasedAndNotToBeContacted()

	/**
	 * The person is deleted one year after the death by default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testPersonIsScheduledForDeletionAYearAfterTheDeath(): void {
		$this->personLinkedToContact();

		$this->recorder()->record(self::BSN, self::deathDate());

		$person = array_values(array_filter($this->saved, static fn (array $s): bool => $s[0] === 'brpPersoon'));
		self::assertCount(1, $person);
		self::assertSame('p-1', $person[0][1]);
		self::assertSame('2027-12-01T00:00:00+00:00', $person[0][2]['retentionTo']);
	}//end testPersonIsScheduledForDeletionAYearAfterTheDeath()

	/**
	 * The municipality sets its own retention; a value below one day falls back to a year.
	 *
	 * @return void
	 */
	public function testRetentionDaysAreConfigurable(): void {
		$this->retentionDays = 30;
		self::assertSame('2026-12-31', $this->recorder()->deletionDate(self::deathDate())->format('Y-m-d'));

		$this->retentionDays = 0;
		self::assertSame('2027-12-01', $this->recorder()->deletionDate(self::deathDate())->format('Y-m-d'));
	}//end testRetentionDaysAreConfigurable()

	/**
	 * A person without a linked contact is still scheduled, and no contact is saved.
	 *
	 * @return void
	 */
	public function testPersonWithoutContactMarksNothing(): void {
		$this->objectService->method('findAll')->willReturn([['id' => 'p-2', 'bsnHash' => 'h']]);
		$this->objectService->expects(self::never())->method('find');

		self::assertSame(0, $this->recorder()->record(self::BSN, self::deathDate()));
		self::assertSame(['brpPersoon'], array_column($this->saved, 0));
	}//end testPersonWithoutContactMarksNothing()

	/**
	 * A contact that is gone is not saved.
	 *
	 * @return void
	 */
	public function testMissingContactIsNotSaved(): void {
		$this->objectService->method('findAll')->willReturn([['id' => 'p-3', 'gekoppeldContact' => 'gone']]);
		$this->objectService->method('find')->willReturn(null);

		self::assertSame(0, $this->recorder()->record(self::BSN, self::deathDate()));
		self::assertSame(['brpPersoon'], array_column($this->saved, 0));
	}//end testMissingContactIsNotSaved()

	/**
	 * The contact is marked before the person's deletion is scheduled, so a failing
	 * person save still leaves the contact marked and its messages stopped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testTheContactIsMarkedEvenWhenThePersonSaveFails(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([['id' => 'p-1', 'gekoppeldContact' => 'c-1']]);
		$contact = $this->createMock(ObjectEntityInterface::class);
		$contact->method('jsonSerialize')->willReturn(['id' => 'c-1', 'name' => 'A. Jansen']);
		$objects->method('find')->willReturn($contact);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				if ($options->target->schema === 'brpPersoon') {
					throw new RuntimeException('person store down');
				}

				$this->saved[] = [$options->target->schema, $options->uuid, $object];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$this->objectService = $objects;

		self::assertSame(1, $this->recorder()->record(self::BSN, self::deathDate()));
		self::assertSame(['contact'], array_column($this->saved, 0));
		self::assertTrue($this->saved[0][2]['doNotContact']);
		self::assertSame('2026-12-01', $this->saved[0][2]['deceasedOn']);
	}//end testTheContactIsMarkedEvenWhenThePersonSaveFails()

	/**
	 * A failing person save is logged for its row and the contact still counts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testAFailingPersonSaveIsLoggedForItsRow(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([['id' => 'p-1', 'gekoppeldContact' => 'c-1']]);
		$contact = $this->createMock(ObjectEntityInterface::class);
		$contact->method('jsonSerialize')->willReturn(['id' => 'c-1']);
		$objects->method('find')->willReturn($contact);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				if ($options->target->schema === 'brpPersoon') {
					throw new RuntimeException('person store down');
				}

				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$this->objectService = $objects;
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->expects(self::once())->method('error')->with(
			'BRP death: the deletion date of a person row could not be saved',
			['error' => 'person store down']
		);

		self::assertSame(1, $this->recorder()->record(self::BSN, self::deathDate()));
	}//end testAFailingPersonSaveIsLoggedForItsRow()

	/**
	 * Two rows of one BSN: the first contact cannot be read, the second is still marked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testAFailingRowDoesNotStopTheOtherRows(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn(
			[
				['id' => 'p-1', 'gekoppeldContact' => 'c-1'],
				['id' => 'p-2', 'gekoppeldContact' => 'c-2'],
			]
		);
		$second = $this->createMock(ObjectEntityInterface::class);
		$second->method('jsonSerialize')->willReturn(['id' => 'c-2']);
		$objects->method('find')->willReturnCallback(
			function (string $id) use ($second): ObjectEntityInterface {
				if ($id === 'c-1') {
					throw new RuntimeException('contact store down');
				}

				return $second;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$this->saved[] = [$options->target->schema, $options->uuid, $object];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$this->objectService = $objects;
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->expects(self::once())->method('error')->with(
			'BRP death: the contact of a person row could not be marked',
			['error' => 'contact store down']
		);

		self::assertSame(1, $this->recorder()->record(self::BSN, self::deathDate()));
		$contacts = array_values(array_filter($this->saved, static fn (array $row): bool => $row[0] === 'contact'));
		self::assertSame(['c-2'], array_column($contacts, 1));
		self::assertTrue($contacts[0][2]['doNotContact']);
	}//end testAFailingRowDoesNotStopTheOtherRows()

	/**
	 * A failing store is logged and reported as nothing marked, never thrown.
	 *
	 * @return void
	 */
	public function testStoreFailureMarksNothing(): void {
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('db down'));

		self::assertSame(0, $this->recorder()->record(self::BSN, self::deathDate()));
		self::assertSame([], $this->saved);
	}//end testStoreFailureMarksNothing()
}//end class
