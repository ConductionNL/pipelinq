<?php

/**
 * A quantity price tier prices the checkout line it applies to.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\PosCart
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/pos-product-catalogue/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\PosCart;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Lifecycle\PosAccessPolicy;
use OCA\Pipelinq\Service\PosCart\PosCartObjects;
use OCA\Pipelinq\Service\PosCart\PosLinePricer;
use OCA\Pipelinq\Service\PosTransactionService;
use OCA\Pipelinq\Service\ProductCatalogService;
use OCA\Pipelinq\Service\QuoteLine;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Scenario "Price tier selection at checkout": a product with tiers from quantity 1, 5 and 10
 * sold at quantity 6 takes the quantity-5 unit price, and the line total is quantity times it.
 *
 * @spec openspec/specs/pos-product-catalogue/spec.md
 */
class PosTierPricedLineTest extends TestCase {
	/**
	 * The price the catalogue resolves for the product at the given quantity.
	 *
	 * @param float $quantity The quantity the operator sets.
	 *
	 * @return array<string, mixed>
	 */
	private function resolved(float $quantity): array {
		$catalogue = new ProductCatalogService(
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
		);

		$product = [
			'unitPrice'  => 5.49,
			'vatClass'   => 'zero',
			'priceTiers' => [
				['minQuantity' => 1, 'unitPrice' => 5.49, 'label' => 'Losse verpakking'],
				['minQuantity' => 5, 'unitPrice' => 4.75, 'label' => 'Doos'],
				['minQuantity' => 10, 'unitPrice' => 4.25, 'label' => 'Pallet'],
			],
		];

		return $catalogue->resolveEffectivePrice(new QuoteLine(product: $product, quantity: $quantity, variantSku: null, currency: null));
	}//end resolved()

	/**
	 * The pricer the checkout line goes through.
	 *
	 * @return PosLinePricer
	 */
	private function pricer(): PosLinePricer {
		$appConfig = $this->createMock(IAppConfig::class);
		$pos       = new PosTransactionService(
			$this->createMock(ContainerInterface::class),
			$appConfig,
			new PosAccessPolicy(appConfig: $appConfig, groupManager: $this->createMock(IGroupManager::class)),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IEventDispatcher::class),
		);

		return new PosLinePricer(pos: $pos, objects: $this->createMock(PosCartObjects::class));
	}//end pricer()

	/**
	 * Quantity 6 applies the quantity-5 tier and the line totals 6 x 4.75 = 28.50.
	 *
	 * @return void
	 */
	public function testQuantitySixTakesTheFiveTierAndTotalsTwentyEightFifty(): void {
		$price = $this->resolved(quantity: 6.0);
		$this->assertSame(4.75, $price['unitPrice']);

		$figures = $this->pricer()->figuresIn(
			line: ['quantity' => 6, 'unitPrice' => $price['unitPrice'], 'taxRate' => $price['taxRate']],
			priceMode: 'excl'
		);
		$this->assertSame(28.5, $figures['lineTotal']);
	}//end testQuantitySixTakesTheFiveTierAndTotalsTwentyEightFifty()

	/**
	 * Changing the quantity changes the tier: 4 sells at the base tier, 10 at the pallet price.
	 *
	 * @return void
	 */
	public function testTheTierFollowsTheQuantity(): void {
		$this->assertSame(5.49, $this->resolved(quantity: 4.0)['unitPrice']);
		$this->assertSame(4.25, $this->resolved(quantity: 10.0)['unitPrice']);
	}//end testTheTierFollowsTheQuantity()
}//end class
