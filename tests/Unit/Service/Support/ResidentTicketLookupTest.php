<?php

/**
 * Unit tests for the ResidentTicketLookup trait.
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
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\Support\ResidentTicketLookup;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The trait reads a ticket as the caller, in the ticket register and schema, and answers null
 * for an empty id or a read OpenRegister refuses.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
final class ResidentTicketLookupTest extends TestCase {

	/**
	 * A host class using the trait, with a recording object service.
	 *
	 * @param mixed           $answer What the object service returns.
	 * @param RuntimeException|null $throw What the object service throws, if anything.
	 *
	 * @return object The host, with `lookup()` and the recorded `$os->calls`.
	 */
	private function host(mixed $answer, ?RuntimeException $throw=null): object {
		$tickets = $this->createMock(TicketServiceInterface::class);
		$tickets->method('getRegisterId')->willReturn('7');
		$tickets->method('getSchemaId')->willReturn('12');

		$os = new class($answer, $throw) {
			/** @var array<int, array{0: string, 1: ObjectFindOptions}> */
			public array $calls = [];

			public function __construct(private mixed $answer, private ?RuntimeException $throw) {
			}

			public function find(string $id, ObjectFindOptions $options): mixed {
				$this->calls[] = [$id, $options];
				if ($this->throw !== null) {
					throw $this->throw;
				}

				return $this->answer;
			}
		};

		return new class($tickets, $os) {
			use ResidentTicketLookup;

			public function __construct(public TicketServiceInterface $tickets, public object $os) {
			}

			private function objectService(): object {
				return $this->os;
			}

			public function lookup(string $id): mixed {
				return $this->findTicket($id);
			}
		};
	}//end host()

	/**
	 * A readable ticket comes back as OpenRegister returns it, read in the ticket register and schema.
	 *
	 * @return void
	 */
	public function testReturnsTheTicketReadInTheTicketRegisterAndSchema(): void {
		$ticket = (object) ['id' => 'abc'];
		$host   = $this->host(answer: $ticket);

		$this->assertSame($ticket, $host->lookup('abc'));
		$this->assertCount(1, $host->os->calls);
		[$id, $options] = $host->os->calls[0];
		$this->assertSame('abc', $id);
		$this->assertSame('7', $options->register);
		$this->assertSame('12', $options->schema);
	}//end testReturnsTheTicketReadInTheTicketRegisterAndSchema()

	/**
	 * An empty id answers null without asking OpenRegister.
	 *
	 * @return void
	 */
	public function testEmptyIdReadsNothing(): void {
		$host = $this->host(answer: (object) ['id' => 'x']);

		$this->assertNull($host->lookup(''));
		$this->assertSame([], $host->os->calls);
	}//end testEmptyIdReadsNothing()

	/**
	 * A read OpenRegister refuses (absent, or not readable for the caller) answers null.
	 *
	 * @return void
	 */
	public function testRefusedReadAnswersNull(): void {
		$host = $this->host(answer: (object) ['id' => 'x'], throw: new RuntimeException('not readable'));

		$this->assertNull($host->lookup('abc'));
		$this->assertCount(1, $host->os->calls);
	}//end testRefusedReadAnswersNull()
}//end class
