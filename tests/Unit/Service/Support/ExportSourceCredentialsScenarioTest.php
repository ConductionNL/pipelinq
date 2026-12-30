<?php

/**
 * The two credential scenarios of bi-export-and-data-warehouse-sink: a legacy
 * inline apikey is read from an unrendered source, and a broker-vaulted source
 * hands back no raw secret.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-legacy-inline-credentials-resolve-from-a-raw-source-read
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Service\Export\ExportDestinationService;
use OCA\Pipelinq\Service\Support\ExportSourceCredentials;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Drives the trait through a host that carries ExportDestinationService's own
 * legacy secret field list.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\ExportSourceCredentials::class)]
class ExportSourceCredentialsScenarioTest extends TestCase {

	/**
	 * A host whose source store answers the given source.
	 *
	 * @param array<string, mixed> $source The connector source the store holds.
	 *
	 * @return ExportSourceCredentialsScenarioHost
	 */
	private function host(array $source): ExportSourceCredentialsScenarioHost {
		$register = $this->createStub(originalClassName: ConnectorSourceRegister::class);
		$register->method('slugOrNull')->willReturn('openconnector');

		return new ExportSourceCredentialsScenarioHost(
			connectorRegister: $register,
			logger: $this->createStub(originalClassName: LoggerInterface::class),
			source: $source
		);
	}//end host()

	/**
	 * The host's secret field list is ExportDestinationService's own.
	 *
	 * @return void
	 */
	public function testTheHostCarriesTheServicesLegacyFields(): void {
		$constant = new \ReflectionClassConstant(ExportDestinationService::class, 'OPENCONNECTOR_LEGACY_SECRET_FIELDS');
		$this->assertSame(expected: $constant->getValue(), actual: ExportSourceCredentialsScenarioHost::FIELDS);
		$this->assertContains(needle: 'apikey', haystack: ExportSourceCredentialsScenarioHost::FIELDS);
	}//end testTheHostCarriesTheServicesLegacyFields()

	/**
	 * Scenario: Legacy inline credentials resolve from a raw source read.
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-legacy-inline-credentials-resolve-from-a-raw-source-read
	 *
	 * @return void
	 */
	public function testALegacyApikeyResolvesFromARawSourceRead(): void {
		$host = $this->host(source: ['apikey' => 'k-123', 'name' => 'Warehouse']);

		$credentials = $host->resolve(destination: ['connectorSourceId' => 'src-1']);

		$this->assertSame(expected: ['apikey' => 'k-123'], actual: $credentials);
		$this->assertSame(expected: 'src-1', actual: $host->asked['id']);
		$this->assertSame(expected: 'openconnector', actual: $host->asked['register']);
		$this->assertSame(expected: 'source', actual: $host->asked['schema']);
		$this->assertFalse(condition: $host->asked['render'], message: 'the source is read unrendered, so the secret is not masked');
	}//end testALegacyApikeyResolvesFromARawSourceRead()

	/**
	 * Scenario: A broker-vaulted source yields no directly extractable secret.
	 *
	 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-a-broker-vaulted-source-yields-no-directly-extractable-secret
	 *
	 * @return void
	 */
	public function testABrokerVaultedSourceYieldsNoRawSecret(): void {
		$authentication = ['type' => 'apikey', 'credentialRef' => 'keepiq:cred-42'];
		$host           = $this->host(source: ['name' => 'Warehouse', 'configuration' => ['authentication' => $authentication]]);

		$credentials = $host->resolve(destination: ['connectorSourceId' => 'src-2']);

		$this->assertSame(expected: ['authentication' => $authentication], actual: $credentials);
		foreach (ExportSourceCredentialsScenarioHost::FIELDS as $field) {
			$this->assertArrayNotHasKey(key: $field, array: $credentials);
		}
	}//end testABrokerVaultedSourceYieldsNoRawSecret()
}//end class

/**
 * A host with ExportDestinationService's constants and a recording object service.
 */
final class ExportSourceCredentialsScenarioHost {
	use ExportSourceCredentials;

	public const FIELDS = ['apikey', 'secret', 'password', 'jwt'];

	private const OPENCONNECTOR_LEGACY_SECRET_FIELDS = self::FIELDS;

	private const OPENCONNECTOR_SOURCE_SCHEMA_SLUG = 'source';

	private const CREDENTIALS_FAILURE_MESSAGE = 'credentials failed';

	/**
	 * What the object service was asked.
	 *
	 * @var array<string, mixed>
	 */
	public array $asked = [];

	/**
	 * Constructor.
	 *
	 * @param ConnectorSourceRegister $connectorRegister The register resolver.
	 * @param LoggerInterface         $logger            The logger.
	 * @param array<string, mixed>    $source            The source the store answers.
	 */
	public function __construct(
		private ConnectorSourceRegister $connectorRegister,
		private LoggerInterface $logger,
		private array $source,
	) {
	}//end __construct()

	/**
	 * Resolve a destination's credentials.
	 *
	 * @param array<string, mixed> $destination The destination.
	 *
	 * @return array<string, mixed>
	 */
	public function resolve(array $destination): array {
		return $this->resolveCredentials(destination: $destination);
	}//end resolve()

	/**
	 * A fake object service that records the find.
	 *
	 * @return object
	 */
	private function getObjectService(): object {
		return new class($this) {
			/**
			 * Constructor.
			 *
			 * @param ExportSourceCredentialsScenarioHost $host The host.
			 */
			public function __construct(private ExportSourceCredentialsScenarioHost $host) {
			}

			/**
			 * Record the read and answer the source.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options=null): array {
				$this->host->asked = [
					'id'       => $id,
					'register' => $options?->register,
					'schema'   => $options?->schema,
					'render'   => $options?->render,
				];
				return $this->host->source();
			}
		};
	}//end getObjectService()

	/**
	 * The source the store answers.
	 *
	 * @return array<string, mixed>
	 */
	public function source(): array {
		return $this->source;
	}//end source()

	/**
	 * Array form of an object.
	 *
	 * @param mixed $object The object.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $object): array {
		return (array) $object;
	}//end toArray()
}//end class
