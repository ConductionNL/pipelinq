<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\GdprSeamProviders;
use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\HaalCentraalClient;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for how pipelinq plugs its identity-verify and regulator-escalate
 * providers into OpenRegister's GDPR seams.
 */
class GdprSeamProvidersTest extends TestCase {

	private const IDENTITY_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Identity\\IdentityVerifyRegistry';

	private const REGULATOR_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Regulator\\RegulatorEscalateRegistry';

	/**
	 * Register adds a factory for each provider, and each factory builds its
	 * provider from the container.
	 *
	 * @return void
	 */
	public function testRegisterAddsAFactoryPerProvider(): void {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		(new GdprSeamProviders())->register(context: $context);

		$this->assertSame(
			expected: [PipelinqBsnIdentityVerifyProvider::class, PipelinqApRegulatorEscalateProvider::class],
			actual: array_keys($factories)
		);

		$container = $this->container(
			services: [
				BsnValidationService::class => $this->createMock(originalClassName: BsnValidationService::class),
				HaalCentraalClient::class   => $this->createMock(originalClassName: HaalCentraalClient::class),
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
	}//end testRegisterAddsAFactoryPerProvider()

	/**
	 * Boot hands OpenRegister's identity registry the deferred stand-in, so the
	 * BRP chain is not built per request, and its regulator registry the
	 * escalate provider.
	 *
	 * @return void
	 */
	public function testBootAddsTheProvidersToOpenRegistersRegistries(): void {
		$identity  = $this->registry();
		$regulator = $this->registry();
		$escalate  = new PipelinqApRegulatorEscalateProvider(logger: $this->createMock(originalClassName: LoggerInterface::class));

		(new GdprSeamProviders())->boot(
			container: $this->container(
				services: [
					self::IDENTITY_REGISTRY                  => $identity,
					self::REGULATOR_REGISTRY                 => $regulator,
					PipelinqApRegulatorEscalateProvider::class => $escalate,
				]
			)
		);

		$this->assertCount(expectedCount: 1, haystack: $identity->providers);
		$this->assertInstanceOf(expected: DeferredBsnIdentityVerifyProvider::class, actual: $identity->providers[0]);
		$this->assertSame(expected: [$escalate], actual: $regulator->providers);
	}//end testBootAddsTheProvidersToOpenRegistersRegistries()

	/**
	 * Without OpenRegister's seams boot adds nothing and does not throw; one
	 * missing seam does not stop the other.
	 *
	 * @return void
	 */
	public function testBootWithoutTheSeamsAddsNothingAndKeepsTheOther(): void {
		(new GdprSeamProviders())->boot(container: $this->container(services: []));

		$regulator = $this->registry();
		$escalate  = new PipelinqApRegulatorEscalateProvider(logger: $this->createMock(originalClassName: LoggerInterface::class));
		(new GdprSeamProviders())->boot(
			container: $this->container(
				services: [
					self::REGULATOR_REGISTRY                 => $regulator,
					PipelinqApRegulatorEscalateProvider::class => $escalate,
				]
			)
		);

		$this->assertSame(expected: [$escalate], actual: $regulator->providers);
	}//end testBootWithoutTheSeamsAddsNothingAndKeepsTheOther()

	/**
	 * A container that answers the given services and a logger, and throws for anything else.
	 *
	 * @param array<string, object> $services The services by name.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$services[LoggerInterface::class] = $this->createMock(originalClassName: LoggerInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (array_key_exists($id, $services) === false) {
					throw new class("No service $id") extends RuntimeException implements NotFoundExceptionInterface {
					};
				}

				return $services[$id];
			}
		);

		return $container;
	}//end container()

	/**
	 * A registry stand-in that records the providers it is given.
	 *
	 * @return object
	 */
	private function registry(): object {
		return new class {
			/**
			 * @var array<int, object>
			 */
			public array $providers = [];

			/**
			 * @param object $provider The provider.
			 *
			 * @return void
			 */
			public function addProvider(object $provider): void {
				$this->providers[] = $provider;
			}//end addProvider()
		};
	}//end registry()
}//end class
