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
use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\HaalCentraalClient;
use OCA\Pipelinq\Service\PipelinqEvidenceSourceProvider;
use OCA\Pipelinq\Service\RegisterResolverService;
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
 * @covers \OCA\Pipelinq\Service\GdprSeamProviders
 * @uses   \OCA\Pipelinq\Service\ContractBindings
 * @uses   \OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider
 * @uses   \OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider
 * @uses   \OCA\Pipelinq\Service\AppointmentServiceFactories
 * @uses   \OCA\Pipelinq\Service\PipelinqEvidenceSourceProvider
 * @uses   \OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider
 *
 * @spec openspec/specs/avg-or-seam-bindings/spec.md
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
		$this->asked = [];
		$asked       = &$this->asked;
		$container   = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services, &$asked): object {
				$asked[] = $id;
				if (isset($services[$id]) === false) {
					throw new RuntimeException('cannot build '.$id);
				}

				return $services[$id];
			}
		);
		return $container;
	}//end container()

	/**
	 * The ids the last built container was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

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
	 * Register aliases Berichtenbox to the log-only adapter and registers both GDPR factories, which build their providers.
	 *
	 * @return void
	 */
	public function testRegisterBindsBerichtenboxAndTheGdprProviderFactories(): void {
		$aliases   = [];
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);
		$context->expects($this->exactly(count: 5))->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new ServiceRegistrar())->register($context);

		$this->assertSame(LogBerichtenboxAdapter::class, $aliases[BerichtenboxAdapterInterface::class] ?? null);
		$this->assertSame(
			expected: [
				PipelinqBsnIdentityVerifyProvider::class,
				PipelinqApRegulatorEscalateProvider::class,
				AvailabilityService::class,
				BookingService::class,
				PipelinqEvidenceSourceProvider::class,
			],
			actual: array_keys($factories)
		);

		$container = $this->container(
			[
				BsnValidationService::class => $this->createMock(BsnValidationService::class),
				HaalCentraalClient::class => $this->createMock(HaalCentraalClient::class),
				LoggerInterface::class => $this->createMock(LoggerInterface::class),
			]
		);
		$this->assertInstanceOf(PipelinqBsnIdentityVerifyProvider::class, $factories[PipelinqBsnIdentityVerifyProvider::class]($container));
		$this->assertInstanceOf(PipelinqApRegulatorEscalateProvider::class, $factories[PipelinqApRegulatorEscalateProvider::class]($container));

		// The DSAR evidence provider is built without its ticket resolver (nothing of OpenRegister's object service).
		$evidenceConfig    = $this->createMock(originalClassName: \OCP\IAppConfig::class);
		$evidenceContainer = $this->container(
			services: [
				\OCP\IAppConfig::class => $evidenceConfig,
				LoggerInterface::class => $this->createMock(originalClassName: LoggerInterface::class),
				\OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface::class => new RegisterResolverService(appConfig: $evidenceConfig),
			]
		);
		$this->assertInstanceOf(
			expected: PipelinqEvidenceSourceProvider::class,
			actual: $factories[PipelinqEvidenceSourceProvider::class]($evidenceContainer)
		);
	}//end testRegisterBindsBerichtenboxAndTheGdprProviderFactories()

	/**
	 * With every collaborator available, boot adds all three OpenRegister providers and builds no booking service.
	 *
	 * @return void
	 */
	public function testBootWiresEverySeam(): void {
		$email    = $this->createMock(AppointmentEmailService::class);
		$calendar = $this->createMock(AppointmentCalendarLeafProvider::class);
		$payment  = $this->createMock(AppointmentPaymentProvider::class);
		$identity = $this->createMock(PipelinqBsnIdentityVerifyProvider::class);
		$escalate = $this->createMock(PipelinqApRegulatorEscalateProvider::class);
		$evidence = $this->createMock(PipelinqEvidenceSourceProvider::class);

		$booking = $this->createMock(BookingService::class);
		$booking->expects($this->never())->method($this->anything());
		$availability = $this->createMock(AvailabilityService::class);
		$availability->expects($this->never())->method($this->anything());
		$evidenceRegistry = $this->createMock(EvidenceSourceRegistry::class);
		$evidenceRegistry->expects($this->once())->method('addProvider')->with($evidence)->willReturn(true);

		$identityRegistry  = $this->registry();
		$regulatorRegistry = $this->registry();

		(new ServiceRegistrar())->boot(
			$this->container(
				[
					BookingService::class => $booking,
					AvailabilityService::class => $availability,
					AppointmentEmailService::class => $email,
					AppointmentCalendarLeafProvider::class => $calendar,
					AppointmentPaymentProvider::class => $payment,
					PipelinqBsnIdentityVerifyProvider::class => $identity,
					PipelinqApRegulatorEscalateProvider::class => $escalate,
					PipelinqEvidenceSourceProvider::class => $evidence,
					LoggerInterface::class => $this->createMock(LoggerInterface::class),
					self::IDENTITY_REGISTRY => $identityRegistry,
					self::REGULATOR_REGISTRY => $regulatorRegistry,
					self::EVIDENCE_REGISTRY => $evidenceRegistry,
				]
			)
		);

		// The identity registry gets the deferred stand-in; the real provider is not built at boot.
		$this->assertCount(1, $identityRegistry->added);
		$this->assertInstanceOf(DeferredBsnIdentityVerifyProvider::class, $identityRegistry->added[0]);
		$this->assertSame(PipelinqBsnIdentityVerifyProvider::PROVIDER_ID, $identityRegistry->added[0]->getProviderId());
		$this->assertNotContains(PipelinqBsnIdentityVerifyProvider::class, $this->asked);
		$this->assertSame([$escalate], $regulatorRegistry->added);
	}//end testBootWiresEverySeam()

	/**
	 * A registry that cannot be built leaves only its own provider unadded; nothing escapes boot.
	 *
	 * @return void
	 */
	public function testBootKeepsTheOtherSeamsWhenOneCannotBeBuilt(): void {
		$email    = $this->createMock(AppointmentEmailService::class);
		$payment  = $this->createMock(AppointmentPaymentProvider::class);
		$escalate = $this->createMock(PipelinqApRegulatorEscalateProvider::class);

		$booking = $this->createMock(BookingService::class);
		$booking->expects($this->never())->method($this->anything());
		$availability = $this->createMock(AvailabilityService::class);
		$availability->expects($this->never())->method($this->anything());

		$regulatorRegistry = $this->registry();

		// No calendar leaf, no identity registry and no DSAR evidence registry.
		(new ServiceRegistrar())->boot(
			$this->container(
				[
					BookingService::class => $booking,
					AvailabilityService::class => $availability,
					AppointmentEmailService::class => $email,
					AppointmentPaymentProvider::class => $payment,
					PipelinqApRegulatorEscalateProvider::class => $escalate,
					self::REGULATOR_REGISTRY => $regulatorRegistry,
				]
			)
		);

		$this->assertSame([$escalate], $regulatorRegistry->added);
	}//end testBootKeepsTheOtherSeamsWhenOneCannotBeBuilt()

	/**
	 * Without OpenRegister or the booking services at all, boot completes and wires nothing.
	 *
	 * @return void
	 */
	public function testBootSurvivesAnEmptyContainer(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(count: 3))->method('get')->willThrowException(new RuntimeException('absent'));

		(new ServiceRegistrar())->boot($container);
	}//end testBootSurvivesAnEmptyContainer()
}//end class
