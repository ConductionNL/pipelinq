<?php

/**
 * Tail tests for OrphanedLeadRepairService: the refusals and failures.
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
 * @spec openspec/specs/lead-management/spec.md#requirement-a-repair-step-moves-leads-off-a-deleted-pipeline-req-raf-011
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\OrphanedLeadPlacer;
use OCA\Pipelinq\Service\OrphanedLeadRepairService;
use OCA\Pipelinq\Service\SystemServiceAccount;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An unconfigured app moves nothing, a failed read moves nothing, and a
 * failed save is counted and logged.
 */
#[CoversClass(\OCA\Pipelinq\Service\OrphanedLeadRepairService::class)]
#[UsesClass(\OCA\Pipelinq\Service\SystemServiceAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\OrphanedLeadPlacer::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadStagePlacer::class)]
#[UsesClass(\OCA\Pipelinq\Service\LeadPipelineChoice::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class OrphanedLeadRepairServiceTail2Test extends TestCase {

	/**
	 * Build the service with a signed-in user.
	 *
	 * @param array<string, string>  $config        App config values.
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param LoggerInterface        $logger        The logger.
	 *
	 * @return OrphanedLeadRepairService
	 */
	private function service(array $config, ObjectServiceInterface $objectService, LoggerInterface $logger): OrphanedLeadRepairService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		return new OrphanedLeadRepairService(
			appConfig: $appConfig,
			objectService: $objectService,
			systemAccount: new SystemServiceAccount(
				userManager: $this->createMock(IUserManager::class),
				userSession: $session,
				random: $this->createMock(ISecureRandom::class)
			),
			placer: new OrphanedLeadPlacer(),
			logger: $logger,
		);
	}//end service()

	/**
	 * The full configuration.
	 *
	 * @return array<string, string>
	 */
	private static function configured(): array {
		return ['register' => '20', 'lead_schema' => '22', 'pipeline_schema' => '24'];
	}//end configured()

	/**
	 * Without a pipeline schema, nothing is read and nothing moves.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredAppReadsNothing(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('findAll');
		$objectService->expects($this->never())->method('saveObject');

		$config = self::configured();
		unset($config['pipeline_schema']);
		$counts = $this->service(config: $config, objectService: $objectService, logger: $this->createMock(LoggerInterface::class))->repair();

		$this->assertSame(['moved' => 0, 'failed' => 0], $counts);
	}//end testAnUnconfiguredAppReadsNothing()

	/**
	 * A failing read of the pipelines is logged and moves nothing.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndMovesNothing(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('findAll')->willThrowException(new RuntimeException('db gone'));
		$objectService->expects($this->never())->method('saveObject');

		/** @var LoggerInterface&MockObject $logger */
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: could not read objects for the orphaned lead repair',
			['schema' => '24', 'exception' => 'db gone']
		);

		$counts = $this->service(config: self::configured(), objectService: $objectService, logger: $logger)->repair();

		$this->assertSame(['moved' => 0, 'failed' => 0], $counts);
	}//end testAFailedReadIsLoggedAndMovesNothing()

	/**
	 * A lead whose save throws is counted as failed and logged with its uuid.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsCountedAndLogged(): void {
		$store = [
			'24' => [[
				'id' => 'p-sales',
				'isDefault' => true,
				'propertyMappings' => [['schemaSlug' => 'lead']],
				'stages' => [['name' => 'New', 'order' => 0]],
			]],
			'22' => [['id' => 'l-gone', 'pipeline' => 'deleted', 'stage' => 'Qualified', 'status' => 'open']],
		];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => ($store[(string)($config['filters']['schema'] ?? '')] ?? [])
		);
		$objectService->expects($this->once())->method('saveObject')->willThrowException(new RuntimeException('locked'));

		/** @var LoggerInterface&MockObject $logger */
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Pipelinq: could not move a lead off a deleted pipeline',
			['uuid' => 'l-gone', 'exception' => 'locked']
		);

		$counts = $this->service(config: self::configured(), objectService: $objectService, logger: $logger)->repair();

		$this->assertSame(['moved' => 0, 'failed' => 1], $counts);
	}//end testAFailedSaveIsCountedAndLogged()
}//end class
