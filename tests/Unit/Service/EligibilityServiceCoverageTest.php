<?php

/**
 * Coverage tests for EligibilityService's guards and fallbacks.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\EligibilityService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Unconfigured registers, unreadable stores, odd rows and single-step services.
 */
#[CoversClass(\OCA\Pipelinq\Service\EligibilityService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ConfiguredRegisterId::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class EligibilityServiceCoverageTest extends TestCase {

	/**
	 * Object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Availability mock.
	 *
	 * @var AvailabilityService&MockObject
	 */
	private AvailabilityService&MockObject $availability;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects      = $this->createMock(ObjectServiceInterface::class);
		$this->availability = $this->createMock(AvailabilityService::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service, with the register configured or not.
	 *
	 * @param string $register The configured register.
	 *
	 * @return EligibilityService
	 */
	private function service(string $register='pipelinq'): EligibilityService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				'register' => $register,
				'service_schema' => 'svc',
				'resource_schema' => 'res',
				default => $default,
			}
		);

		return new EligibilityService(appConfig: $config, availabilityService: $this->availability, logger: $this->logger, objectService: $this->objects,registerResolver: new RegisterResolverService(appConfig: $config));
	}//end service()

	/**
	 * Wrap a row as the entity find() returns.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $row): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($row['id'] ?? ''));
		$entity->setObject($row);

		return $entity;
	}//end entity()

	/**
	 * Serve one service row and a list of resource rows.
	 *
	 * @param array<string, mixed>|null $service   The service, null for none.
	 * @param array<int, mixed>         $resources The resource rows.
	 *
	 * @return void
	 */
	private function serve(?array $service, array $resources): void {
		$this->objects->method('find')->willReturn($service === null ? null : self::entity(row: $service));
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config=[]): array => (($config['filters']['schema'] ?? '') === 'res') ? $resources : []
		);
	}//end serve()

	/**
	 * Matching resources: an empty or unknown service gives none.
	 *
	 * @return void
	 */
	public function testMatchingResourcesOfNoService(): void {
		$this->serve(service: null, resources: [['id' => 'r1']]);
		$service = $this->service();

		$this->assertSame([], $service->getMatchingResources(serviceId: ''));
		$this->assertSame([], $service->getMatchingResources(serviceId: 'missing'));
		$this->assertSame([], $service->getEligibleResourcesPerStep(serviceId: 'missing'));
	}//end testMatchingResourcesOfNoService()

	/**
	 * Without a register nothing is read: no service, no resources, no counts.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('findAll');
		$service = $this->service(register: '');

		$this->assertSame([], $service->getEligibleResources(serviceId: 'svc-1'));
		$this->assertSame([], $service->matchingResourceCounts());
	}//end testAnUnconfiguredRegisterReadsNothing()

	/**
	 * Read failures are logged and read as nothing.
	 *
	 * @return void
	 */
	public function testUnreadableStoreReadsAsNothing(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('down'));
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$service = $this->service();

		$this->assertSame([], $service->getEligibleResources(serviceId: 'svc-1'));
		$this->assertSame(['svc-1' => 0], $service->matchingResourceCounts(serviceIds: ['svc-1', '']));
		$this->assertContains('Pipelinq: service load failed for eligibility', $warnings);
		$this->assertContains('Pipelinq: resource list failed for eligibility', $warnings);
	}//end testUnreadableStoreReadsAsNothing()

	/**
	 * A service list row that is no object is skipped, and so is a resource row.
	 *
	 * @return void
	 */
	public function testRowsThatAreNoObjectsAreSkipped(): void {
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config=[]): array => match ($config['filters']['schema'] ?? '') {
				'svc' => ['junk', ['id' => 's1', 'requiredSkills' => []]],
				'res' => [42, ['id' => 'r1']],
				default => [],
			}
		);

		$this->assertSame(['s1' => 1], $this->service()->matchingResourceCounts());
	}//end testRowsThatAreNoObjectsAreSkipped()

	/**
	 * A service without steps is one step needing its first required skill and its duration.
	 *
	 * Messy skill lists are cleaned: non-strings and blanks dropped, entries trimmed,
	 * and a non-array skills value counts as no skills.
	 *
	 * @return void
	 */
	public function testASingleStepServiceUsesItsFirstSkill(): void {
		$this->serve(
			service: ['id' => 's1', 'durationMinutes' => 45, 'requiredSkills' => [7, '  ', ' cut ', 'color'], 'multiStep' => []],
			resources: [
				['id' => 'r1', 'skills' => ['cut']],
				['id' => 'r2', 'skills' => 'cut'],
				['id' => 'r3', 'skills' => ['color']],
			]
		);

		$steps = $this->service()->getEligibleResourcesPerStep(serviceId: 's1');

		$this->assertCount(1, $steps);
		$this->assertSame(0, $steps[0]['stepIndex']);
		$this->assertSame(45, $steps[0]['durationMinutes']);
		$this->assertSame('cut', $steps[0]['skillRequired']);
		$this->assertFalse($steps[0]['allowGap']);
		$this->assertSame(['r1'], array_column($steps[0]['eligibleResources'], 'id'));
	}//end testASingleStepServiceUsesItsFirstSkill()

	/**
	 * A service without skills and a negative duration is one step of 0 minutes for anyone;
	 * a non-array entry in multiStep is dropped.
	 *
	 * @return void
	 */
	public function testStepFallbacks(): void {
		$this->objects->method('find')->willReturnCallback(
			static fn (int|string $id): ObjectEntity => self::entity(
				row: match ($id) {
					'plain' => ['id' => 'plain', 'durationMinutes' => -5],
					default => ['id' => 'multi', 'multiStep' => ['junk', ['durationMinutes' => -1, 'allowGap' => 1]]],
				}
			)
		);
		$this->objects->method('findAll')->willReturn([['id' => 'r1']]);
		$service = $this->service();

		$plain = $service->getEligibleResourcesPerStep(serviceId: 'plain');
		$this->assertSame(0, $plain[0]['durationMinutes']);
		$this->assertSame('', $plain[0]['skillRequired']);
		$this->assertSame(['r1'], array_column($plain[0]['eligibleResources'], 'id'));

		$multi = $service->getEligibleResourcesPerStep(serviceId: 'multi');
		$this->assertCount(1, $multi);
		$this->assertSame(0, $multi[0]['durationMinutes']);
		$this->assertTrue($multi[0]['allowGap']);
		$this->assertSame([], $multi[0]['eligibleResources']);
	}//end testStepFallbacks()

	/**
	 * For a slot: no eligible resource gives none without asking availability;
	 * a resource without id is skipped; only resources with a free slot remain.
	 *
	 * @return void
	 */
	public function testEligibleResourcesForSlot(): void {
		$this->serve(
			service: ['id' => 's1', 'requiredSkills' => []],
			resources: [['name' => 'no id'], ['id' => 'r1'], ['id' => 'r2']]
		);
		$this->availability->expects($this->exactly(2))->method('computeAvailability')->willReturnCallback(
			static fn (string $resourceId, string $date, int $serviceDurationMinutes): array => ($resourceId === 'r2' && $date === '2026-06-01' && $serviceDurationMinutes === 30) ? [['start' => '09:00']] : []
		);

		$result = $this->service()->getEligibleResourcesForSlot(serviceId: 's1', date: '2026-06-01', durationMinutes: 30);

		$this->assertSame([['id' => 'r2']], $result);
	}//end testEligibleResourcesForSlot()

	/**
	 * For a slot: a service nobody qualifies for gives none and availability is not asked.
	 *
	 * @return void
	 */
	public function testNoEligibleResourceForSlot(): void {
		$this->serve(service: ['id' => 's1', 'requiredSkills' => ['x']], resources: [['id' => 'r1']]);
		$this->availability->expects($this->never())->method('computeAvailability');

		$this->assertSame([], $this->service()->getEligibleResourcesForSlot(serviceId: 's1', date: '2026-06-01', durationMinutes: 30));
	}//end testNoEligibleResourceForSlot()
}//end class
