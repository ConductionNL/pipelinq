<?php

declare(strict_types=1);

namespace OCA\Keepiq\Event\Handover {
	if (class_exists(ClientOrganisationsRequestedEvent::class) === false) {
		/** Stand-in for keepiq's event, the shape pipelinq uses. */
		class ClientOrganisationsRequestedEvent extends \OCP\EventDispatcher\Event {
			/** @var list<mixed> */
			public array $rows = [];
			public bool $answered = false;

			public function __construct(private string $staffUid) {
				parent::__construct();
			}

			public function getStaffUid(): string {
				return $this->staffUid;
			}

			public function answer(array $rows): void {
				$this->answered = true;
				$this->rows = $rows;
			}
		}
	}
}

namespace OCA\Pipelinq\Tests\Unit\Listener {

	use OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent;
	use OCA\Pipelinq\Listener\ClientOrganisationsListener;
	use OCP\EventDispatcher\Event;
	use OCP\IAppConfig;
	use OCP\IUser;
	use OCP\IUserSession;
	use PHPUnit\Framework\TestCase;
	use Psr\Container\ContainerInterface;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	/**
	 * keepiq-client-organisations: pipelinq answers keepiq's client list as the staff member.
	 *
	 * @spec openspec/changes/keepiq-client-organisations/specs/keepiq-client-organisations/spec.md#requirement-pipelinq-answers-keepiq-s-client-list-as-the-staff-member
	 */
	class ClientOrganisationsListenerTest extends TestCase {
		private const ZD = '6f1c3a52-0000-4000-8000-00000000zd01';

		/** @var list<array{config: array, rbac: bool, multitenancy: bool}> */
		private array $calls = [];

		private function listener(?string $sessionUid, mixed $found, string $register='5', string $schema='9'): ClientOrganisationsListener {
			$objects = new class($found, $this) {
				public function __construct(private mixed $found, private ClientOrganisationsListenerTest $test) {
				}

				public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
					$this->test->record($config, $_rbac, $_multitenancy);
					if ($this->found instanceof \Throwable) {
						throw $this->found;
					}
					return $this->found;
				}
			};
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturn($objects);
			$config = $this->createMock(IAppConfig::class);
			$config->method('getValueString')->willReturnCallback(
				static fn (string $app, string $key, string $default=''): string => match ($key) {
					'register' => $register,
					'client_schema' => $schema,
					default => $default,
				}
			);
			$session = $this->createMock(IUserSession::class);
			$user    = null;
			if ($sessionUid !== null) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($sessionUid);
			}
			$session->method('getUser')->willReturn($user);
			return new ClientOrganisationsListener($container, $config, $session, $this->createMock(LoggerInterface::class));
		}

		public function record(array $config, bool $rbac, bool $multitenancy): void {
			$this->calls[] = ['config' => $config, 'rbac' => $rbac, 'multitenancy' => $multitenancy];
		}

		public function testNoorIsOfferedZuiddrechtReadWithHerRights(): void {
			$event = new ClientOrganisationsRequestedEvent('noor');
			$this->listener('noor', [
				['id' => self::ZD, 'name' => 'Gemeente Zuiddrecht', 'kvk' => '12345678'],
				['@self' => ['id' => 'nw-1'], 'name' => ' Gemeente Noorderwaard '],
			])->handle($event);

			$this->assertTrue($event->answered);
			$this->assertSame([
				['id' => 'nw-1', 'name' => 'Gemeente Noorderwaard'],
				['id' => self::ZD, 'name' => 'Gemeente Zuiddrecht'],
			], $event->rows);
			$this->assertCount(1, $this->calls);
			$this->assertTrue($this->calls[0]['rbac']);
			$this->assertTrue($this->calls[0]['multitenancy']);
			$this->assertSame(['register' => '5', 'schema' => '9'], $this->calls[0]['config']['filters']);
		}

		public function testEntitiesAnswerTheirUuidAndRowsWithoutIdOrNameAreLeftOut(): void {
			$entity = new class {
				public function getUuid(): string {
					return 'e-uuid';
				}

				public function getObject(): array {
					return ['id' => 'other', 'name' => 'Gemeente Zuiddrecht'];
				}
			};

			$this->assertSame([['id' => 'e-uuid', 'name' => 'Gemeente Zuiddrecht']], ClientOrganisationsListener::rowsOf([
				$entity,
				['name' => 'Zonder id'],
				['id' => 'x-1', 'name' => '  '],
				'not a row',
			]));
		}

		public function testAQuestionForAnotherUserGetsNoRowsAndReadsNothing(): void {
			$event = new ClientOrganisationsRequestedEvent('someone-else');
			$this->listener('noor', [['id' => self::ZD, 'name' => 'Gemeente Zuiddrecht']])->handle($event);

			$this->assertTrue($event->answered);
			$this->assertSame([], $event->rows);
			$this->assertSame([], $this->calls);
		}

		public function testUnconfiguredOrFailingReadsAnswerNoRows(): void {
			$event = new ClientOrganisationsRequestedEvent('noor');
			$this->listener('noor', [['id' => self::ZD, 'name' => 'Gemeente Zuiddrecht']], '5', '')->handle($event);
			$this->assertSame([], $event->rows);
			$this->assertSame([], $this->calls, 'Without a client schema nothing is read.');

			$event = new ClientOrganisationsRequestedEvent('noor');
			$this->listener('noor', new RuntimeException('OpenRegister down'))->handle($event);
			$this->assertSame([], $event->rows);
		}

		public function testOtherEventsAreIgnoredAndTheEventIsKeepiqsHandoverClass(): void {
			$this->listener('noor', [])->handle(new Event());
			$this->assertSame([], $this->calls);
			$this->assertSame('OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent', ClientOrganisationsListener::EVENT);
		}
	}
}
