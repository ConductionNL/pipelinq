<?php

/**
 * MigrateConsentToIntegriq: the step name and a failing migration run.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Kernel\Contracts\ConsentMigrationServiceInterface;
use OCA\Pipelinq\Repair\MigrateConsentToIntegriq;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The repair step around a mocked migration.
 */
#[CoversClass(\OCA\Pipelinq\Repair\MigrateConsentToIntegriq::class)]
class MigrateConsentToIntegriqStepTest extends TestCase {

	/**
	 * The step names itself for the repair log.
	 *
	 * @return void
	 */
	public function testTheStepNamesItself(): void {
		$step = new MigrateConsentToIntegriq(
			$this->createMock(ConsentMigrationServiceInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame('Move pipelinq consent records into integriq (opt-out-before-send)', $step->getName());
	}//end testTheStepNamesItself()

	/**
	 * A failing migration is logged and warned about, never fatal.
	 *
	 * @return void
	 */
	public function testAFailingMigrationIsLoggedAndWarnedAbout(): void {
		$failure   = new RuntimeException('register down');
		$migration = $this->createMock(ConsentMigrationServiceInterface::class);
		$migration->method('run')->willThrowException($failure);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'MigrateConsentToIntegriq failed: register down',
			['exception' => $failure]
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Consent migration failed; consent.store stays pipelinq: register down');
		$output->expects($this->never())->method('info');

		(new MigrateConsentToIntegriq($migration, $logger))->run($output);
	}//end testAFailingMigrationIsLoggedAndWarnedAbout()
}//end class
