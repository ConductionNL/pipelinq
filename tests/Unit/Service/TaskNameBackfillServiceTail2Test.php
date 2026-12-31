<?php

/**
 * TaskNameBackfillService: the early stops, row shapes, name checks and date normalising.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\ObjectEventSilence;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TaskNameBackfillService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each early status and each per-row branch of the backfill.
 */
#[CoversClass(\OCA\Pipelinq\Service\TaskNameBackfillService::class)]
#[UsesClass(\OCA\Pipelinq\Util\RegisterOptions::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class TaskNameBackfillServiceTail2Test extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The event silence.
	 *
	 * @var ObjectEventSilence&MockObject
	 */
	private ObjectEventSilence&MockObject $silence;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Saved payloads by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Build the collaborators; runAsSystem runs its callable.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('runAsSystem')->willReturnCallback(static fn (callable $op) => $op());
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saved[(string)$options->uuid] = $object;
				return new ObjectEntity();
			}
		);
		$this->silence = $this->createMock(ObjectEventSilence::class);
		$this->silence->method('isSupported')->willReturn(true);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Without a register or task schema nothing is read.
	 *
	 * @return void
	 */
	public function testNotConfigured(): void {
		$this->objects->expects($this->never())->method('runAsSystem');

		$result = $this->service(config: ['register' => '20'])->backfill();

		$this->assertSame(['status' => 'not-configured', 'named' => 0, 'skipped' => 0, 'failed' => 0], $result);
	}//end testNotConfigured()

	/**
	 * A runAsSystem that yields no array is reported as scope-inactive.
	 *
	 * @return void
	 */
	public function testRunAsSystemWithoutResultIsScopeInactive(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturn(null);
		$this->objects = $objects;

		$this->assertSame('scope-inactive', $this->service()->backfill()['status']);
	}//end testRunAsSystemWithoutResultIsScopeInactive()

	/**
	 * A failing read is logged and reported as read-failed.
	 *
	 * @return void
	 */
	public function testReadFailure(): void {
		$this->silence->method('isActive')->willReturn(true);
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: could not read tasks for the task name backfill', ['exception' => 'db']);

		$this->assertSame('read-failed', $this->service()->backfill()['status']);
	}//end testReadFailure()

	/**
	 * A scope that ends part-way stops the run before the next write.
	 *
	 * @return void
	 */
	public function testScopeEndingMidRunStops(): void {
		$this->silence->method('isActive')->willReturnOnConsecutiveCalls(true, true, false);
		$this->objects->method('findAll')->willReturn([
			['id' => 'a', 'subject' => 'First', '@self' => ['id' => 'a', 'name' => 'a']],
			['id' => 'b', 'subject' => 'Second', '@self' => ['id' => 'b', 'name' => null]],
		]);

		$result = $this->service()->backfill();

		$this->assertSame(['status' => 'scope-inactive', 'named' => 1, 'skipped' => 0, 'failed' => 0], $result);
		$this->assertSame(['a'], array_keys($this->saved));
	}//end testScopeEndingMidRunStops()

	/**
	 * Row shapes: JsonSerializable rows are read, unusable rows and non-string names are skipped,
	 * and a date that does not parse is left as it is.
	 *
	 * @return void
	 */
	public function testRowShapesAndDates(): void {
		$this->silence->method('isActive')->willReturn(true);
		$this->objects->method('findAll')->willReturn([
			$this->json(['id' => 'j', 'subject' => 'Call back', 'deadline' => 'not a date', 'completedAt' => '2026-10-07 11:40:03', '@self' => ['id' => 'j', 'name' => '']]),
			$this->json('not an array'),
			'scalar',
			['id' => 'n', 'subject' => 'Numbered', '@self' => ['id' => 'n', 'name' => 42]],
			['id' => 'k', 'subject' => 'Kept', '@self' => ['id' => 'k', 'name' => 'Chosen']],
		]);

		$result = $this->service()->backfill();

		$this->assertSame(['status' => 'done', 'named' => 1, 'skipped' => 4, 'failed' => 0], $result);
		$this->assertSame(['j'], array_keys($this->saved));
		$this->assertSame('not a date', $this->saved['j']['deadline']);
		$this->assertSame('2026-10-07T11:40:03+00:00', $this->saved['j']['completedAt']);
		$this->assertArrayNotHasKey('@self', $this->saved['j']);
	}//end testRowShapesAndDates()

	/**
	 * A JsonSerializable row returning the given data.
	 *
	 * @param mixed $data The data.
	 *
	 * @return JsonSerializable
	 */
	private function json(mixed $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param mixed $data The data.
			 */
			public function __construct(private mixed $data) {
			}

			/**
			 * The data.
			 *
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->data;
			}
		};
	}//end json()

	/**
	 * Build the service.
	 *
	 * @param array<string, string>|null $config The app config.
	 *
	 * @return TaskNameBackfillService
	 */
	private function service(?array $config = null): TaskNameBackfillService {
		$config = ($config ?? ['register' => '20', 'task_schema' => '35']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new TaskNameBackfillService(
			appConfig: $appConfig,
			objectService: $this->objects,
			silence: $this->silence,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->logger,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()
}//end class
