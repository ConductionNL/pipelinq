<?php

/**
 * Unit tests for QuoteAcceptedContractListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Listener\QuoteAcceptedContractListener;
use OCA\Pipelinq\Service\Quote\ContractSlaScope;
use OCA\Pipelinq\Service\Quote\QuoteContract;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * A newly accepted quote becomes its contract once.
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteAcceptedContractListener::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteContract::class)]
#[UsesTrait(\OCA\Pipelinq\Util\StoredReference::class)]
final class QuoteAcceptedContractListenerTest extends TestCase {

	/**
	 * An object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('q-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Run the listener on one update and return how often make() was called.
	 *
	 * @param array<string, mixed> $new    The quote as saved.
	 * @param array<string, mixed> $old    The quote as it was.
	 * @param string               $schema The schema id.
	 * @param bool                 $fails  Whether make() throws.
	 *
	 * @return int The number of make() calls.
	 */
	private function accept(array $new, array $old, string $schema = 's-quote', bool $fails = false): int {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['salesQuote_schema' => 's-quote'][$key] ?? $default
		);
		$calls     = 0;
		$contracts = $this->getMockBuilder(QuoteContract::class)->disableOriginalConstructor()->onlyMethods(['make'])->getMock();
		$contracts->method('make')->willReturnCallback(
			static function (string $quoteId) use (&$calls, $fails): string {
				$calls++;
				if ($fails === true) {
					throw new RuntimeException('down');
				}

				return 'c-'.$quoteId;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($fails === true ? $this->once() : $this->never())->method('warning');

		$scoped = [];
		$sla    = $this->createMock(ContractSlaScope::class);
		$sla->method('activate')->willReturnCallback(
			static function (array $quote, string $contractId) use (&$scoped): bool {
				$scoped[] = $contractId;
				return true;
			}
		);

		(new QuoteAcceptedContractListener($config, $contracts, $sla, $logger))->handle(
			new ObjectUpdatedEvent($this->entity($schema, $new), $this->entity($schema, $old))
		);

		// The SLA is scoped only to a contract that was made.
		$this->assertSame(($fails === true || $calls === 0) ? [] : ['c-q-1'], $scoped);
		return $calls;
	}//end run()

	/**
	 * Sent to accepted makes the contract.
	 *
	 * @return void
	 */
	public function testAcceptingMakesTheContract(): void {
		$this->assertSame(1, $this->accept(['status' => 'accepted'], ['status' => 'sent']));
	}//end testAcceptingMakesTheContract()

	/**
	 * Nothing is made when the quote was accepted already, has a contract, is not accepted, or is another schema.
	 *
	 * @return void
	 */
	public function testNothingElseMakesAContract(): void {
		$this->assertSame(0, $this->accept(['status' => 'accepted'], ['status' => 'accepted']));
		$this->assertSame(0, $this->accept(['status' => 'accepted', 'contract' => 'c-9'], ['status' => 'sent']));
		$this->assertSame(0, $this->accept(['status' => 'rejected'], ['status' => 'sent']));
		$this->assertSame(0, $this->accept(['status' => 'accepted'], ['status' => 'sent'], 's-lead'));
	}//end testNothingElseMakesAContract()

	/**
	 * A failing save is logged, not thrown into the user's accept.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLogged(): void {
		$this->assertSame(1, $this->accept(['status' => 'accepted'], ['status' => 'sent'], 's-quote', true));
	}//end testAFailingSaveIsLogged()
}//end class
