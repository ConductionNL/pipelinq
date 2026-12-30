<?php

/**
 * Behavioural tests for the SlaPolicyStore trait.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\Sla\SlaPolicyChange;
use OCA\Pipelinq\Service\Support\SlaPolicyStore;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Saving an SLA policy with its history and audit line, and finding the one it replaces.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\SlaPolicyStore::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyChange::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyHistory::class)]
class SlaPolicyStoreTest extends TestCase {

	/**
	 * A host with the given object service and session user.
	 *
	 * @param ObjectService $objects The object service.
	 * @param IUser|null    $user    The signed-in user.
	 *
	 * @return object The host.
	 */
	private function host(ObjectService $objects, ?IUser $user = null): object {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new class($objects, $session) {
			use SlaPolicyStore;

			/** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
			public array $logs = [];

			public object $container;

			public object $logger;

			/**
			 * @param ObjectService $objects     The object service.
			 * @param IUserSession  $userSession The session.
			 */
			public function __construct(ObjectService $objects, private IUserSession $userSession) {
				$host = $this;
				$this->container = new class($objects) {
					/**
					 * @param ObjectService $objects The object service.
					 */
					public function __construct(private ObjectService $objects) {
					}

					public function get(string $id): ObjectService {
						return $this->objects;
					}
				};
				$this->logger = new class($host) {
					/**
					 * @param object $host The host.
					 */
					public function __construct(private object $host) {
					}

					/**
					 * @param string               $name    The level.
					 * @param array<int, mixed>    $args    Message and context.
					 */
					public function __call(string $name, array $args): void {
						$this->host->logs[] = [$name, $args[0], ($args[1] ?? [])];
					}
				};
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A signed-in user with an id and a display name.
	 *
	 * @return IUser&MockObject
	 */
	private function sanne(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$user->method('getDisplayName')->willReturn('Sanne de Vries');
		return $user;
	}//end sanne()

	/**
	 * A stored object with this data, serialising to it.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface&MockObject
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A new policy is saved with one history entry by the signed-in user, and audited as a create.
	 *
	 * @return void
	 */
	public function testANewPolicyIsSavedWithItsFirstHistoryEntry(): void {
		$saved   = null;
		$options = null;
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, $opts) use (&$saved, &$options): ObjectEntityInterface {
				$saved   = $object;
				$options = $opts;
				return $this->entity(data: $object + ['id' => 'p-1']);
			}
		);
		$host = $this->host(objects: $objects, user: $this->sanne());

		$response = $host->call('createPolicy', ['name' => 'Telefoon', 'justification' => 'nieuw'], 'sla-reg', 'sla-policy');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: 'p-1', actual: $response->getData()['id']);
		$this->assertSame(expected: 'Telefoon', actual: $saved['name']);
		$this->assertCount(expectedCount: 1, haystack: $saved['history']);
		$this->assertSame(expected: 'sanne', actual: $saved['history'][0]['actor']);
		$this->assertSame(expected: 'Sanne de Vries', actual: $saved['history'][0]['actorName']);
		$this->assertSame(expected: 'nieuw', actual: $saved['history'][0]['justification']);
		$this->assertNull(actual: $options->uuid);
		$this->assertSame(expected: 'sla-reg', actual: $options->target->register);
		$this->assertSame(expected: 'sla-policy', actual: $options->target->schema);

		$audit = $this->logOf(host: $host, message: 'SlaPolicyController: policy audited');
		$this->assertSame(expected: 'create', actual: $audit['action']);
		$this->assertSame(expected: 'sanne', actual: $audit['actor']);
		$this->assertNull(actual: $audit['before']);
	}//end testANewPolicyIsSavedWithItsFirstHistoryEntry()

	/**
	 * Without a signed-in user the history entry and the audit line name `system`.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheSystemIsTheActor(): void {
		$saved   = null;
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntityInterface {
				$saved = $object;
				return $this->entity(data: $object);
			}
		);
		$host = $this->host(objects: $objects);

		$host->call('createPolicy', ['name' => 'Balie'], 'r', 's');

		$this->assertSame(expected: 'system', actual: $saved['history'][0]['actor']);
		$this->assertSame(expected: 'system', actual: $saved['history'][0]['actorName']);
		$this->assertSame(expected: 'system', actual: $this->logOf(host: $host, message: 'SlaPolicyController: policy audited')['actor']);
	}//end testWithoutAUserTheSystemIsTheActor()

	/**
	 * An update keeps the stored history, saves under the policy's id and audits the before state.
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsTheStoredHistory(): void {
		$stored  = $this->entity(data: ['name' => 'Oud', 'history' => [['actor' => 'piet', 'at' => '2026-01-01']]]);
		$saved   = null;
		$options = null;
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $opts) use (&$saved, &$options): ObjectEntityInterface {
				$saved   = $object;
				$options = $opts;
				return $this->entity(data: $object + ['id' => 'p-7']);
			}
		);
		$host   = $this->host(objects: $objects, user: $this->sanne());
		$change = new SlaPolicyChange(payload: ['name' => 'Nieuw'], register: 'r', schema: 's', id: 'p-7');

		$response = $host->call('savePolicy', $change);

		$this->assertSame(expected: 'p-7', actual: $options->uuid);
		$this->assertCount(expectedCount: 2, haystack: $saved['history']);
		$this->assertSame(expected: 'piet', actual: $saved['history'][0]['actor']);
		$this->assertSame(expected: 'sanne', actual: $saved['history'][1]['actor']);
		$this->assertSame(expected: 'p-7', actual: $response->getData()['id']);
		$this->assertSame(expected: 'Nieuw', actual: $response->getData()['name']);

		$audit = $this->logOf(host: $host, message: 'SlaPolicyController: policy audited');
		$this->assertSame(expected: 'update', actual: $audit['action']);
		$this->assertSame(expected: 'Oud', actual: $audit['before']['name']);
	}//end testAnUpdateKeepsTheStoredHistory()

	/**
	 * An update of a policy that cannot be found is treated as a create, logged at debug.
	 *
	 * @return void
	 */
	public function testAnUnknownPolicyIsSavedAsNew(): void {
		$saved   = null;
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('not found'));
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ObjectEntityInterface {
				$saved = $object;
				return $this->entity(data: $object);
			}
		);
		$host = $this->host(objects: $objects);

		$response = $host->call('savePolicy', new SlaPolicyChange(payload: ['name' => 'X'], register: 'r', schema: 's', id: 'p-9'));

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $saved['history']);
		$this->assertSame(expected: 'debug', actual: $host->logs[0][0]);
		$this->assertSame(expected: ['id' => 'p-9'], actual: $host->logs[0][2]);
		$this->assertNull(actual: $this->logOf(host: $host, message: 'SlaPolicyController: policy audited')['before']);
	}//end testAnUnknownPolicyIsSavedAsNew()

	/**
	 * A failing save answers 500 saveFailed, logs the reason and writes no audit line.
	 *
	 * @return void
	 */
	public function testAFailingSaveAnswers500(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$host = $this->host(objects: $objects);

		$created = $host->call('createPolicy', ['name' => 'X'], 'r', 's');
		$updated = $host->call('savePolicy', new SlaPolicyChange(payload: ['name' => 'X'], register: 'r', schema: 's', id: 'p-1'));

		$this->assertSame(expected: 500, actual: $created->getStatus());
		$this->assertSame(expected: ['error' => 'saveFailed'], actual: $created->getData());
		$this->assertSame(expected: 500, actual: $updated->getStatus());
		$errors = array_values(array_filter($host->logs, static fn (array $log): bool => $log[0] === 'error'));
		$this->assertSame(expected: 'SlaPolicyController: create failed', actual: $errors[0][1]);
		$this->assertSame(expected: 'disk full', actual: $errors[0][2]['error']);
		$this->assertSame(expected: 'SlaPolicyController: update failed', actual: $errors[1][1]);
		$this->assertSame(expected: 'p-1', actual: $errors[1][2]['id']);
		$this->assertSame(expected: [], actual: array_filter($host->logs, static fn (array $log): bool => $log[0] === 'info'));
	}//end testAFailingSaveAnswers500()

	/**
	 * The saved answer becomes an array: an array as is, a serialisable object as its array, anything else empty.
	 *
	 * @return void
	 */
	public function testSerialiseShapes(): void {
		$host = $this->host(objects: $this->createMock(originalClassName: ObjectService::class));
		$json = new class() {
			/**
			 * @return array<string, int>
			 */
			public function jsonSerialize(): array {
				return ['a' => 1];
			}
		};
		$scalarJson = new class() {
			public function jsonSerialize(): string {
				return 'x';
			}
		};
		$entity = new class() {
			/**
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['id' => 'own'];
			}

			public function getUuid(): string {
				return 'uuid';
			}
		};

		$this->assertSame(expected: ['b' => 2], actual: $host->call('serialise', ['b' => 2]));
		$this->assertSame(expected: ['a' => 1], actual: $host->call('serialise', $json));
		$this->assertSame(expected: [], actual: $host->call('serialise', $scalarJson));
		$this->assertSame(expected: ['id' => 'own'], actual: $host->call('serialise', $entity));
		$this->assertSame(expected: [], actual: $host->call('serialise', new \stdClass()));
		$this->assertSame(expected: [], actual: $host->call('serialise', 'text'));
	}//end testSerialiseShapes()

	/**
	 * The context of the first log line with this message.
	 *
	 * @param object $host    The host.
	 * @param string $message The message.
	 *
	 * @return array<string, mixed>
	 */
	private function logOf(object $host, string $message): array {
		foreach ($host->logs as $log) {
			if ($log[1] === $message) {
				return $log[2];
			}
		}

		$this->fail(message: 'No log line "'.$message.'".');
	}//end logOf()
}//end class
