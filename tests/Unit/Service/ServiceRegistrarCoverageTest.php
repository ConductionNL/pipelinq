<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceSourceRegistry;
use OCA\Pipelinq\Service\AppointmentCalendarLeafProvider;
use OCA\Pipelinq\Service\AppointmentEmailService;
use OCA\Pipelinq\Service\AppointmentPaymentProvider;
use OCA\Pipelinq\Service\AvailabilityService;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\External\Berichtenbox\BerichtenboxAdapterInterface;
use OCA\Pipelinq\Service\External\Berichtenbox\LogBerichtenboxAdapter;
use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\HaalCentraalClient;
use OCA\Pipelinq\Service\PipelinqEvidenceSourceProvider;
use OCA\Pipelinq\Service\ServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The Service component's register-time bindings and boot-time seams, and
 * that one unavailable collaborator never stops the others being wired.
 *
 * @covers \OCA\Pipelinq\Service\ServiceRegistrar
 * @uses   \OCA\Pipelinq\Service\ContractBindings
 * @uses   \OCA\Pipelinq\Service\AppointmentSeams
 * @uses   \OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider
 * @uses   \OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider
 *
 * @spec openspec/changes/avg-consume-or-workflow/specs/avg-or-seam-bindings/spec.md
 */
class ServiceRegistrarCoverageTest extends TestCase {

	private const IDENTITY_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Identity\\IdentityVerifyRegistry';

	private const REGULATOR_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Regulator\\RegulatorEscalateRegistry';

	private const EVIDENCE_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Evidence\\EvidenceSourceRegistry';

	/**
	 * A container answering the given services and throwing for anything else.
	 *
	 * @param array<string, object> $services Services by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException('cannot build '.$id);
				}

				return $services[$id];
			}
		);
		return $container;
	}//end container()

	/**
	 * An OpenRegister provider registry that records what is added.
	 *
	 * @return object
	 */
	private function registry(): object {
		return new class {
			/**
			 * The providers added.
			 *
			 * @var array<int, object>
			 */
			public array $added = [];

			/**
			 * Add a provider.
			 *
			 * @param object $provider The provider.
			 *
			 * @return bool
			 */
			public function addProvider(object $provider): bool {
				$this->added[] = $provider;
				return true;
			}
		};
	}//end registry()

	/**
	 * A container answering the given services, throwing for anything else, and recording every id asked for.
	 *
	 * @param array<string, object> $services Services by id.
	 * @param array<int, string>    $asked    Receives the ids asked for, in order.
	 *
	 * @return ContainerInterface
	 */
	private function recordingContainer(array $services, array &$asked): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static function (string $id) use ($services, &$asked): object {
				$asked[] = $id;
				if (isset($services[$id]) === false) {
					throw new RuntimeException('cannot build '.$id);
				}

				return $services[$id];
			}
		);
		return $container;
	}//end recordingContainer()

	/**
	 * Register aliases Berichtenbox to the log-only adapter, registers both GDPR factories (which build their
	 * providers) and registers the two booking services with the factories that attach their collaborators.
	 *
	 * @return void
	 */
	public function testRegisterBindsBerichtenboxAndTheGdprProviderFactories(): void {
		$aliases   = [];
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			callback: static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);
		$context->expects($this->exactly(count: 4))->method('registerService')->willReturnCallback(
			callback: static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new ServiceRegistrar())->register($context);

		$this->assertSame(expected: LogBerichtenboxAdapter::class, actual: $aliases[BerichtenboxAdapterInterface::class] ?? null);
		$this->assertSame(
			expected: [
				PipelinqBsnIdentityVerifyProvider::class,
				PipelinqApRegulatorEscalateProvider::class,
				AvailabilityService::class,
				BookingService::class,
			],
			actual: array_keys($factories)
		);

		$container = $this->container(
			services: [
				BsnValidationService::class => $this->createMock(originalClassName: BsnValidationService::class),
				HaalCentraalClient::class => $this->createMock(originalClassName: HaalCentraalClient::class),
				LoggerInterface::class => $this->createMock(originalClassName: LoggerInterface::class),
			]
		);
		$this->assertInstanceOf(
			expected: PipelinqBsnIdentityVerifyProvider::class,
			actual: $factories[PipelinqBsnIdentityVerifyProvider::class]($container)
		);
		$this->assertInstanceOf(
			expected: PipelinqApRegulatorEscalateProvider::class,
			actual: $factories[PipelinqApRegulatorEscalateProvider::class]($container)
		);
	}//end testRegisterBindsBerichtenboxAndTheGdprProviderFactories()

	/**
	 * With every collaborator available, boot adds all three OpenRegister providers and never builds a booking
	 * service: those get their collaborators when they are first built, so boot (which runs on every request)
	 * stays cheap.
	 *
	 * @return void
	 */
	public function testBootWiresEverySeam(): void {
		$identity = $this->createMock(originalClassName: PipelinqBsnIdentityVerifyProvider::class);
		$escalate = $this->createMock(originalClassName: PipelinqApRegulatorEscalateProvider::class);
		$evidence = $this->createMock(originalClassName: PipelinqEvidenceSourceProvider::class);

		$booking = $this->createMock(originalClassName: BookingService::class);
		$booking->expects($this->never())->method($this->anything());
		$availability = $this->createMock(originalClassName: AvailabilityService::class);
		$availability->expects($this->never())->method($this->anything());
		$evidenceRegistry = $this->createMock(originalClassName: EvidenceSourceRegistry::class);
		$evidenceRegistry->expects($this->once())->method('addProvider')->with($evidence)->willReturn(value: true);

		$identityRegistry  = $this->registry();
		$regulatorRegistry = $this->registry();

		$asked = [];
		(new ServiceRegistrar())->boot(
			$this->recordingContainer(
				services: [
					BookingService::class => $booking,
					AvailabilityService::class => $availability,
					AppointmentEmailService::class => $this->createMock(originalClassName: AppointmentEmailService::class),
					AppointmentCalendarLeafProvider::class => $this->createMock(originalClassName: AppointmentCalendarLeafProvider::class),
					AppointmentPaymentProvider::class => $this->createMock(originalClassName: AppointmentPaymentProvider::class),
					PipelinqBsnIdentityVerifyProvider::class => $identity,
					PipelinqApRegulatorEscalateProvider::class => $escalate,
					PipelinqEvidenceSourceProvider::class => $evidence,
					self::IDENTITY_REGISTRY => $identityRegistry,
					self::REGULATOR_REGISTRY => $regulatorRegistry,
					self::EVIDENCE_REGISTRY => $evidenceRegistry,
				],
				asked: $asked
			)
		);

		$this->assertSame(expected: [$identity], actual: $identityRegistry->added);
		$this->assertSame(expected: [$escalate], actual: $regulatorRegistry->added);
		$lazyServices = [
			BookingService::class,
			AvailabilityService::class,
			AppointmentEmailService::class,
			AppointmentCalendarLeafProvider::class,
			AppointmentPaymentProvider::class,
		];
		foreach ($lazyServices as $lazy) {
			$this->assertNotContains(needle: $lazy, haystack: $asked);
		}
	}//end testBootWiresEverySeam()

	/**
	 * A registry or provider that cannot be built leaves only its own seam unwired; nothing escapes boot.
	 *
	 * @return void
	 */
	public function testBootKeepsTheOtherSeamsWhenOneCannotBeBuilt(): void {
		$escalate = $this->createMock(originalClassName: PipelinqApRegulatorEscalateProvider::class);

		$regulatorRegistry = $this->registry();

		// No identity registry and no DSAR evidence registry.
		(new ServiceRegistrar())->boot(
			$this->container(
				services: [
					PipelinqApRegulatorEscalateProvider::class => $escalate,
					self::REGULATOR_REGISTRY => $regulatorRegistry,
				]
			)
		);

		$this->assertSame(expected: [$escalate], actual: $regulatorRegistry->added);
	}//end testBootKeepsTheOtherSeamsWhenOneCannotBeBuilt()

	/**
	 * Without OpenRegister at all, boot completes and wires nothing: it asks only for the three registries.
	 *
	 * @return void
	 */
	public function testBootSurvivesAnEmptyContainer(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->exactly(count: 3))
			->method('get')
			->willThrowException(exception: new RuntimeException('absent'));

		(new ServiceRegistrar())->boot($container);
	}//end testBootSurvivesAnEmptyContainer()
}//end class
