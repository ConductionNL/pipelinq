<?php

/**
 * Unit tests: DealUpdatedListener and SlaObjectUpdatedListener build their
 * services only for their own objects.
 *
 * Both listeners run on every object update of every app. An update of an
 * object they do not handle must not resolve the forecast deal service or the
 * SLA engine from the container.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\Contracts\ForecastDealServiceInterface;
use OCA\Pipelinq\Listener\DealUpdatedListener;
use OCA\Pipelinq\Listener\DeferredWorkGuard;
use OCA\Pipelinq\Listener\SlaObjectUpdatedListener;
use OCA\Pipelinq\Service\ForecastDealService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SchemaMapService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Asserts the services are resolved on match only.
 */
class DealSlaUpdatedResolveOnMatchTest extends TestCase {

	/**
	 * Reset the in-flight guard.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		DeferredWorkGuard::reset();
	}//end setUp()

	/**
	 * Reset the in-flight guard.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DeferredWorkGuard::reset();
	}//end tearDown()

	/**
	 * A client update resolves nothing from the container in either listener.
	 *
	 * @return void
	 */
	public function testAForeignUpdateResolvesNoService(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$event = $this->updated(schema: 'schema-client', data: ['name' => 'Acme']);

		$this->dealListener(container: $container)->handle(event: $event);
		$this->slaListener(container: $container)->handle(event: $event);
	}//end testAForeignUpdateResolvesNoService()

	/**
	 * A lead update resolves the forecast deal service, once.
	 *
	 * @return void
	 */
	public function testALeadUpdateResolvesTheDealService(): void {
		$deals = $this->createMock(originalClassName: ForecastDealService::class);
		$deals->method('validateTransition')->willReturn(null);
		$deals->method('applyReopenReset')->willReturn(null);
		$deals->method('applySlip')->willReturn(null);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')
			->with(ForecastDealServiceInterface::class)
			->willReturn($deals);

		$this->dealListener(container: $container)->handle(event: $this->updated(schema: 'schema-lead', data: ['title' => 'Deal']));
	}//end testALeadUpdateResolvesTheDealService()

	/**
	 * The deal listener under test.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return DealUpdatedListener
	 */
	private function dealListener(ContainerInterface $container): DealUpdatedListener {
		return new DealUpdatedListener(
			schemaMapService: $this->schemaMap(),
			container: $container,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			deferral: new RecordingDeferralService(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		,
			registerResolver: new RegisterResolverService(appConfig: $this->createMock(originalClassName: IAppConfig::class)));
	}//end dealListener()

	/**
	 * The SLA listener under test.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SlaObjectUpdatedListener
	 */
	private function slaListener(ContainerInterface $container): SlaObjectUpdatedListener {
		return new SlaObjectUpdatedListener(
			schemaMapService: $this->schemaMap(),
			container: $container,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			deferral: new RecordingDeferralService(),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		,
			registerResolver: new RegisterResolverService(appConfig: $this->createMock(originalClassName: IAppConfig::class)));
	}//end slaListener()

	/**
	 * A schema map that knows a lead and a client schema.
	 *
	 * @return SchemaMapService
	 */
	private function schemaMap(): SchemaMapService {
		$map = $this->createMock(originalClassName: SchemaMapService::class);
		$map->method('resolveEntityType')->willReturnCallback(
			callback: static fn (?string $schemaId): ?string => match ($schemaId) {
				'schema-lead' => 'lead',
				default => 'client',
			}
		);
		return $map;
	}//end schemaMap()

	/**
	 * An update event of one object.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectUpdatedEvent
	 */
	private function updated(string $schema, array $data): ObjectUpdatedEvent {
		$entities = [];
		foreach ([0, 1] as $index) {
			$entity = new ObjectEntity();
			$entity->setUuid('object-1');
			$entity->setSchema($schema);
			$entity->setObject($data);
			$entities[$index] = $entity;
		}

		return new ObjectUpdatedEvent($entities[0], $entities[1]);
	}//end updated()
}//end class
