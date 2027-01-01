<?php

/**
 * A new message on a ticket reaches the export job's archive destination.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-a-new-message-reaches-the-archive
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Export;

use OCA\Pipelinq\Service\Export\ExportDataService;
use OCA\Pipelinq\Service\Export\ExportDestinationService;
use OCA\Pipelinq\Service\Export\ExportExecutionService;
use OCA\Pipelinq\Service\Export\ExportJobService;
use OCA\Pipelinq\Service\Export\ExportOwnerSession;
use OCA\Pipelinq\Service\Export\ExportRunService;
use OCA\Pipelinq\Service\Export\ExportUploadService;
use OCA\Pipelinq\Service\Export\SchemaEvolutionService;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An export job over the ticket and contact moment schemas, run after a ticket
 * got a new message, uploads that ticket with all its messages to the archive
 * and records the number of records it copied on the run.
 *
 * @spec openspec/specs/bi-export-and-data-warehouse-sink/spec.md#scenario-a-new-message-reaches-the-archive
 */
class ExportNewMessageArchiveScenarioTest extends TestCase {

	/**
	 * The files handed to the destination.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $uploaded = [];

	/**
	 * The outcome the run was completed with.
	 *
	 * @var array<string, mixed>
	 */
	private array $outcome = [];

	/**
	 * The slugs extracted, with the watermark each extraction started from.
	 *
	 * @var array<int, array{0: string, 1: ?string}>
	 */
	private array $extracted = [];

	/**
	 * The archive holds the ticket with both its messages, and the run records
	 * the three records it copied.
	 *
	 * @return void
	 */
	public function testANewMessageReachesTheArchive(): void {
		$ticket = [
			'id' => 'ticket-1',
			'title' => 'Parkeervergunning',
			'updated' => '2027-01-01T10:05:00+00:00',
			'messages' => [
				['body' => 'Mijn vergunning is verlopen.', 'sent' => '2026-12-31T09:00:00+00:00'],
				['body' => 'Wij verlengen hem vandaag.', 'sent' => '2027-01-01T10:05:00+00:00'],
			],
		];
		$moments = [
			['id' => 'moment-1', 'ticket' => 'ticket-1', 'channel' => 'telefoon'],
			['id' => 'moment-2', 'ticket' => 'ticket-1', 'channel' => 'e-mail'],
		];

		$service = $this->service(files: [
			'ticket' => ['name' => 'ticket.jsonl', 'rows' => 1, 'content' => [$ticket], 'watermark_to' => '2027-01-01T10:05:00+00:00', 'column_definitions' => []],
			'contactmoment' => ['name' => 'contactmoment.jsonl', 'rows' => 2, 'content' => $moments, 'watermark_to' => '2026-12-31T09:00:00+00:00', 'column_definitions' => []],
		]);

		$service->executeRun(['id' => 'run-2', 'jobId' => 'job-1', 'watermarkFrom' => '2026-12-31T12:00:00+00:00']);

		// Both sources are read from the previous run's watermark, so the ticket that changed is included.
		self::assertSame(
			[['ticket', '2026-12-31T12:00:00+00:00'], ['contactmoment', '2026-12-31T12:00:00+00:00']],
			$this->extracted
		);

		// The destination receives the ticket with every one of its messages.
		$archivedTicket = $this->uploaded[0]['content'][0];
		self::assertSame('ticket-1', $archivedTicket['id']);
		self::assertSame(
			['Mijn vergunning is verlopen.', 'Wij verlengen hem vandaag.'],
			array_column($archivedTicket['messages'], 'body')
		);
		self::assertSame($moments, $this->uploaded[1]['content']);

		// The run is recorded with the number of records copied and the newest watermark.
		self::assertSame('succeeded', $this->outcome['status']);
		self::assertSame(3, $this->outcome['rowCount']);
		self::assertSame(2, $this->outcome['fileCount']);
		self::assertSame('2027-01-01T10:05:00+00:00', $this->outcome['watermarkTo']);
	}//end testANewMessageReachesTheArchive()

	/**
	 * The execution service over fakes that hand out these extracted files.
	 *
	 * @param array<string, array<string, mixed>> $files The file per source schema.
	 *
	 * @return ExportExecutionService
	 */
	private function service(array $files): ExportExecutionService {
		$jobs = $this->createMock(ExportJobService::class);
		$jobs->method('getJob')->willReturn([
			'destinationId' => 'archive-1',
			'sourceSchemas' => ['ticket', 'contactmoment'],
			'mode' => 'incremental',
			'incrementalWatermarkColumn' => 'updated',
		]);
		$jobs->method('recordRun')->willReturn([]);

		$runs = $this->createMock(ExportRunService::class);
		$runs->method('markRunning')->willReturn([]);
		$runs->method('findPreviousSnapshot')->willReturn(null);
		$runs->method('createSnapshot')->willReturn([]);
		$runs->method('completeRun')->willReturnCallback(function (string $runId, array $outcome): array {
			$this->outcome = $outcome;
			return ['id' => $runId] + $outcome;
		});

		$data = $this->createMock(ExportDataService::class);
		$data->method('extractSchema')->willReturnCallback(
			function (array $job, string $slug, ?string $from = null) use ($files): array {
				$this->extracted[] = [$slug, $from];
				return $files[$slug];
			}
		);

		$uploads = $this->createMock(ExportUploadService::class);
		$uploads->method('uploadFiles')->willReturnCallback(function (array $destination, array $sent): array {
			$this->uploaded = $sent;
			return ['status' => 'all_succeeded', 'byte_count' => 512, 'file_count' => count($sent), 'manifest' => [], 'destination_ack' => 'stored', 'error_message' => null];
		});

		$destinations = $this->createMock(ExportDestinationService::class);
		$destinations->method('getDestination')->willReturn(['type' => 's3', 'name' => 'Archief']);

		$owner = $this->createMock(ExportOwnerSession::class);
		$owner->method('runAs')->willReturnCallback(fn (array $job, callable $operation): mixed => $operation());

		$evolution = $this->createMock(SchemaEvolutionService::class);
		$evolution->method('compareToSnapshot')->willReturn([]);

		$cache = $this->createMock(IMemcache::class);
		$cache->method('add')->willReturn(true);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		return new ExportExecutionService(
			jobs: $jobs,
			runs: $runs,
			data: $data,
			uploads: $uploads,
			destinations: $destinations,
			owner: $owner,
			evolution: $evolution,
			cacheFactory: $factory,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()
}//end class
