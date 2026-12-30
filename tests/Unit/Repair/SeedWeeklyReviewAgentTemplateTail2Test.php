<?php

/**
 * Tail tests for SeedWeeklyReviewAgentTemplate: its name and its failure paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/marketing-integrated-campaigns/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-ships-as-an-agent-template-with-no-send-tool
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\SeedWeeklyReviewAgentTemplate;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A missing ObjectService, a failing read and a non-iterable read are all survived.
 *
 *
 * @spec openspec/changes/marketing-integrated-campaigns/specs/marketing-integrated-campaigns/spec.md#requirement-the-weekly-review-ships-as-an-agent-template-with-no-send-tool
 */
#[CoversClass(\OCA\Pipelinq\Repair\SeedWeeklyReviewAgentTemplate::class)]
final class SeedWeeklyReviewAgentTemplateTail2Test extends TestCase {

	/**
	 * The step with both apps installed and a container answering with $get.
	 *
	 * @param callable             $get    Resolves a service id.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return SeedWeeklyReviewAgentTemplate
	 */
	private function step(callable $get, ?LoggerInterface $logger=null): SeedWeeklyReviewAgentTemplate {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister', 'hermiq']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback($get);

		return new SeedWeeklyReviewAgentTemplate(
			appManager: $appManager,
			container: $container,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end step()

	/**
	 * The step names itself as idempotent.
	 *
	 * @return void
	 */
	public function testNameSaysIdempotent(): void {
		$step = $this->step(static fn (string $id): object => new \stdClass());
		$this->assertSame(
			'Seed the weekly marketing review agent template into hermiq (idempotent)',
			$step->getName()
		);
	}//end testNameSaysIdempotent()

	/**
	 * Without an ObjectService it warns and stops.
	 *
	 * @return void
	 */
	public function testMissingObjectServiceWarnsAndStops(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			'OpenRegister ObjectService unavailable, so the weekly review agent template was not seeded.'
		);
		$output->expects($this->never())->method('info');

		$this->step(
			static function (string $id): object {
				throw new RuntimeException('not installed');
			}
		)->run($output);
	}//end testMissingObjectServiceWarnsAndStops()

	/**
	 * A failing read is reported on the output and the log, nothing is written.
	 *
	 * @return void
	 */
	public function testFailingReadIsReportedAndLogged(): void {
		$objects = new class {
			/**
			 * @var integer
			 */
			public int $saves = 0;

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
				throw new RuntimeException('db gone');
			}

			/**
			 * @param mixed ...$args Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(mixed ...$args): array {
				$this->saves++;
				return [];
			}
		};
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not seed the weekly review agent template: db gone');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: seeding the weekly review agent template failed',
			['exception' => 'db gone']
		);

		$this->step(static fn (string $id): object => $objects, $logger)->run($output);

		$this->assertSame(0, $objects->saves);
	}//end testFailingReadIsReportedAndLogged()

	/**
	 * A read that answers something non-iterable counts as absent, so the template is written.
	 *
	 * @return void
	 */
	public function testNonIterableReadSeedsTheTemplate(): void {
		$objects = new class {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return mixed
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): mixed {
				return null;
			}

			/**
			 * @param array<string, mixed> $object        The payload.
			 * @param mixed                $options       Ignored.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options=null, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->saved[] = $object;
				return $object;
			}
		};
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Seeded the weekly marketing review agent template.');

		$this->step(static fn (string $id): object => $objects)->run($output);

		$this->assertCount(1, $objects->saved);
		$this->assertSame(SeedWeeklyReviewAgentTemplate::TEMPLATE_NAME, $objects->saved[0]['name']);
	}//end testNonIterableReadSeedsTheTemplate()
}//end class
