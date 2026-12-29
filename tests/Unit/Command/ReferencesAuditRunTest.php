<?php

/**
 * Unit tests for ReferencesAuditRun.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Command;

use OCA\Pipelinq\Command\ReferencesAuditRun;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A sales contract's contract reference is classified against shillinq's contracts and backfilled when one matches.
 */
class ReferencesAuditRunTest extends TestCase {

	/**
	 * A fake object service: owner rows to read, patches recorded, optional failures.
	 *
	 * @param array<int, mixed>|null $owners    Owner rows, or null when shillinq cannot be read.
	 * @param bool                   $failWrite Whether a patch throws.
	 *
	 * @return object
	 */
	private function objects(?array $owners, bool $failWrite = false): object {
		return new class($owners, $failWrite) {
			/** @var array<int, object> */
			public array $patches = [];

			/** @var array<int, array<string, int>> */
			public array $reads = [];

			private string $register = '';

			/**
			 * @param array<int, mixed>|null $owners    The owner rows.
			 * @param bool                   $failWrite Whether a patch throws.
			 */
			public function __construct(private ?array $owners, private bool $failWrite) {
			}

			public function setRegister(string $register): self {
				$this->register = $register;
				return $this;
			}

			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @param array<string, int> $config The paging config.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				$this->reads[] = $config;
				if ($this->owners === null) {
					throw new RuntimeException('app not installed');
				}

				return array_slice($this->owners, $config['offset'], $config['limit']);
			}

			public function patchObject(object $patch, bool $_rbac = true, bool $_multitenancy = true): void {
				if ($this->failWrite === true) {
					throw new RuntimeException('locked');
				}

				$this->patches[] = $patch;
			}
		};
	}

	/**
	 * The shillinq contracts every test reads, keyed by contract number; C-2 has two owners.
	 *
	 * @return array<int, mixed>
	 */
	private static function owners(): array {
		return [
			['id' => 'own-1', 'contractNumber' => 'C-1'],
			['id' => 'own-2a', 'contractNumber' => 'C-2'],
			['id' => 'own-2b', 'contractNumber' => 'C-2'],
			['id' => 'own-x', 'contractNumber' => ' '],
		];
	}

	/**
	 * Each satellite row gets one outcome, and only the dangling and ambiguous ones are printed.
	 *
	 * @return void
	 */
	public function testEachRowIsClassifiedAgainstTheOwners(): void {
		$output = new BufferedOutput();
		$objects = $this->objects(self::owners());
		$run = new ReferencesAuditRun($objects, $output);
		$run->indexOwners();

		$counts = $run->audit(
			[
				['id' => 's-set', 'contract' => 'own-1'],
				['id' => 's-dangling', 'contract' => 'own-gone'],
				['id' => 's-fill', 'contractNumber' => 'C-1'],
				['id' => 's-amb', 'contractNumber' => 'C-2'],
				['id' => 's-none', 'contractNumber' => 'C-9'],
				['id' => 's-blank'],
				'not a row',
			],
			false
		);

		$this->assertSame(['set' => 1, 'dangling' => 1, 'backfillable' => 1, 'ambiguous' => 1, 'unmatched' => 2, 'written' => 0], $counts);
		$this->assertSame([], $objects->patches);
		$text = $output->fetch();
		$this->assertStringContainsString('s-dangling -> own-gone', $text);
		$this->assertStringContainsString('s-amb contractNumber=C-2 matches 2 owners', $text);
		$this->assertStringNotContainsString('s-fill', $text);
	}

	/**
	 * With write on, an unambiguous match is patched onto the sales contract; a failing patch is reported and not counted.
	 *
	 * @return void
	 */
	public function testWriteBackfillsTheOneMatchingOwner(): void {
		$objects = $this->objects(self::owners());
		$run = new ReferencesAuditRun($objects, new BufferedOutput());
		$run->indexOwners();

		$counts = $run->audit([['id' => 's-fill', 'contractNumber' => 'C-1'], ['id' => 's-amb', 'contractNumber' => 'C-2']], true);

		$this->assertSame(1, $counts['written']);
		$this->assertCount(1, $objects->patches);
		$this->assertSame('s-fill', $objects->patches[0]->objectId);
		$this->assertSame(['contract' => 'own-1'], $objects->patches[0]->data);
		$this->assertSame('salesContract', $objects->patches[0]->target->schema);

		$failing = $this->objects(self::owners(), true);
		$output = new BufferedOutput();
		$failRun = new ReferencesAuditRun($failing, $output);
		$failRun->indexOwners();
		$this->assertSame(0, $failRun->audit([['id' => 's-fill', 'contractNumber' => 'C-1']], true)['written']);
		$this->assertStringContainsString('write failed', $output->fetch());
	}

	/**
	 * When shillinq cannot be read, a reference counts as set, never as dangling, and the reason is printed.
	 *
	 * @return void
	 */
	public function testAnUnreadableOwnerRegisterReportsPresenceOnly(): void {
		$output = new BufferedOutput();
		$run = new ReferencesAuditRun($this->objects(null), $output);
		$run->indexOwners();

		$counts = $run->audit([['id' => 's-1', 'contract' => 'own-1'], ['id' => 's-2', 'contractNumber' => 'C-1']], true);

		$this->assertSame(1, $counts['set']);
		$this->assertSame(0, $counts['dangling']);
		$this->assertSame(1, $counts['unmatched']);
		$this->assertStringContainsString('shillinq is not readable (app not installed)', $output->fetch());
	}

	/**
	 * readAll pages in batches of 200 until a short page.
	 *
	 * @return void
	 */
	public function testReadAllPagesUntilAShortPage(): void {
		$rows = array_map(static fn (int $i): array => ['id' => 'o-'.$i], range(1, 450));
		$objects = $this->objects($rows);

		$read = (new ReferencesAuditRun($objects, new BufferedOutput()))->readAll('shillinq', 'Contract');

		$this->assertCount(450, $read);
		$this->assertSame([0, 200, 400], array_column($objects->reads, 'offset'));
	}

	/**
	 * The report prints the counts and asks for a write run when matches wait.
	 *
	 * @return void
	 */
	public function testTheReportPrintsTheCountsAndTheWriteHint(): void {
		$output = new BufferedOutput();
		$run = new ReferencesAuditRun($this->objects([]), $output);

		$run->report(['set' => 3, 'dangling' => 1, 'backfillable' => 2, 'ambiguous' => 0, 'unmatched' => 4, 'written' => 0], false);

		$text = $output->fetch();
		$this->assertStringContainsString('salesContract.contract -> shillinq.Contract via contractNumber: 3 set, 1 dangling, 2 backfillable, 0 ambiguous, 4 unmatched, 0 written', $text);
		$this->assertStringContainsString('fill in the 2 unambiguous match(es)', $text);
	}
}
