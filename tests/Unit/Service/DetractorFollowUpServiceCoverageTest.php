<?php

/**
 * Coverage tests for DetractorFollowUpService: the threshold fallback and
 * the task and response writes in process().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\DetractorFollowUpService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Coverage tests for DetractorFollowUpService.
 */
#[CoversClass(\OCA\Pipelinq\Service\DetractorFollowUpService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class DetractorFollowUpServiceCoverageTest extends TestCase {

	/**
	 * Build the service.
	 *
	 * @param array<string, string>  $values        App config values.
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param LoggerInterface|null   $logger        The logger.
	 *
	 * @return DetractorFollowUpService
	 */
	private function service(array $values, ObjectServiceInterface $objectService, ?LoggerInterface $logger = null): DetractorFollowUpService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		return new DetractorFollowUpService($appConfig, $objectService, $logger ?? $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A non-positive configured threshold falls back to 2.
	 *
	 * @return void
	 */
	public function testNonPositiveThresholdFallsBack(): void {
		$service = $this->service([DetractorFollowUpService::THRESHOLD_KEY => '0'], $this->createMock(ObjectServiceInterface::class));
		$this->assertSame(2, $service->ratingThreshold());
	}//end testNonPositiveThresholdFallsBack()

	/**
	 * Without a task or response surface nothing is written and the gap is warned.
	 *
	 * @return void
	 */
	public function testUnconfiguredWritesNothing(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('DetractorFollowUpService: the task surface is not configured');
		$service = $this->service(['survey_default_assignee' => 'jan'], $objectService, $logger);

		$result = $service->process(['id' => 'r1', 'npsScore' => 2], []);

		$this->assertSame('detractor', $result['classification']);
		$this->assertSame('jan', $result['followUpAssignee']);
		$this->assertArrayNotHasKey('followUpTaskRef', $result);
	}//end testUnconfiguredWritesNothing()

	/**
	 * A failing task write and a failing response write are both logged, and process still returns.
	 *
	 * @return void
	 */
	public function testFailingWritesAreLogged(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->exactly(2))->method('saveObject')->willThrowException(new RuntimeException('db'));
		$logger = $this->createMock(LoggerInterface::class);
		$messages = [];
		$logger->expects($this->exactly(2))->method('error')->willReturnCallback(
			function (string $message, array $context) use (&$messages): void {
				$messages[] = [$message, $context];
			}
		);
		$service = $this->service(
			['register' => 'reg', 'task_schema' => 't', 'surveyResponse_schema' => 's'],
			$objectService,
			$logger
		);

		$result = $service->process(['id' => 'r1', 'npsScore' => 1], ['owner' => 'piet']);

		$this->assertArrayNotHasKey('followUpTaskRef', $result);
		$this->assertSame(
			[
				['DetractorFollowUpService: the follow-up task could not be written', ['exception' => 'db']],
				['DetractorFollowUpService: the classified response could not be saved', ['exception' => 'db']],
			],
			$messages
		);
	}//end testFailingWritesAreLogged()

	/**
	 * The response is written back under its own uuid; a passive one raises no task.
	 *
	 * @return void
	 */
	public function testResponseWrittenUnderItsUuid(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('saveObject')
			->with(
				['uuid' => 'u9', 'npsScore' => 8, 'classification' => 'passive'],
				$this->callback(fn (ObjectSaveOptions $o): bool => $o->uuid === 'u9' && $o->target->schema === 's')
			)
			->willReturn($this->createMock(ObjectEntityInterface::class));
		$service = $this->service(['register' => 'reg', 'surveyResponse_schema' => 's'], $objectService);

		$this->assertSame('passive', $service->process(['uuid' => 'u9', 'npsScore' => 8], [])['classification']);
	}//end testResponseWrittenUnderItsUuid()
}//end class
