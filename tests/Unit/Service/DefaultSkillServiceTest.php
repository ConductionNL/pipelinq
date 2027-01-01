<?php

/**
 * Unit tests for DefaultSkillService.
 *
 * Vergunningen and WMO / Zorg are example skills (pipelinq-audit-admin-forms-pos,
 * Ruben 7 October): a fresh install must not create them.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Pipelinq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\DefaultSkillService::class)]
class DefaultSkillServiceTest extends TestCase {
	/**
	 * A fresh install gets generic skills only, never the example ones.
	 *
	 * @spec openspec/specs/example-data/spec.md
	 *
	 * @return void
	 */
	public function testAFreshInstallCreatesNoExampleSkills(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('37');

		$resolver = $this->createMock(RegisterResolverService::class);
		$resolver->method('resolve')->willReturn('20');

		$titles = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willReturnCallback(
			function (...$args) use (&$titles) {
				$args = LegacyObjectArgs::positional(method: 'saveObject', args: $args);
				$titles[] = $args[0]['title'];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		(new DefaultSkillService($appConfig, $this->createMock(LoggerInterface::class), $resolver, $objects))->createDefaultSkills();

		$this->assertNotEmpty($titles);
		$this->assertNotContains('Vergunningen', $titles);
		$this->assertNotContains('WMO / Zorg', $titles);
	}//end testAFreshInstallCreatesNoExampleSkills()

	/**
	 * Build the service with the given ids, object service and logger.
	 *
	 * @param string                 $registerId The resolved register id.
	 * @param ObjectServiceInterface $objects    The object service.
	 * @param LoggerInterface        $logger     The logger.
	 *
	 * @return DefaultSkillService
	 */
	private function service(string $registerId, ObjectServiceInterface $objects, LoggerInterface $logger): DefaultSkillService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('37');
		$resolver = $this->createMock(RegisterResolverService::class);
		$resolver->method('resolve')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['skill'], array_slice($args, 0, count(['skill']))) ?? $registerId));

		return new DefaultSkillService($appConfig, $logger, $resolver, $objects);
	}//end service()

	/**
	 * Without a register nothing is read and a warning is logged.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterSeedsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Pipelinq: Cannot create default skills -- register or skill schema not configured');

		$this->service(registerId: '', objects: $objects, logger: $logger)->createDefaultSkills();
	}//end testAnUnconfiguredRegisterSeedsNothing()

	/**
	 * Existing skills are left alone.
	 *
	 * @return void
	 */
	public function testExistingSkillsAreNotSeededAgain(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => '20', 'schema' => '37'], 'limit' => 1])
			->willReturn([['title' => 'Bestaand']]);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Pipelinq: Default skills already exist, skipping creation');

		$this->service(registerId: '20', objects: $objects, logger: $logger)->createDefaultSkills();
	}//end testExistingSkillsAreNotSeededAgain()

	/**
	 * A failing read is logged as an error, not thrown.
	 *
	 * @return void
	 */
	public function testAFailedSeedIsLogged(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq: Failed to create default skills', ['exception' => 'db down']);

		$this->service(registerId: '20', objects: $objects, logger: $logger)->createDefaultSkills();
	}//end testAFailedSeedIsLogged()
}//end class
