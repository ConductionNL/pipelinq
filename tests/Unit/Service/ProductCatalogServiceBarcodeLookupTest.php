<?php

/**
 * ProductCatalogService::lookupByBarcode(): the input checks, the configuration, and the product fetch.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pos-barcode-scan/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ProductCatalogService;
use OCA\Pipelinq\Tests\Unit\Support\SourceL10n;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * The barcode lookup end to end, against a mocked object service.
 */
#[CoversClass(\OCA\Pipelinq\Service\ProductCatalogService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ProductCatalogServiceBarcodeLookupTest extends TestCase {

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => 'reg-1', 'product_schema' => 'sch-2'];

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return ProductCatalogService
	 */
	private function service(): ProductCatalogService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default)
		);

		return new ProductCatalogService(
			appConfig: $appConfig,
			logger: $this->logger,
			objectService: $this->objects,
			l10n: SourceL10n::for(test: $this),
		);
	}//end service()

	/**
	 * The products of the configured register and schema are searched; a variant match is resolved.
	 *
	 * @return void
	 */
	public function testFindsTheProductOfAVariantBarcode(): void {
		$this->objects->expects(self::once())
			->method('findAll')
			->with(['filters' => ['register' => 'reg-1', 'schema' => 'sch-2']])
			->willReturn(
				[
					['name' => 'Shampoo', 'barcode' => '111'],
					['name' => 'Gel', 'variants' => [['sku' => 'GEL-S', 'barcode' => '222', 'status' => 'active']]],
				]
			);

		$product = $this->service()->lookupByBarcode(barcode: '  222 ');

		self::assertSame('Gel', $product['name']);
		self::assertSame('GEL-S', $product['matchedVariantSku']);
		self::assertSame(0, $product['matchedVariantIndex']);
	}//end testFindsTheProductOfAVariantBarcode()

	/**
	 * Only the whole barcode matches: surrounding spaces are trimmed, but a
	 * prefix or a longer code finds nothing.
	 *
	 * @spec openspec/specs/pos-barcode-scan/spec.md#scenario-lookup-is-exact-match-for-barcode-strings
	 *
	 * @return void
	 */
	public function testOnlyTheWholeBarcodeMatches(): void {
		$this->objects->method('findAll')->willReturn([['name' => 'Shampoo Keratine', 'barcode' => '8710919041022']]);

		$service = $this->service();
		self::assertSame('Shampoo Keratine', $service->lookupByBarcode(barcode: ' 8710919041022 ')['name']);
		self::assertNull($service->lookupByBarcode(barcode: '871091904102'));
		self::assertNull($service->lookupByBarcode(barcode: '87109190410229'));
	}//end testOnlyTheWholeBarcodeMatches()

	/**
	 * No match, or no listing at all, is null.
	 *
	 * @return void
	 */
	public function testUnknownBarcodeIsNull(): void {
		$this->objects->method('findAll')->willReturnOnConsecutiveCalls([['name' => 'Shampoo', 'barcode' => '111']], null);

		$service = $this->service();
		self::assertNull($service->lookupByBarcode(barcode: '999'));
		self::assertNull($service->lookupByBarcode(barcode: '111'));
	}//end testUnknownBarcodeIsNull()

	/**
	 * A failing listing is logged and matches nothing.
	 *
	 * @return void
	 */
	public function testFailingFetchIsLoggedAndNull(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects(self::once())
			->method('warning')
			->with('Pipelinq: failed to fetch products for barcode lookup', ['exception' => 'db down']);

		self::assertNull($this->service()->lookupByBarcode(barcode: '111'));
	}//end testFailingFetchIsLoggedAndNull()

	/**
	 * An empty barcode is refused before anything is read.
	 *
	 * @return void
	 */
	public function testEmptyBarcodeIsRefused(): void {
		$this->objects->expects(self::never())->method('findAll');
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Enter a barcode.');
		$this->service()->lookupByBarcode(barcode: '   ');
	}//end testEmptyBarcodeIsRefused()

	/**
	 * A malformed barcode is refused before anything is read.
	 *
	 * @return void
	 */
	public function testMalformedBarcodeIsRefused(): void {
		$this->objects->expects(self::never())->method('findAll');
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('The barcode is not valid.');
		$this->service()->lookupByBarcode(barcode: 'abc;DROP');
	}//end testMalformedBarcodeIsRefused()

	/**
	 * Without a product schema the lookup is not found.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaIsNotFound(): void {
		$this->config['product_schema'] = '';
		$this->objects->expects(self::never())->method('findAll');
		$this->expectException(OCSNotFoundException::class);
		$this->expectExceptionMessage('The product register or schema is not configured.');
		$this->service()->lookupByBarcode(barcode: '111');
	}//end testUnconfiguredSchemaIsNotFound()
}//end class
