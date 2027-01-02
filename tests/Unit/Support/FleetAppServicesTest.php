<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Support;

use OCA\Pipelinq\Support\FleetAppServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * Finding another fleet app's services under either namespace it has shipped under.
 */
#[CoversClass(\OCA\Pipelinq\Support\FleetAppServices::class)]
class FleetAppServicesTest extends TestCase {
	public function testClassCandidatesListTheNewNamespaceFirst(): void {
		$this->assertSame(
			['OCA\Integriq\Service\ConsentService', 'OCA\OpenConnector\Service\ConsentService'],
			FleetAppServices::classCandidates(canonical: 'integriq', relative: '\Service\ConsentService')
		);
		$this->assertSame(['OCA\Thematiq\Theme', 'OCA\NLDesign\Theme'], FleetAppServices::classCandidates(canonical: 'thematiq', relative: 'Theme'));
		$this->assertSame([], FleetAppServices::classCandidates(canonical: 'openregister', relative: 'Service\ObjectService'));
	}

	public function testGetServiceFallsBackToTheFormerNamespace(): void {
		$service   = new stdClass();
		$asked     = [];
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service, &$asked): mixed {
				$asked[] = $id;
				if ($id === 'OCA\Larpinq\Service\CharacterService') {
					throw new RuntimeException('not registered');
				}

				return $service;
			}
		);

		$this->assertSame($service, FleetAppServices::getService(container: $container, canonical: 'larpinq', relative: 'Service\CharacterService'));
		$this->assertSame(['OCA\Larpinq\Service\CharacterService', 'OCA\LarpingApp\Service\CharacterService'], $asked);
	}

	public function testGetServiceSkipsNonObjectsAndGivesUpWithNull(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id): mixed {
				if ($id === 'OCA\Learniq\Service\Course') {
					return 'not a service';
				}

				throw new RuntimeException('not registered');
			}
		);

		$this->assertNull(FleetAppServices::getService(container: $container, canonical: 'learniq', relative: 'Service\Course'));

		$never = $this->createMock(type: ContainerInterface::class);
		$never->expects($this->never())->method('get');
		$this->assertNull(FleetAppServices::getService(container: $never, canonical: 'openregister', relative: 'Service\ObjectService'));
	}
}
