<?php

/**
 * Coverage tests for ConnectorEgress — the full read path through a stand-in
 * OpenRegister and OpenConnector, and readUrl's location guard.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Egress
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Egress;

use OCA\Pipelinq\Service\Egress\ConnectorEgress;
use OCA\Pipelinq\Service\Egress\EgressResult;
use OCA\Pipelinq\Tests\Unit\Support\FakeSlugResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Coverage tests for ConnectorEgress.
 */
#[CoversClass(\OCA\Pipelinq\Service\Egress\ConnectorEgress::class)]
#[UsesClass(\OCA\Pipelinq\Service\Egress\EgressResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\Egress\ConnectorRead::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConnectorSourceRegister::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppServices::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class ConnectorEgressCoverageTest extends TestCase {

	/**
	 * The logger of the last built seam.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Calls the stand-in call service received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * Build the seam.
	 *
	 * @param mixed $source What the object service's find answers (a Throwable is thrown).
	 * @param mixed $callService The call service, or null for none registered.
	 * @param string $configured The configured source id.
	 * @param array<int, string> $present The register slugs this instance carries.
	 *
	 * @return ConnectorEgress
	 */
	private function egress(mixed $source, mixed $callService, string $configured = 'src-1', array $present = ['integriq']): ConnectorEgress {
		$objectService = new class($source) {
			/**
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * @param mixed $id The id.
			 * @param mixed $options The options.
			 *
			 * @return mixed
			 */
			public function find(mixed $id, mixed $options = null): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $callService): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\Integriq\\Service\\CallService' && $callService !== null) {
					return $callService;
				}

				throw new RuntimeException('not registered: ' . $id);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($configured);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new ConnectorEgress(
			container: $container,
			appConfig: $appConfig,
			connectorRegister: FakeSlugResolver::connectorRegister($present),
			logger: $this->logger,
		);
	}//end egress()

	/**
	 * A call service answering the given call log, recording its calls.
	 *
	 * @param mixed $callLog The answer (a Throwable is thrown).
	 *
	 * @return object
	 */
	private function callService(mixed $callLog): object {
		$calls = &$this->calls;
		return new class($callLog, $calls) {
			/**
			 * @param mixed $answer The answer.
			 * @param array<int, array<string, mixed>> $calls The recorded calls.
			 */
			public function __construct(private mixed $answer, private array &$calls) {
			}

			/**
			 * @param mixed $source The source.
			 * @param string $endpoint The endpoint.
			 * @param string $method The method.
			 * @param array<string, mixed> $config The config.
			 *
			 * @return mixed
			 */
			public function call(mixed $source, string $endpoint, string $method, array $config): mixed {
				$this->calls[] = ['source' => $source, 'endpoint' => $endpoint, 'method' => $method, 'config' => $config];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end callService()

	/**
	 * A 2xx call log answers the response body and status.
	 *
	 * @return void
	 */
	public function testReadSucceedsWithBodyFromResponse(): void {
		$egress = $this->egress(
			['id' => 'src-1', 'location' => 'https://api.example.org'],
			$this->callService(['statusCode' => 500, 'response' => ['statusCode' => 201, 'body' => '{"a":1}']])
		);

		$result = $egress->read('k', '/feed', ['query' => ['q' => 1]], 'POST');

		$this->assertTrue($result->succeeded);
		$this->assertSame(201, $result->status);
		$this->assertSame('{"a":1}', $result->body);
		$this->assertSame(
			[['source' => ['id' => 'src-1', 'location' => 'https://api.example.org'], 'endpoint' => '/feed', 'method' => 'POST', 'config' => ['query' => ['q' => 1]]]],
			$this->calls
		);
	}//end testReadSucceedsWithBodyFromResponse()

	/**
	 * A 2xx without a string body answers an empty body; the top-level status
	 * is used when the response carries none.
	 *
	 * @return void
	 */
	public function testReadSucceedsWithoutBody(): void {
		$result = $this->egress(['id' => 'src-1'], $this->callService(['statusCode' => 200, 'response' => ['body' => ['x']]]))
			->read('k', '/feed');

		$this->assertTrue($result->succeeded);
		$this->assertSame(200, $result->status);
		$this->assertSame('', $result->body);
	}//end testReadSucceedsWithoutBody()

	/**
	 * A non-2xx status is refused, carrying the status.
	 *
	 * @return void
	 */
	public function testReadRefusedOnStatus(): void {
		$result = $this->egress(['id' => 'src-1'], $this->callService(['statusCode' => 404]))->read('k', '/missing');

		$this->assertFalse($result->succeeded);
		$this->assertSame(EgressResult::REFUSED, $result->failure);
		$this->assertSame(404, $result->status);
		$this->assertSame('Reading /missing answered with status 404.', $result->reason);
	}//end testReadRefusedOnStatus()

	/**
	 * A call that throws is logged and unavailable.
	 *
	 * @return void
	 */
	public function testReadUnavailableWhenCallThrows(): void {
		$egress = $this->egress(['id' => 'src-1'], $this->callService(new RuntimeException('boom')));
		$this->logger->expects($this->once())->method('warning')->with(
			'ConnectorEgress.read: the call failed',
			['sourceId' => 'src-1', 'endpoint' => '/feed', 'exception' => 'boom']
		);

		$result = $egress->read('k', '/feed');

		$this->assertSame(EgressResult::UNAVAILABLE, $result->failure);
		$this->assertSame('The call through OpenConnector failed.', $result->reason);
	}//end testReadUnavailableWhenCallThrows()

	/**
	 * No call service registered, or one without call(), is unavailable.
	 *
	 * @return void
	 */
	public function testReadUnavailableWithoutCallService(): void {
		$egress = $this->egress(['id' => 'src-1'], null);
		$this->logger->expects($this->once())->method('info')->with('ConnectorEgress.resolveCallService: unavailable');
		$result = $egress->read('k', '/feed');
		$this->assertSame(EgressResult::UNAVAILABLE, $result->failure);
		$this->assertSame('OpenConnector is not available on this instance.', $result->reason);

		$result = $this->egress(['id' => 'src-1'], new stdClass())->read('k', '/feed');
		$this->assertSame(EgressResult::UNAVAILABLE, $result->failure);
		$this->assertSame('OpenConnector is not available on this instance.', $result->reason);
	}//end testReadUnavailableWithoutCallService()

	/**
	 * A source lookup answering neither object nor array is unresolved.
	 *
	 * @return void
	 */
	public function testReadUnavailableWhenSourceIsScalar(): void {
		$result = $this->egress('not-a-source', $this->callService(['statusCode' => 200]))->read('k', '/feed');

		$this->assertSame(EgressResult::UNAVAILABLE, $result->failure);
		$this->assertSame('The OpenConnector source src-1 could not be resolved.', $result->reason);
		$this->assertSame([], $this->calls);
	}//end testReadUnavailableWhenSourceIsScalar()

	/**
	 * readUrl strips the source location and calls the remainder; an explicit
	 * source id wins over the configured one.
	 *
	 * @return void
	 */
	public function testReadUrlWithinLocation(): void {
		$egress = $this->egress(
			['id' => 'src-2', 'location' => 'https://api.example.org/'],
			$this->callService(['statusCode' => 200, 'response' => ['body' => 'ok']]),
			''
		);

		$result = $egress->readUrl('k', ' https://api.example.org/v1/items ', ['h' => 1], ' src-2 ');

		$this->assertTrue($result->succeeded);
		$this->assertSame('ok', $result->body);
		$this->assertSame('/v1/items', $this->calls[0]['endpoint']);
		$this->assertSame('GET', $this->calls[0]['method']);
		$this->assertSame(['h' => 1], $this->calls[0]['config']);
	}//end testReadUrlWithinLocation()

	/**
	 * The location itself is reachable and reads as the empty endpoint; a source
	 * without location passes the url through.
	 *
	 * @return void
	 */
	public function testReadUrlAtLocationAndWithoutLocation(): void {
		$this->egress(['id' => 'src-1', 'location' => 'https://api.example.org'], $this->callService(['statusCode' => 200]))
			->readUrl('k', 'https://api.example.org');
		$this->assertSame('', $this->calls[0]['endpoint']);

		$this->calls = [];
		$this->egress(['id' => 'src-1'], $this->callService(['statusCode' => 200]))
			->readUrl('k', 'https://other.example.org/x');
		$this->assertSame('https://other.example.org/x', $this->calls[0]['endpoint']);
	}//end testReadUrlAtLocationAndWithoutLocation()

	/**
	 * A url outside the source's location is refused without a call, including
	 * a look-alike host that merely starts with the location.
	 *
	 * @return void
	 */
	public function testReadUrlOutsideLocationIsRefused(): void {
		$egress = $this->egress(['id' => 'src-1', 'location' => 'https://api.example.org'], $this->callService(['statusCode' => 200]));

		$result = $egress->readUrl('k', 'https://api.example.org.evil.test/x');

		$this->assertFalse($result->succeeded);
		$this->assertSame(EgressResult::REFUSED, $result->failure);
		$this->assertSame(
			'The source only reaches https://api.example.org, so https://api.example.org.evil.test/x was not requested.',
			$result->reason
		);
		$this->assertSame([], $this->calls);
	}//end testReadUrlOutsideLocationIsRefused()

	/**
	 * readUrl without any source id is not configured.
	 *
	 * @return void
	 */
	public function testReadUrlNotConfigured(): void {
		$result = $this->egress(['id' => 'x'], null, '')->readUrl('competitor.src', 'https://a');

		$this->assertSame(EgressResult::NOT_CONFIGURED, $result->failure);
		$this->assertSame('No OpenConnector source is configured under competitor.src.', $result->reason);
	}//end testReadUrlNotConfigured()

	/**
	 * Without the connector register on this instance the source is unresolved
	 * and no call is made.
	 *
	 * @return void
	 */
	public function testReadUnavailableWithoutConnectorRegister(): void {
		$result = $this->egress(['id' => 'src-1'], $this->callService(['statusCode' => 200]), 'src-1', [])->read('k', '/feed');

		$this->assertSame(EgressResult::UNAVAILABLE, $result->failure);
		$this->assertSame([], $this->calls);
	}//end testReadUnavailableWithoutConnectorRegister()

	/**
	 * A call log without any status is refused, not read as success.
	 *
	 * @return void
	 */
	public function testReadRefusedWithoutStatus(): void {
		$result = $this->egress(['id' => 'src-1'], $this->callService(new stdClass()))->read('k', '/feed');

		$this->assertSame(EgressResult::REFUSED, $result->failure);
		$this->assertSame(0, $result->status);
	}//end testReadRefusedWithoutStatus()
}//end class
