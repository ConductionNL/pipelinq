<?php

/**
 * Unit tests for QuoteFromLeadCreatingListener.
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
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-entity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCA\Pipelinq\Listener\QuoteFromLeadCreatingListener;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A quote made on a lead takes the lead's client and contact.
 */
#[CoversClass(\OCA\Pipelinq\Listener\QuoteFromLeadCreatingListener::class)]
class QuoteFromLeadCreatingListenerTest extends TestCase {
	/**
	 * The listener with a salesQuote schema "70" and the given leads.
	 *
	 * @param array<string, array<string, mixed>> $leads Leads by id.
	 *
	 * @return QuoteFromLeadCreatingListener The listener.
	 */
	private function listener(array $leads): QuoteFromLeadCreatingListener {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['salesQuote_schema' => '70'][$key] ?? $default)
		);
		$reader = $this->createMock(originalClassName: MainRegisterReaderInterface::class);
		$reader->method('findAsCaller')->willReturnCallback(
			static function (string $schemaKey, string $id) use ($leads): ?array {
				if ($schemaKey !== 'lead') {
					return null;
				}

				return $leads[$id] ?? null;
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(MainRegisterReaderInterface::class)->willReturn($reader);

		return new QuoteFromLeadCreatingListener(appConfig: $config, container: $container);
	}//end listener()

	/**
	 * A creating event for an object of a schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return ObjectCreatingEvent The event.
	 */
	private function creating(string $schema, array $data): ObjectCreatingEvent {
		$quote = new ObjectEntity();
		$quote->setSchema($schema);
		$quote->setObject($data);
		return new ObjectCreatingEvent($quote);
	}//end creating()

	/**
	 * A quote on a lead gets the lead's client and contact, next to what other listeners set.
	 *
	 * @return void
	 */
	public function testAQuoteOnALeadTakesItsClientAndContact(): void {
		$event = $this->creating(schema: '70', data: ['lead' => 'l-1', 'title' => 'Digitale transformatie']);
		$event->setModifiedData(['number' => 'OFF-2026-0042']);

		$this->listener(leads: ['l-1' => ['client' => 'c-1', 'contact' => 'p-1', 'title' => 'x']])->handle($event);

		$this->assertSame(
			expected: ['number' => 'OFF-2026-0042', 'client' => 'c-1', 'contact' => 'p-1'],
			actual: $event->getModifiedData()
		);
	}//end testAQuoteOnALeadTakesItsClientAndContact()

	/**
	 * A client the quote names is kept; only the missing contact is filled.
	 *
	 * @return void
	 */
	public function testAChosenClientIsKept(): void {
		$event = $this->creating(schema: '70', data: ['lead' => 'l-1', 'client' => 'c-9']);

		$this->listener(leads: ['l-1' => ['client' => 'c-1', 'contact' => 'p-1']])->handle($event);

		$this->assertSame(expected: ['contact' => 'p-1'], actual: $event->getModifiedData());
	}//end testAChosenClientIsKept()

	/**
	 * A lead without a contact gives only its client.
	 *
	 * @return void
	 */
	public function testALeadWithoutAContactGivesItsClient(): void {
		$event = $this->creating(schema: '70', data: ['lead' => 'l-1']);

		$this->listener(leads: ['l-1' => ['client' => 'c-1', 'contact' => null]])->handle($event);

		$this->assertSame(expected: ['client' => 'c-1'], actual: $event->getModifiedData());
	}//end testALeadWithoutAContactGivesItsClient()

	/**
	 * Cases that change nothing.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function untouched(): array {
		return [
			'another schema' => ['71', ['lead' => 'l-1']],
			'no lead' => ['70', ['title' => 'Offerte']],
			'lead not readable' => ['70', ['lead' => 'l-unknown']],
			'both already set' => ['70', ['lead' => 'l-1', 'client' => 'c-9', 'contact' => 'p-9']],
		];
	}//end untouched()

	/**
	 * Other objects, quotes without a lead and filled quotes are left alone.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return void
	 */
	#[DataProvider('untouched')]
	public function testOthersAreLeftAlone(string $schema, array $data): void {
		$event = $this->creating(schema: $schema, data: $data);

		$this->listener(leads: ['l-1' => ['client' => 'c-1', 'contact' => 'p-1']])->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testOthersAreLeftAlone()

	/**
	 * Cases where the lead reader is never built.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function readerNotNeeded(): array {
		return [
			'another schema' => ['71', ['lead' => 'l-1']],
			'no lead' => ['70', ['title' => 'Offerte']],
			'both already set' => ['70', ['lead' => 'l-1', 'client' => 'c-9', 'contact' => 'p-9']],
		];
	}//end readerNotNeeded()

	/**
	 * The lead reader (and OpenRegister's object service behind it) is resolved
	 * only for a quote whose lead must be read, not on every create.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return void
	 */
	#[DataProvider('readerNotNeeded')]
	public function testTheReaderIsResolvedOnlyWhenALeadMustBeRead(string $schema, array $data): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['salesQuote_schema' => '70'][$key] ?? $default)
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');

		(new QuoteFromLeadCreatingListener(appConfig: $config, container: $container))
			->handle($this->creating(schema: $schema, data: $data));
	}//end testTheReaderIsResolvedOnlyWhenALeadMustBeRead()
}//end class
