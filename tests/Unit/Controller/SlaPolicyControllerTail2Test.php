<?php

/**
 * SlaPolicyController: justification gate, create/update save paths, history actor and serialisation.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Controller\SlaPolicyController;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers the controller's paths end to end with the history value objects in use.
 */
#[CoversClass(\OCA\Pipelinq\Controller\SlaPolicyController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyChange::class)]
#[UsesClass(\OCA\Pipelinq\Service\Sla\SlaPolicyHistory::class)]
class SlaPolicyControllerTail2Test extends TestCase {

	/**
	 * The object store.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The info entries logged.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $audited = [];

	/**
	 * Build the store and a recording logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->method('info')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->audited[] = ['message' => $message] + $context;
			}
		);
	}//end setUp()

	/**
	 * Blank justification is refused on create and update without saving.
	 *
	 * @return void
	 */
	public function testBlankJustificationIs400OnBothWrites(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$controller = $this->controller(params: ['justification' => "  \t"]);

		foreach ([$controller->create(), $controller->update(id: 'p1')] as $response) {
			$this->assertSame(400, $response->getStatus());
			$this->assertSame('justificationRequired', $response->getData()['error']);
		}
	}//end testBlankJustificationIs400OnBothWrites()

	/**
	 * Create by a signed-in user writes a history entry with uid and display name and audits with the uid.
	 *
	 * @return void
	 */
	public function testCreateBySignedInUserRecordsActor(): void {
		$captured = null;
		$saved = $this->createStub(ObjectEntityInterface::class);
		$saved->method('jsonSerialize')->willReturn(['id' => 'p9']);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$captured, $saved) {
				$captured = [$object, $options];
				return $saved;
			}
		);

		$response = $this->controller(params: ['name' => 'Gold', 'justification' => 'contract'], uid: 'admin')->create();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 'p9'], $response->getData());
		[$object, $options] = $captured;
		$this->assertSame('sla', $options->target->register);
		$this->assertSame('policy', $options->target->schema);
		$this->assertNull($options->uuid);
		$this->assertSame('Gold', $object['name']);
		$this->assertCount(1, $object['history']);
		$this->assertSame('contract', $object['history'][0]['justification']);
		$this->assertSame('admin', $this->audited[0]['actor']);
		$this->assertSame('create', $this->audited[0]['action']);
	}//end testCreateBySignedInUserRecordsActor()

	/**
	 * A failing create save is a logged 500 and is not audited.
	 *
	 * @return void
	 */
	public function testCreateSaveFailureIs500(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')
			->with('SlaPolicyController: create failed', ['error' => 'boom']);

		$response = $this->controller(params: ['justification' => 'why'])->create();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'saveFailed'], $response->getData());
		$this->assertSame([], $this->audited);
	}//end testCreateSaveFailureIs500()

	/**
	 * An update of a stored policy uses its data as the before state and saves under the id.
	 *
	 * @return void
	 */
	public function testUpdateOfStoredPolicyUsesItsData(): void {
		$existing = $this->createStub(ObjectEntityInterface::class);
		$existing->method('getObject')->willReturn(['name' => 'Silver', 'justification' => 'old']);
		$this->objects->expects($this->once())->method('find')->willReturn($existing);
		$captured = null;
		$saved = $this->createStub(ObjectEntityInterface::class);
		$saved->method('jsonSerialize')->willReturn(['id' => 'p1', 'name' => 'Gold']);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$captured, $saved) {
				$captured = $options;
				return $saved;
			}
		);

		$response = $this->controller(params: ['name' => 'Gold', 'justification' => 'new', 'id' => 'x', '_route' => 'r'], uid: 'u1')->update(id: 'p1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 'p1', 'name' => 'Gold'], $response->getData());
		$this->assertSame('p1', $captured->uuid);
		$this->assertSame('update', $this->audited[0]['action']);
		$this->assertSame('u1', $this->audited[0]['actor']);
		$this->assertSame(['name' => 'Silver', 'justification' => 'old'], $this->audited[0]['before']);
	}//end testUpdateOfStoredPolicyUsesItsData()

	/**
	 * An unreadable policy is logged at debug and still saved; a failing save is a 500 with the id.
	 *
	 * @return void
	 */
	public function testUpdateUnreadableThenSaveFailureIs500(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('debug')
			->with('SlaPolicyController: existing policy not found, treating as create', ['id' => 'p1']);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with('SlaPolicyController: update failed', ['error' => 'db down', 'id' => 'p1']);

		$response = $this->controller(params: ['justification' => 'why'])->update(id: 'p1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'saveFailed'], $response->getData());
	}//end testUpdateUnreadableThenSaveFailureIs500()

	/**
	 * An unconfigured register is a 503 for update.
	 *
	 * @return void
	 */
	public function testUpdateUnconfiguredIs503(): void {
		$response = $this->controller(params: ['justification' => 'why'], config: [])->update(id: 'p1');

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'slaRegisterNotConfigured'], $response->getData());
	}//end testUpdateUnconfiguredIs503()

	/**
	 * Serialisation passes arrays through, uses getObject plus getUuid, and otherwise yields [].
	 *
	 * @return void
	 */
	public function testSerialiseShapes(): void {
		$controller = $this->controller(params: []);
		$serialise = new ReflectionMethod(SlaPolicyController::class, 'serialise');

		$this->assertSame(['a' => 1], $serialise->invoke($controller, ['a' => 1]));

		$withObject = new class {
			/**
			 * The data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['name' => 'Gold'];
			}

			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'u-1';
			}
		};
		$this->assertSame(['name' => 'Gold', 'id' => 'u-1'], $serialise->invoke($controller, $withObject));

		$this->assertSame([], $serialise->invoke($controller, 'scalar'));
	}//end testSerialiseShapes()

	/**
	 * Build the controller.
	 *
	 * @param array<string, mixed>       $params The request params.
	 * @param array<string, string>|null $config The app config.
	 * @param string|null                $uid    The signed-in user.
	 *
	 * @return SlaPolicyController
	 */
	private function controller(array $params, ?array $config = null, ?string $uid = null): SlaPolicyController {
		$config = ($config ?? ['sla_register' => 'sla', 'sla_policy_schema' => 'policy']);
		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$session = $this->createStub(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getDisplayName')->willReturn(strtoupper($uid));
		}

		$session->method('getUser')->willReturn($user);

		return new SlaPolicyController(
			request: $request,
			container: $container,
			appConfig: $appConfig,
			userSession: $session,
			logger: $this->logger,
		);
	}//end controller()
}//end class
