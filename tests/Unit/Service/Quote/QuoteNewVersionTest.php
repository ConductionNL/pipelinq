<?php

/**
 * Unit tests for QuoteNewVersion.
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
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Quote\QuoteNewVersion;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The next version of a quote.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteNewVersion::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class QuoteNewVersionTest extends TestCase {
	/**
	 * A draft is edited, every other status can be versioned.
	 *
	 * @return void
	 */
	public function testOnlyANonDraftQuoteIsVersioned(): void {
		$this->assertFalse(QuoteNewVersion::allowed(quote: ['status' => 'draft']));
		$this->assertFalse(QuoteNewVersion::allowed(quote: []));
		foreach (['sent', 'accepted', 'rejected', 'expired', 'ordered'] as $status) {
			$this->assertTrue(QuoteNewVersion::allowed(quote: ['status' => $status]), $status);
		}
	}//end testOnlyANonDraftQuoteIsVersioned()

	/**
	 * The new version keeps lead, client, contact and terms, is a draft one version up, and drops dates, number and totals.
	 *
	 * @return void
	 */
	public function testTheNewVersionIsADraftOneVersionUp(): void {
		$next = QuoteNewVersion::versionFrom(quote: [
			'lead'       => 'lead-1',
			'client'     => 'client-1',
			'contact'    => 'contact-1',
			'title'      => 'Implementatie',
			'vatRate'    => 21,
			'version'    => 2,
			'status'     => 'rejected',
			'number'     => 'OFF-2026-0042',
			'sentAt'     => '2026-12-01',
			'acceptedAt' => '2026-12-02',
			'subtotal'   => 100,
			'notes'      => '',
		]);
		$this->assertSame(['lead' => 'lead-1', 'client' => 'client-1', 'contact' => 'contact-1', 'title' => 'Implementatie', 'vatRate' => 21, 'version' => 3, 'status' => 'draft'], $next);
	}//end testTheNewVersionIsADraftOneVersionUp()

	/**
	 * A quote without a usable version counts as version 1.
	 *
	 * @return void
	 */
	public function testAMissingVersionCountsAsOne(): void {
		$this->assertSame(2, QuoteNewVersion::versionFrom(quote: [])['version']);
		$this->assertSame(2, QuoteNewVersion::versionFrom(quote: ['version' => 'x'])['version']);
	}//end testAMissingVersionCountsAsOne()

	/**
	 * A copied line keeps what it sells and points at the new quote.
	 *
	 * @return void
	 */
	public function testALineCopyPointsAtTheNewQuote(): void {
		$copy = QuoteNewVersion::lineCopy(line: ['id' => 'line-1', 'quote' => 'old', 'kind' => 'own', 'description' => 'Uren', 'quantity' => 2, 'unitPrice' => 50, 'sortOrder' => 1, '@self' => []], quoteId: 'new');
		$this->assertSame(['kind' => 'own', 'description' => 'Uren', 'quantity' => 2, 'unitPrice' => 50, 'sortOrder' => 1, 'quote' => 'new'], $copy);
	}//end testALineCopyPointsAtTheNewQuote()

	/**
	 * Create saves the new quote first, then each line in order, onto the new id.
	 *
	 * @return void
	 */
	public function testCreateSavesTheQuoteThenItsLines(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnMap([
			['pipelinq', 'register', '', false, 'reg'],
			['pipelinq', 'salesQuote_schema', '', false, 'sq'],
			['pipelinq', 'salesQuoteLine_schema', '', false, 'sql'],
		]);
		$saved = $this->createMock(ObjectEntityInterface::class);
		$saved->method('getObject')->willReturn(['number' => 'OFF-2026-0043', 'version' => 3]);
		$saved->method('getUuid')->willReturn('new-id');

		$objects = $this->createMock(ObjectServiceInterface::class);
		$asked = [];
		$objects->method('findAll')->willReturnCallback(function (array $config) use (&$asked): array {
			$asked = $config;
			return [
				['id' => 'c', 'quote' => 'old', 'description' => 'Third', 'sortOrder' => 3],
				['id' => 'b', 'quote' => 'old', 'description' => 'Second', 'sortOrder' => 2],
				['id' => 'a', 'quote' => 'old', 'description' => 'First', 'sortOrder' => 1],
			];
		});
		$calls = [];
		$objects->method('saveObject')->willReturnCallback(function (array $object, $options) use (&$calls, $saved) {
			$calls[] = $object;
			return $saved;
		});

		$made = (new QuoteNewVersion(objects: $objects, appConfig: $config, registerResolver: new RegisterResolverService(appConfig: $config)))->create(quoteId: 'old', quote: ['lead' => 'l', 'version' => 2, 'status' => 'rejected']);

		$this->assertSame(['id' => 'new-id', 'number' => 'OFF-2026-0043', 'version' => 3, 'lines' => 3], $made);
		$this->assertSame(['lead' => 'l', 'version' => 3, 'status' => 'draft'], $calls[0]);
		$this->assertSame(['description' => 'First', 'sortOrder' => 1, 'quote' => 'new-id'], $calls[1]);
		$this->assertSame(['description' => 'Second', 'sortOrder' => 2, 'quote' => 'new-id'], $calls[2]);
		$this->assertSame(['description' => 'Third', 'sortOrder' => 3, 'quote' => 'new-id'], $calls[3]);
		$this->assertSame(['register' => 'reg', 'schema' => 'sql', 'quote' => 'old'], $asked['filters']);
	}//end testCreateSavesTheQuoteThenItsLines()

	/**
	 * Without the register set up nothing is saved.
	 *
	 * @return void
	 */
	public function testCreateRefusesWithoutTheRegister(): void {
		$config  = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$this->expectException(RuntimeException::class);
		(new QuoteNewVersion(objects: $objects, appConfig: $config, registerResolver: new RegisterResolverService(appConfig: $config)))->create(quoteId: 'old', quote: ['status' => 'sent']);
	}//end testCreateRefusesWithoutTheRegister()
}//end class
