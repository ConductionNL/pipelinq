<?php

/**
 * Unit tests for QuoteRequestConversion.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Service\Quote\QuoteRequestConversion;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An accepted quote becomes a request.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteRequestConversion::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Quote\QuoteLinesRead::class)]
#[UsesTrait(\OCA\Pipelinq\Util\StoredObjectData::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class QuoteRequestConversionTest extends TestCase {
	/**
	 * An accepted quote is converted, an ordered one again; nothing else.
	 *
	 * @return void
	 */
	public function testOnlyAnAcceptedQuoteIsConverted(): void {
		$this->assertTrue(QuoteRequestConversion::allowed(quote: ['status' => 'accepted']));
		$this->assertTrue(QuoteRequestConversion::allowed(quote: ['status' => 'ordered']));
		foreach (['draft', 'sent', 'rejected', 'expired', ''] as $status) {
			$this->assertFalse(QuoteRequestConversion::allowed(quote: ['status' => $status]), $status);
		}

		$this->assertFalse(QuoteRequestConversion::allowed(quote: []));
	}//end testOnlyAnAcceptedQuoteIsConverted()

	/**
	 * The request a quote was converted to is read from a plain id or an object.
	 *
	 * @return void
	 */
	public function testTheExistingRequestIsFound(): void {
		$this->assertSame('', QuoteRequestConversion::existingRequest(quote: []));
		$this->assertSame('', QuoteRequestConversion::existingRequest(quote: ['request' => null]));
		$this->assertSame('req-1', QuoteRequestConversion::existingRequest(quote: ['request' => ' req-1 ']));
		$this->assertSame('req-2', QuoteRequestConversion::existingRequest(quote: ['request' => ['id' => 'req-2']]));
	}//end testTheExistingRequestIsFound()

	/**
	 * The request carries client, contact, lead and the quote, and its description the title and lines.
	 *
	 * @return void
	 */
	public function testTheRequestCarriesTheQuote(): void {
		$request = QuoteRequestConversion::requestFrom(
			quoteId: 'quote-1',
			quote: [
				'title'    => 'Nieuw kantoor',
				'number'   => 'OFF-2026-0042',
				'client'   => 'client-1',
				'contact'  => ['id' => 'contact-1'],
				'lead'     => 'lead-1',
				'currency' => 'EUR',
				'status'   => 'accepted',
				'subtotal' => 1250,
			],
			lines: [
				['name' => 'Advies', 'quantity' => 10, 'total' => 1000],
				['name' => 'Reiskosten', 'quantity' => 1, 'total' => 250.5],
				['name' => '', 'quantity' => 1, 'total' => 0],
				['name' => '', 'description' => 'Eigen regel', 'quantity' => 3],
			]
		);

		$this->assertSame(
			[
				'title'       => 'Nieuw kantoor (OFF-2026-0042)',
				'description' => "Nieuw kantoor\n- 10 x Advies: EUR 1.000,00\n- 1 x Reiskosten: EUR 250,50\n- 3 x Eigen regel",
				'status'      => 'new',
				'priority'    => 'normal',
				'quote'       => 'quote-1',
				'client'      => 'client-1',
				'contact'     => 'contact-1',
				'lead'        => 'lead-1',
			],
			$request
		);
	}//end testTheRequestCarriesTheQuote()

	/**
	 * A quote without lead, contact or title still makes a request.
	 *
	 * @return void
	 */
	public function testABareQuoteStillMakesARequest(): void {
		$request = QuoteRequestConversion::requestFrom(quoteId: 'quote-2', quote: ['status' => 'accepted'], lines: [['name' => 'Licentie', 'quantity' => 2.5]]);
		$this->assertSame('Quote', $request['title']);
		$this->assertSame('- 2,5 x Licentie', $request['description']);
		$this->assertArrayNotHasKey('lead', $request);
		$this->assertArrayNotHasKey('client', $request);
	}//end testABareQuoteStillMakesARequest()

	/**
	 * The quote is stored back with the request and without its metadata.
	 *
	 * @return void
	 */
	public function testTheQuoteKeepsTheRequest(): void {
		$this->assertSame(
			['title' => 'X', 'status' => 'accepted', 'request' => 'req-9'],
			QuoteRequestConversion::quoteWithRequest(quote: ['title' => 'X', 'status' => 'accepted', '@self' => ['id' => 'q'], 'request' => 'old'], requestId: 'req-9')
		);
	}//end testTheQuoteKeepsTheRequest()

	/**
	 * Convert saves a request ticket from the sorted lines, links the quote to it and makes it an order.
	 *
	 * @return void
	 */
	public function testConvertSavesTheRequestAndLinksTheQuote(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([
			['name' => 'Tweede', 'quantity' => 1, 'sortOrder' => 2],
			['name' => 'Eerste', 'quantity' => 1, 'sortOrder' => 1],
		]);
		$saved = [];
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, $options) use (&$saved) {
				$saved = ['object' => $object, 'uuid' => $options->uuid];
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		$tickets = $this->createMock(TicketService::class);
		$tickets->expects($this->once())->method('save')->with(
			'request',
			$this->callback(static fn (array $p): bool => $p['description'] === "Werk\n- 1 x Eerste\n- 1 x Tweede" && $p['quote'] === 'quote-1')
		)->willReturn(
			new class {
				/**
				 * The stored data.
				 *
				 * @return array<string, mixed> The data.
				 */
				public function getObject(): array {
					return ['title' => 'Werk'];
				}//end getObject()

				/**
				 * The stored id.
				 *
				 * @return string The uuid.
				 */
				public function getUuid(): string {
					return 'req-1';
				}//end getUuid()
			}
		);

		$lifecycle = $this->createMock(TransitionEngine::class);
		$lifecycle->expects($this->once())->method('transition')->with('quote-1', 'toOrder')->willReturn($this->createMock(ObjectEntity::class));

		$service = new QuoteRequestConversion(objects: $objects, tickets: $tickets, appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config()), lifecycle: $lifecycle);
		$made    = $service->convert(quoteId: 'quote-1', quote: ['title' => 'Werk', 'status' => 'accepted']);

		$this->assertSame(['id' => 'req-1', 'title' => 'Werk'], $made);
		$this->assertSame('quote-1', $saved['uuid']);
		$this->assertSame('req-1', $saved['object']['request']);
	}//end testConvertSavesTheRequestAndLinksTheQuote()

	/**
	 * A quote that is already an order gets another request but no second transition.
	 *
	 * @return void
	 */
	public function testAnOrderedQuoteIsNotTransitionedAgain(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willReturn($this->createMock(ObjectEntityInterface::class));
		$tickets = $this->createMock(TicketService::class);
		$tickets->expects($this->once())->method('save')->willReturn(
			new class {
				/**
				 * The stored data.
				 *
				 * @return array<string, mixed> The data.
				 */
				public function getObject(): array {
					return ['id' => 'req-2'];
				}//end getObject()
			}
		);
		$lifecycle = $this->createMock(TransitionEngine::class);
		$lifecycle->expects($this->never())->method('transition');

		$service = new QuoteRequestConversion(objects: $objects, tickets: $tickets, appConfig: $this->config(), registerResolver: new RegisterResolverService(appConfig: $this->config()), lifecycle: $lifecycle);
		$this->assertSame('req-2', $service->convert(quoteId: 'quote-1', quote: ['status' => 'ordered', 'request' => 'req-1'])['id']);
	}//end testAnOrderedQuoteIsNotTransitionedAgain()

	/**
	 * Without the register set up nothing is made.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterRefuses(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$tickets = $this->createMock(TicketService::class);
		$tickets->expects($this->never())->method('save');

		$service = new QuoteRequestConversion(objects: $this->createMock(ObjectServiceInterface::class), tickets: $tickets, appConfig: $config, registerResolver: new RegisterResolverService(appConfig: $config));
		$this->expectException(RuntimeException::class);
		$service->convert(quoteId: 'quote-1', quote: ['status' => 'accepted']);
	}//end testAnUnconfiguredRegisterRefuses()

	/**
	 * An app config with the register and schemas set.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => ['register' => 'r', 'salesQuote_schema' => 'q', 'salesQuoteLine_schema' => 'l'][$key] ?? ''
		);
		return $config;
	}//end config()
}//end class
