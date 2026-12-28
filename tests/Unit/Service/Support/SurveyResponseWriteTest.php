<?php

/**
 * Unit tests for the SurveyResponseWrite trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\SurveyResponseWrite;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The trait saves a survey response in the configured register and schema and answers its
 * uuid, or an empty string when the app is not configured or the save fails.
 *
 * @spec exclude shared plumbing of the survey response service, no spec surface of its own.
 */
final class SurveyResponseWriteTest extends TestCase {

	/**
	 * A host class using the trait, with a config of the given values and a recording object service.
	 *
	 * @param array<string, string> $config  The app config values by key.
	 * @param mixed                 $saved   What saveObject returns.
	 * @param LoggerInterface|null  $logger  The logger, a mock by default.
	 * @param bool                  $refuse  Whether saveObject throws.
	 *
	 * @return object The host, with `write()` and the recorded `$objectService->calls`.
	 */
	private function host(array $config, mixed $saved=null, ?LoggerInterface $logger=null, bool $refuse=false): object {
		$appConfig = new class($config) {
			public function __construct(private array $config) {
			}

			public function getValueString(string $app, string $key, string $default=''): string {
				return ($this->config[$key] ?? $default);
			}
		};

		$objectService = new class($saved, $refuse) {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function __construct(private mixed $saved, private bool $refuse) {
			}

			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy): mixed {
				$this->calls[] = ['object' => $object, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($this->refuse === true) {
					throw new RuntimeException('database down');
				}

				return $this->saved;
			}
		};

		return new class($appConfig, $objectService, ($logger ?? $this->createMock(LoggerInterface::class))) {
			use SurveyResponseWrite;

			public object $registerResolver;

			public function __construct(public object $appConfig, public object $objectService, public LoggerInterface $logger) {
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $appConfig);
			}

			public function write(array $response): string {
				return $this->writeResponse($response);
			}
		};
	}//end host()

	/**
	 * A configured app saves the response in its register and survey response schema and answers the uuid.
	 *
	 * @return void
	 */
	public function testSavesInTheConfiguredRegisterAndSchema(): void {
		$saved = new class {
			public function getUuid(): ?string {
				return 'resp-1';
			}
		};
		$host  = $this->host(config: ['register' => '5', 'surveyResponse_schema' => '9'], saved: $saved);

		$this->assertSame('resp-1', $host->write(['score' => 8]));
		$this->assertCount(1, $host->objectService->calls);
		$call = $host->objectService->calls[0];
		$this->assertSame(['score' => 8], $call['object']);
		$this->assertSame('5', $call['options']->target->register);
		$this->assertSame('9', $call['options']->target->schema);
		$this->assertFalse($call['rbac']);
		$this->assertFalse($call['multitenancy']);
	}//end testSavesInTheConfiguredRegisterAndSchema()

	/**
	 * Without a register or a survey response schema nothing is saved.
	 *
	 * @return void
	 */
	public function testUnconfiguredAppSavesNothing(): void {
		foreach ([['register' => '5'], ['surveyResponse_schema' => '9'], []] as $config) {
			$host = $this->host(config: $config);
			$this->assertSame('', $host->write(['score' => 8]));
			$this->assertSame([], $host->objectService->calls);
		}
	}//end testUnconfiguredAppSavesNothing()

	/**
	 * A saved object without a uuid answers an empty string.
	 *
	 * @return void
	 */
	public function testSavedObjectWithoutUuidAnswersEmpty(): void {
		$saved = new class {
			public function getUuid(): ?string {
				return null;
			}
		};
		$host  = $this->host(config: ['register' => '5', 'surveyResponse_schema' => '9'], saved: $saved);

		$this->assertSame('', $host->write(['score' => 8]));
	}//end testSavedObjectWithoutUuidAnswersEmpty()

	/**
	 * A failed save is logged with its reason and answers an empty string.
	 *
	 * @return void
	 */
	public function testFailedSaveIsLoggedAndAnswersEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('SurveyResponseService: the response could not be saved', ['exception' => 'database down']);
		$host = $this->host(config: ['register' => '5', 'surveyResponse_schema' => '9'], logger: $logger, refuse: true);

		$this->assertSame('', $host->write(['score' => 8]));
	}//end testFailedSaveIsLoggedAndAnswersEmpty()
}//end class
