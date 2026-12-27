<?php

/**
 * Unit tests for the TicketTransitions trait.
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

use OCA\Pipelinq\Mcp\McpAnswer;
use OCA\Pipelinq\Mcp\McpRecordUpdate;
use OCA\Pipelinq\Service\Support\TicketTransitions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The ticket MCP tools run a declared lifecycle transition on a ticket, or say transitions are
 * not available when the instance has none.
 *
 * @spec openspec/specs/crm-mcp-tool-surface/spec.md#requirement-lifecycle-transitions-are-curated-tools-one-per-action
 */
final class TicketTransitionsTest extends TestCase {

	/**
	 * A host using the trait.
	 *
	 * @param object|null $transitions The transition runner, or null when the instance has none.
	 *
	 * @return object The host, with `move()` and `updates()`.
	 */
	private function host(?object $transitions): object {
		return new class(new McpAnswer($this->createMock(LoggerInterface::class)), $transitions) {
			use TicketTransitions;

			public function __construct(public McpAnswer $mcp, public ?object $transitions) {
			}

			public function move(string $id, string $action): array {
				return $this->transition($id, $action);
			}

			public function updates(): McpRecordUpdate {
				return $this->records();
			}
		};
	}//end host()

	/**
	 * A transition runs on the ticket with the action asked for, and its answer comes back.
	 *
	 * @return void
	 */
	public function testRunsTheTransitionOnTheTicket(): void {
		$runner = new class {
			/** @var array<int, array<string, string>> */
			public array $runs = [];

			public function run(string $objectId, string $action, string $subject): array {
				$this->runs[] = ['objectId' => $objectId, 'action' => $action, 'subject' => $subject];
				return ['status' => 'resolved'];
			}
		};

		$answer = $this->host(transitions: $runner)->move('t-1', 'resolve');

		$this->assertSame(['status' => 'resolved'], $answer);
		$this->assertSame([['objectId' => 't-1', 'action' => 'resolve', 'subject' => 'ticket']], $runner->runs);
	}//end testRunsTheTransitionOnTheTicket()

	/**
	 * Without a transition runner the tool answers a not-configured error.
	 *
	 * @return void
	 */
	public function testWithoutTransitionsAnswersNotConfigured(): void {
		$answer = $this->host(transitions: null)->move('t-1', 'resolve');

		$this->assertSame('not_configured', $answer['error']['code']);
		$this->assertStringContainsString('not available', $answer['error']['message']);
	}//end testWithoutTransitionsAnswersNotConfigured()

	/**
	 * The record updater is built over the host's answer shaper.
	 *
	 * @return void
	 */
	public function testRecordsIsAnUpdaterEachTime(): void {
		$host = $this->host(transitions: null);

		$this->assertInstanceOf(McpRecordUpdate::class, $host->updates());
		$this->assertNotSame($host->updates(), $host->updates());
	}//end testRecordsIsAnUpdaterEachTime()
}//end class
