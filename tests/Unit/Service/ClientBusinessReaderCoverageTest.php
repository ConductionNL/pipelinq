<?php

/**
 * Coverage tests for ClientBusinessReader: the refusals reading the client,
 * failing row reads, and the contract and invoice sentence branches.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\Pipelinq\Service\ClientBusinessReader;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Coverage tests for ClientBusinessReader.
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientBusinessReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\SerialisedCast::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ClientBusinessReaderCoverageTest extends TestCase {

	/**
	 * Build the reader.
	 *
	 * @param object               $store    The object store returned by the container.
	 * @param array<string,string> $keys     App config values.
	 * @param LoggerInterface|null $logger   The logger.
	 *
	 * @return ClientBusinessReader
	 */
	private function reader(object $store, array $keys = ['register' => 'pipelinq', 'client_schema' => 'client'], ?LoggerInterface $logger = null): ClientBusinessReader {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $keys[$key] ?? $default
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$invoices = $this->createMock(ShillinqInvoiceReader::class);
		$invoices->method('withCallerRights')->willReturnSelf();
		$invoices->method('isAvailable')->willReturn(true);
		$invoices->method('callerMayRead')->willReturn(true);
		$invoices->method('invoicesFor')->willReturn([]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []): string => vsprintf($text, $params));
		$l10n->method('n')->willReturnCallback(
			fn (string $one, string $many, int $count, array $params = []): string => vsprintf(str_replace('%n', (string)$count, ($count === 1 ? $one : $many)), $params)
		);
		$l10n->method('l')->willReturn('1 Jan 2027');
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnArgument(0);

		return new ClientBusinessReader($config, $container, $invoices, $l10n, $urls, $logger ?? $this->createMock(LoggerInterface::class), new RegisterResolverService($config));
	}//end reader()

	/**
	 * A store whose find() yields the given result or throws it.
	 *
	 * @param mixed                $found The client, or a Throwable to throw.
	 * @param array<int,mixed>|\Throwable $rows  The rows, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function store(mixed $found, array|\Throwable $rows = []): object {
		return new class ($found, $rows) {
			/**
			 * The fake store.
			 *
			 * @param mixed $found The find result.
			 * @param mixed $rows  The findAll result.
			 */
			public function __construct(private mixed $found, private mixed $rows) {
			}

			/**
			 * Find the client.
			 *
			 * @param mixed ...$args Unused.
			 *
			 * @return mixed
			 */
			public function find(mixed ...$args): mixed {
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}

			/**
			 * Rows, filtered on the schema.
			 *
			 * @param array<string,mixed> $config  The query.
			 * @param mixed               ...$args Unused.
			 *
			 * @return array<int,mixed>
			 */
			public function findAll(array $config = [], mixed ...$args): array {
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}

				return $this->rows[$config['filters']['schema']] ?? [];
			}
		};
	}//end store()

	/**
	 * Missing client id or config refuses with 400.
	 *
	 * @return void
	 */
	public function testMissingClientIs400(): void {
		$this->assertSame(['status' => 400, 'message' => 'Missing client'], $this->reader($this->store([]))->businessOf(''));
		$this->assertSame(400, $this->reader($this->store([]), ['register' => 'pipelinq'])->businessOf('c1')['status']);
	}//end testMissingClientIs400()

	/**
	 * Not authorised reading the client is 403.
	 *
	 * @return void
	 */
	public function testForbiddenIs403(): void {
		$answer = $this->reader($this->store(new NotAuthorizedException('no')))->businessOf('c1');
		$this->assertSame(['status' => 403, 'message' => 'Forbidden'], $answer);
	}//end testForbiddenIs403()

	/**
	 * A failing read is logged and is 404.
	 *
	 * @return void
	 */
	public function testFailingReadIs404(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ClientBusinessReader: reading the client failed', ['clientId' => 'c1', 'exception' => 'gone']);
		$answer = $this->reader($this->store(new RuntimeException('gone')), logger: $logger)->businessOf('c1');
		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $answer);
	}//end testFailingReadIs404()

	/**
	 * A missing client is 404.
	 *
	 * @return void
	 */
	public function testMissingClientObjectIs404(): void {
		$this->assertSame(['status' => 404, 'message' => 'Client not found'], $this->reader($this->store(null))->businessOf('c1'));
	}//end testMissingClientObjectIs404()

	/**
	 * Failing row reads are logged and read as empty; an organisation without invoices says so.
	 *
	 * @return void
	 */
	public function testFailingRowsReadAsEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(3))->method('info')->with('ClientBusinessReader: no rows', $this->anything());
		$answer = $this->reader($this->store(['type' => 'organization', 'shillinqOrganisationRef' => 'd'], new RuntimeException('x')), logger: $logger)
			->businessOf('c1');

		$this->assertSame(200, $answer['status']);
		$this->assertSame('', $answer['leadsLine']);
		$this->assertSame('', $answer['contractsLine']);
		$this->assertSame('No projects.', $answer['projectsLine']);
		$this->assertSame('No invoices for this organisation.', $answer['invoicesLine']);
	}//end testFailingRowsReadAsEmpty()

	/**
	 * Non-running contracts are skipped; one without an end date reads as its title.
	 *
	 * @return void
	 */
	public function testContractsWithoutEndDate(): void {
		$rows = [
			'salesContract' => [
				['status' => 'draft', 'title' => 'concept'],
				['status' => 'active', 'title' => 'Doorlopend'],
				['status' => 'expiring', 'title' => 'Zaal', 'endDate' => '2027-01-01'],
			],
		];
		$answer = $this->reader($this->store(['type' => 'person'], $rows))->businessOf('c1');

		$this->assertSame('Doorlopend. Zaal, ends 1 Jan 2027', $answer['contractsLine']);
	}//end testContractsWithoutEndDate()
}//end class
