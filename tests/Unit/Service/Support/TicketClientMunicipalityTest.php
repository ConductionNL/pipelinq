<?php

/**
 * Unit tests for the TicketClientMunicipality trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\Support\TicketClientMunicipality;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A new ticket takes its client's municipality when it names none.
 *
 * @spec exclude shared plumbing of the ticket service, no spec surface of its own.
 */
final class TicketClientMunicipalityTest extends TestCase {

	/**
	 * A host using the trait.
	 *
	 * @param mixed                $client     The client object find() returns, or a RuntimeException to throw.
	 * @param string               $schema     The configured client schema.
	 * @param LoggerInterface|null $logger     The logger.
	 *
	 * @return object The host, with `fill()` and the recorded `$os->finds`.
	 */
	private function host(mixed $client, string $schema='15', ?LoggerInterface $logger=null): object {
		$appConfig = new class($schema) {
			public function __construct(private string $schema) {
			}

			public function getValueString(string $app, string $key, string $default=''): string {
				return ($key === 'client_schema' ? $this->schema : $default);
			}
		};

		$os = new class($client) {
			/** @var array<int, array{0: string, 1: ObjectFindOptions}> */
			public array $finds = [];

			public function __construct(private mixed $client) {
			}

			public function find(string $id, ObjectFindOptions $options): mixed {
				$this->finds[] = [$id, $options];
				if ($this->client instanceof RuntimeException) {
					throw $this->client;
				}

				return $this->client;
			}
		};

		return new class($appConfig, $os, ($logger ?? $this->createMock(LoggerInterface::class))) {
			use TicketClientMunicipality;

			public function __construct(public object $appConfig, public object $os, public LoggerInterface $logger) {
			}

			private function getObjectService(): object {
				return $this->os;
			}

			private function getRegisterId(): string {
				return '4';
			}

			public function fill(array $payload): array {
				return $this->withClientMunicipality($payload);
			}
		};
	}//end host()

	/**
	 * A client object with the given data.
	 *
	 * @param array $data The client's data.
	 *
	 * @return object The client.
	 */
	private static function client(array $data): object {
		return new class($data) {
			public function __construct(private array $data) {
			}

			public function getObject(): array {
				return $this->data;
			}
		};
	}//end client()

	/**
	 * The client's municipality is copied onto a ticket that names none, read in the client schema.
	 *
	 * @return void
	 */
	public function testCopiesTheClientsMunicipality(): void {
		$host = $this->host(self::client(['municipality' => 'gm-0344']));

		$this->assertSame(['client' => 'c-1', 'municipality' => 'gm-0344'], $host->fill(['client' => 'c-1']));
		[$id, $options] = $host->os->finds[0];
		$this->assertSame('c-1', $id);
		$this->assertSame('4', $options->register);
		$this->assertSame('15', $options->schema);
	}//end testCopiesTheClientsMunicipality()

	/**
	 * A municipality stored as a relation gives its id.
	 *
	 * @return void
	 */
	public function testRelationGivesItsId(): void {
		$this->assertSame('gm-1', $this->host(self::client(['municipality' => ['id' => 'gm-1']]))->fill(['client' => 'c'])['municipality']);
		$this->assertSame('gm-2', $this->host(self::client(['municipality' => ['@self' => ['id' => 'gm-2']]]))->fill(['client' => 'c'])['municipality']);
	}//end testRelationGivesItsId()

	/**
	 * A ticket that names its municipality keeps it, and the client is not read.
	 *
	 * @return void
	 */
	public function testGivenMunicipalityIsKept(): void {
		$host = $this->host(self::client(['municipality' => 'gm-0344']));

		$this->assertSame(['client' => 'c-1', 'municipality' => 'own'], $host->fill(['client' => 'c-1', 'municipality' => 'own']));
		$this->assertSame([], $host->os->finds);
	}//end testGivenMunicipalityIsKept()

	/**
	 * Without a client or a client schema nothing is read or added.
	 *
	 * @return void
	 */
	public function testWithoutClientOrSchemaNothingIsAdded(): void {
		$host = $this->host(self::client(['municipality' => 'gm']));
		$this->assertSame(['client' => '  '], $host->fill(['client' => '  ']));
		$this->assertSame([], $host->os->finds);

		$host = $this->host(self::client(['municipality' => 'gm']), schema: '');
		$this->assertSame(['client' => 'c-1'], $host->fill(['client' => 'c-1']));
		$this->assertSame([], $host->os->finds);
	}//end testWithoutClientOrSchemaNothingIsAdded()

	/**
	 * A client without a municipality, a missing client or an unreadable one adds nothing; the unreadable one is logged.
	 *
	 * @return void
	 */
	public function testNoMunicipalityFoundAddsNothing(): void {
		$this->assertSame(['client' => 'c'], $this->host(self::client(['municipality' => ' ']))->fill(['client' => 'c']));
		$this->assertSame(['client' => 'c'], $this->host(null)->fill(['client' => 'c']));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$this->assertSame(['client' => 'c'], $this->host(new RuntimeException('gone'), logger: $logger)->fill(['client' => 'c']));
	}//end testNoMunicipalityFoundAddsNothing()
}//end class
