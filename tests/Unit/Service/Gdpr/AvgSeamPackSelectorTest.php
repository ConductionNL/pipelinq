<?php

/**
 * The NL policy pack's seam selectors resolve to the providers pipelinq boots into OpenRegister.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Gdpr;

use OCA\Pipelinq\Service\Gdpr\DeferredBsnIdentityVerifyProvider;
use OCA\Pipelinq\Service\Gdpr\PipelinqApRegulatorEscalateProvider;
use OCA\Pipelinq\Service\GdprSeamProviders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Boots the seam providers into stand-in registries and looks each one up by
 * the id the shipped NL pack names, as OpenRegister's case engine does.
 */
#[CoversClass(GdprSeamProviders::class)]
class AvgSeamPackSelectorTest extends TestCase {

	private const IDENTITY_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Identity\\IdentityVerifyRegistry';

	private const REGULATOR_REGISTRY = 'OCA\\OpenRegister\\Service\\Gdpr\\Regulator\\RegulatorEscalateRegistry';

	private const PACK_FILE = __DIR__ . '/../../../../lib/Settings/register.d/41-avg-nl-policy-pack.json';

	/**
	 * The identity registry OpenRegister is given holds a provider under the
	 * id the NL pack selects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md#scenario-pipelinqs-identity-provider-registers-and-is-discoverable
	 */
	public function testTheIdentityProviderIsFoundByTheNlPackSelector(): void {
		$selector = $this->packSelector(key: 'identityVerifyProvider');
		[$identity] = $this->boot();

		$this->assertSame(expected: 'pipelinq-bsn-brp', actual: $selector);
		$found = $identity->byId(id: $selector);
		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertInstanceOf(expected: DeferredBsnIdentityVerifyProvider::class, actual: $found[0]);
	}//end testTheIdentityProviderIsFoundByTheNlPackSelector()

	/**
	 * The regulator registry OpenRegister is given holds a provider under the
	 * id the NL pack selects.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-or-seam-bindings/spec.md#scenario-pipelinqs-regulator-provider-registers-and-is-discoverable
	 */
	public function testTheRegulatorProviderIsFoundByTheNlPackSelector(): void {
		$selector = $this->packSelector(key: 'regulatorEscalateProvider');
		[, $regulator] = $this->boot();

		$this->assertSame(expected: 'pipelinq-ap-complaint', actual: $selector);
		$found = $regulator->byId(id: $selector);
		$this->assertCount(expectedCount: 1, haystack: $found);
		$this->assertInstanceOf(expected: PipelinqApRegulatorEscalateProvider::class, actual: $found[0]);
	}//end testTheRegulatorProviderIsFoundByTheNlPackSelector()

	/**
	 * The selector value the shipped NL pack carries for one seam.
	 *
	 * @param string $key The pack property naming the provider.
	 *
	 * @return string
	 */
	private function packSelector(string $key): string {
		$register = json_decode((string) file_get_contents(self::PACK_FILE), true, 512, JSON_THROW_ON_ERROR);
		$packs    = array_values(
			array_filter(
				$register['components']['objects'],
				static fn (array $object): bool => ($object['@self']['schema'] ?? null) === 'dsarPolicyPack'
					&& ($object['jurisdiction'] ?? null) === 'nl'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $packs, message: 'the register fragment ships one NL pack');

		return $packs[0][$key];
	}//end packSelector()

	/**
	 * Boot the seam providers into two stand-in registries.
	 *
	 * @return array{0: object, 1: object} The identity and the regulator registry.
	 */
	private function boot(): array {
		$identity  = $this->registry();
		$regulator = $this->registry();
		$logger    = new NullLogger();
		$services  = [
			self::IDENTITY_REGISTRY                    => $identity,
			self::REGULATOR_REGISTRY                   => $regulator,
			LoggerInterface::class                     => $logger,
			PipelinqApRegulatorEscalateProvider::class => new PipelinqApRegulatorEscalateProvider(logger: $logger),
		];
		$container = new class($services) implements ContainerInterface {
			/**
			 * @param array<string, object> $services The services by name.
			 */
			public function __construct(private readonly array $services) {
			}//end __construct()

			/**
			 * @param string $id The service name.
			 *
			 * @return object
			 */
			public function get(string $id): object {
				if ($this->has(id: $id) === false) {
					throw new class("No service $id") extends RuntimeException implements NotFoundExceptionInterface {
					};
				}

				return $this->services[$id];
			}//end get()

			/**
			 * @param string $id The service name.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return array_key_exists($id, $this->services);
			}//end has()
		};

		(new GdprSeamProviders())->boot(container: $container);

		return [$identity, $regulator];
	}//end boot()

	/**
	 * A registry stand-in that records its providers and finds them by id.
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

			/**
			 * @param string $id The provider id.
			 *
			 * @return array<int, object> The providers with that id.
			 */
			public function byId(string $id): array {
				return array_values(
					array_filter(
						$this->providers,
						static fn (object $provider): bool => $provider->getProviderId() === $id
					)
				);
			}//end byId()
		};
	}//end registry()
}//end class
