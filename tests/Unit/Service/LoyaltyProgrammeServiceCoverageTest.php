<?php

/**
 * LoyaltyProgrammeService: activation guards and the successful activation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\LoyaltyProgrammeService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Lifecycle\SchemaLifecycleGraph::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\LoggedRegisterSchemaIds::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\ConfiguredSchemaCount::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\ConfiguredObjectSave::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\ConfiguredObjectFind::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class LoyaltyProgrammeServiceCoverageTest extends TestCase {

	/**
	 * A settings dir without register files: no declared lifecycle.
	 *
	 * @var string
	 */
	private const NO_GRAPH = __DIR__.'/no-such-settings-dir';

	/**
	 * The rows saved.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The service over this programme, these counts and this lifecycle graph.
	 *
	 * @param array<string, mixed>|null      $programme The programme, or null.
	 * @param int                            $children  How many rules and options exist.
	 * @param string                         $settings The settings dir the lifecycle graph reads.
	 * @param LoggerInterface|null           $logger    The logger.
	 *
	 * @return LoyaltyProgrammeService
	 */
	private function service(?array $programme, int $children, string $settings, ?LoggerInterface $logger = null): LoyaltyProgrammeService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($programme === null ? null : $this->entity($programme));
		$objects->method('findAll')->willReturn(array_fill(0, $children, ['id' => 'x']));
		$objects->method('saveObject')->willReturnCallback(function (array $object): ObjectEntity {
			$this->saved[] = $object;
			return $this->entity($object);
		});

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => [
			'register' => 'pipelinq',
			'loyaltyProgramme_schema' => 'loyaltyProgramme',
			'pointsRule_schema' => 'pointsRule',
			'redemptionOption_schema' => 'redemptionOption',
		][$key] ?? $default);

		$lifecycle = new SchemaLifecycleGraph(settingsDir: $settings);

		return new LoyaltyProgrammeService(
			appConfig: $config,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			objectService: $objects,
			lifecycleGraph: $lifecycle,
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end service()

	/**
	 * An entity holding this row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('prog-1');
		$entity->setObject($row);
		return $entity;
	}//end entity()

	/**
	 * A missing programme fails validation and activation.
	 *
	 * @return void
	 */
	public function testMissingProgramme(): void {
		$service = $this->service(null, 1, self::NO_GRAPH);
		self::assertSame(['Programme not found.'], $service->validateForActivation('prog-1'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Programme not found.');
		$service->activate('prog-1', 'agent');
	}//end testMissingProgramme()

	/**
	 * An end date before the start date is an error; with rules and options that is the only one.
	 *
	 * @return void
	 */
	public function testEndBeforeStartIsTheOnlyError(): void {
		$errors = $this->service(['startDate' => '2026-12-31', 'endDate' => '2026-01-01'], 2, self::NO_GRAPH)->validateForActivation('prog-1');
		self::assertSame(['Cannot activate: einddatum must be after startdatum'], $errors);
	}//end testEndBeforeStartIsTheOnlyError()

	/**
	 * Without a declared graph the draft -> active fallback admits activation,
	 * which is logged and saved with status active.
	 *
	 * @return void
	 */
	public function testActivationWithFallbackGraphSaves(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Pipelinq: loyalty programme activated',
			['programmeId' => 'prog-1', 'activatedBy' => 'agent']
		);
		$service = $this->service(['status' => 'draft', 'name' => 'Spaar'], 1, self::NO_GRAPH, $logger);

		$result = $service->activate('prog-1', 'agent');

		self::assertCount(1, $this->saved);
		self::assertSame('active', $this->saved[0]['status']);
		self::assertSame('Spaar', $this->saved[0]['name']);
		self::assertSame('active', $result['status']);
	}//end testActivationWithFallbackGraphSaves()

	/**
	 * A status the graph does not lead to active is refused before validation.
	 *
	 * @return void
	 */
	public function testDisallowedTransitionIsRefused(): void {
		$service = $this->service(['status' => 'no-such-state'], 1, __DIR__.'/../../../lib/Settings');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("Cannot activate: transition from 'no-such-state' to 'active' is not allowed");
		$service->activate('prog-1', 'agent');
	}//end testDisallowedTransitionIsRefused()
}//end class
