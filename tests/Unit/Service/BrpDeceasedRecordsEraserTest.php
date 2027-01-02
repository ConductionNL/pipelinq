<?php

/**
 * Tests for BrpDeceasedRecordsEraser.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\Pipelinq\Service\BrpDeceasedRecordsEraser;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The records of a deceased contact are erased in the mode the municipality chose.
 */
#[CoversClass(BrpDeceasedRecordsEraser::class)]
class BrpDeceasedRecordsEraserTest extends TestCase {
	/**
	 * Build an eraser over a fake OpenRegister service.
	 *
	 * @param string         $mode    The configured `brp.deceased_related_records` value.
	 * @param array|\Throwable $answer What the fake service answers, or throws.
	 *
	 * @return array{0: BrpDeceasedRecordsEraser, 1: object, 2: object, 3: IAppConfig} The eraser, the fake service, the warning log and the config.
	 */
	private function eraser(string $mode, array|\Throwable $answer): array {
		$service = new class($answer) {
			/** @var array<int, ErasureRequest> */
			public array $requests = [];

			public function __construct(private array|\Throwable $answer) {
			}

			public function erase(ErasureRequest $request): array {
				$this->requests[] = $request;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
		$log = new class {
			/** @var array<int, array{0: string, 1: array}> */
			public array $warnings = [];
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($mode);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use ($log): void {
				$log->warnings[] = [$message, $context];
			}
		);

		return [new BrpDeceasedRecordsEraser($container, $logger), $service, $log, $appConfig];
	}//end eraser()

	/**
	 * Without a setting the records are pseudonymised, and the erased ones are counted.
	 *
	 * @return void
	 */
	public function testPseudonymisesByDefault(): void {
		[$eraser, $service, $log, $config] = $this->eraser('pseudonymise', ['erased' => ['t-1', 'l-1', 'c-1']]);

		$summary = $eraser->erase(contactId: 'c-9', appConfig: $config);

		$this->assertSame(['erased' => 3, 'kept' => 0], $summary);
		$this->assertCount(1, $service->requests);
		$this->assertSame('c-9', $service->requests[0]->subjectId);
		$this->assertSame('pseudonymise', $service->requests[0]->eraseMode);
		$this->assertFalse($service->requests[0]->dryRun);
		$this->assertSame([], $log->warnings);
	}//end testPseudonymisesByDefault()

	/**
	 * The setting `delete` removes the whole records.
	 *
	 * @return void
	 */
	public function testTheDeleteSettingRemovesTheWholeRecords(): void {
		[$eraser, $service, , $config] = $this->eraser('delete', ['erased' => ['t-1']]);

		$eraser->erase(contactId: 'c-9', appConfig: $config);

		$this->assertSame('whole-object', $service->requests[0]->eraseMode);
	}//end testTheDeleteSettingRemovesTheWholeRecords()

	/**
	 * An unknown setting pseudonymises rather than deletes.
	 *
	 * @return void
	 */
	public function testAnUnknownSettingPseudonymises(): void {
		[$eraser, $service, , $config] = $this->eraser('everything', ['erased' => []]);

		$eraser->erase(contactId: 'c-9', appConfig: $config);

		$this->assertSame('pseudonymise', $service->requests[0]->eraseMode);
	}//end testAnUnknownSettingPseudonymises()

	/**
	 * Records held back, withheld or failed are counted as kept and warned about.
	 *
	 * @return void
	 */
	public function testRecordsKeptBackAreCountedAndWarnedAbout(): void {
		[$eraser, , $log, $config] = $this->eraser('pseudonymise', ['erased' => ['t-1'], 'held' => ['l-1'], 'withheld' => ['c-1'], 'failed' => ['x-1']]);

		$summary = $eraser->erase(contactId: 'c-9', appConfig: $config);

		$this->assertSame(['erased' => 1, 'kept' => 3], $summary);
		$this->assertCount(1, $log->warnings);
		$this->assertSame(3, $log->warnings[0][1]['kept']);
	}//end testRecordsKeptBackAreCountedAndWarnedAbout()

	/**
	 * A failing OpenRegister service never throws out of the retention job.
	 *
	 * @return void
	 */
	public function testAFailingServiceIsWarnedAboutAndNeverThrown(): void {
		[$eraser, , $log, $config] = $this->eraser('pseudonymise', new \RuntimeException('store down'));

		$summary = $eraser->erase(contactId: 'c-9', appConfig: $config);

		$this->assertSame(['erased' => 0, 'kept' => 1], $summary);
		$this->assertSame('store down', $log->warnings[0][1]['error']);
	}//end testAFailingServiceIsWarnedAboutAndNeverThrown()

	/**
	 * An empty contact id asks OpenRegister for nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyContactIdErasesNothing(): void {
		[$eraser, $service, , $config] = $this->eraser('pseudonymise', ['erased' => ['t-1']]);

		$this->assertSame(['erased' => 0, 'kept' => 0], $eraser->erase(contactId: '', appConfig: $config));
		$this->assertSame([], $service->requests);
	}//end testAnEmptyContactIdErasesNothing()
}//end class
