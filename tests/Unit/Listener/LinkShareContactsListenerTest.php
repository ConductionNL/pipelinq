<?php

declare(strict_types=1);

namespace OCA\Keepiq\Event\LinkShare {
	if (class_exists(LinkShareContactsRequestedEvent::class) === false) {
		/** Stand-in for keepiq's event, the shape pipelinq duck-types on. */
		class LinkShareContactsRequestedEvent extends \OCP\EventDispatcher\Event {
			/** @var list<mixed> */
			public array $rows = [];
			public bool $answered = false;

			public function __construct(private string $uid, private string $search) {
				parent::__construct();
			}

			public function getRequestingUid(): string {
				return $this->uid;
			}

			public function getSearch(): string {
				return $this->search;
			}

			public function answer(array $rows): void {
				$this->answered = true;
				$this->rows = $rows;
			}
		}
	}
}

namespace OCA\Pipelinq\Tests\Unit\Listener {

	use OCA\Keepiq\Event\LinkShare\LinkShareContactsRequestedEvent;
	use OCA\Pipelinq\Listener\LinkShareContactsListener;
	use OCA\Pipelinq\Service\RegisterResolverService;
	use OCP\EventDispatcher\Event;
	use OCP\IAppConfig;
	use OCP\IUser;
	use OCP\IUserSession;
	use PHPUnit\Framework\TestCase;
	use Psr\Container\ContainerInterface;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	/**
	 * link-share-contacts: pipelinq answers keepiq's contact search as the searching user.
	 */
	class LinkShareContactsListenerTest extends TestCase {
		/** @var list<array{config: array, rbac: bool, multitenancy: bool}> */
		private array $calls = [];

		private function listener(?string $sessionUid, mixed $found, string $register='5', string $schema='12'): LinkShareContactsListener {
			$objects = new class($found, $this) {
				public function __construct(private mixed $found, private LinkShareContactsListenerTest $test) {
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
					'contact_schema' => $schema,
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
			return new LinkShareContactsListener($container, $config, $session, $this->createMock(LoggerInterface::class), new RegisterResolverService($config));
		}

		public function record(array $config, bool $rbac, bool $multitenancy): void {
			$this->calls[] = ['config' => $config, 'rbac' => $rbac, 'multitenancy' => $multitenancy];
		}

		public function testItReadsWithTheSendersRightsAndAnswersNameEmailPhone(): void {
			$event = new LinkShareContactsRequestedEvent('jules', 'fatima');
			$this->listener('jules', [
				['name' => 'Fatima el Idrissi', 'email' => 'fatima@zuiddrecht.example', 'phone' => '06 1234 5678', 'role' => 'beheerder', 'verifiedBSN' => 'x'],
				['name' => 'Zonder mail', 'email' => ''],
			])->handle($event);

			$this->assertSame([['name' => 'Fatima el Idrissi', 'email' => 'fatima@zuiddrecht.example', 'phone' => '06 1234 5678']], $event->rows);
			$this->assertCount(1, $this->calls);
			$this->assertTrue($this->calls[0]['rbac']);
			$this->assertTrue($this->calls[0]['multitenancy']);
			$this->assertSame('fatima', $this->calls[0]['config']['search']);
			$this->assertSame(['register' => '5', 'schema' => '12'], $this->calls[0]['config']['filters']);
		}

		public function testAQuestionForAnotherUserGetsNoRowsAndReadsNothing(): void {
			$event = new LinkShareContactsRequestedEvent('someone-else', 'fatima');
			$this->listener('jules', [['name' => 'A', 'email' => 'a@example.org']])->handle($event);

			$this->assertTrue($event->answered);
			$this->assertSame([], $event->rows);
			$this->assertSame([], $this->calls);
		}

		public function testUnconfiguredOrFailingReadsAnswerNoRows(): void {
			$event = new LinkShareContactsRequestedEvent('jules', 'fatima');
			$this->listener('jules', [['name' => 'A', 'email' => 'a@example.org']], '5', '')->handle($event);
			$this->assertSame([], $event->rows);
			$this->assertSame([], $this->calls, 'Without a contact schema nothing is read.');

			$event = new LinkShareContactsRequestedEvent('jules', 'fatima');
			$this->listener('jules', new RuntimeException('OpenRegister down'))->handle($event);
			$this->assertSame([], $event->rows);
		}

		public function testAnEmptySearchGetsNoRowsAndReadsNothing(): void {
			$event = new LinkShareContactsRequestedEvent('jules', '  ');
			$this->listener('jules', [['name' => 'A', 'email' => 'a@example.org']])->handle($event);

			$this->assertTrue($event->answered);
			$this->assertSame([], $event->rows);
			$this->assertSame([], $this->calls);
		}

		public function testOtherEventsAreIgnored(): void {
			$this->listener('jules', [])->handle(new Event());
			$this->assertSame([], $this->calls);
		}
	}
}
