<?php

/**
 * The stored PIN of a new gift card and the ledger entry of a full redemption.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-gift-card-issuance-req-loy-006
 * @spec openspec/specs/loyalty-program/spec.md#requirement-partial-gift-card-redemption-req-loy-007
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\GiftCardIssue;
use OCA\Pipelinq\Service\GiftCardService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What GiftCardService writes: the card row and the gift-card transaction row.
 *
 * @spec openspec/specs/loyalty-program/spec.md#requirement-gift-card-issuance-req-loy-006
 */
class GiftCardLedgerEntryTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Saved rows by schema, in order.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $saved = ['card' => [], 'tx' => []];

	/**
	 * Build the object service mock that records every save.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(type: ObjectServiceInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntityInterface {
				$this->saved[(string)$options->target->schema][] = $object;
				return $this->entity(payload: $object + ['@self' => ['id' => 'card-1']]);
			}
		);
	}//end setUp()

	/**
	 * An entity serialising to this payload.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $payload): ObjectEntityInterface {
		$entity = $this->createMock(type: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($payload);

		return $entity;
	}//end entity()

	/**
	 * The service over the card and transaction schemas.
	 *
	 * @return GiftCardService
	 */
	private function service(): GiftCardService {
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => [
				'register' => 'reg',
				'giftCard_schema' => 'card',
				'giftCardTransaction_schema' => 'tx',
			][$key] ?? $default
		);

		return new GiftCardService(appConfig: $config, logger: $this->createMock(type: LoggerInterface::class), objectService: $this->objects, registerResolver: new RegisterResolverService(appConfig: $config));
	}//end service()

	/**
	 * REQ-LOY-006-04: the stored PIN is a bcrypt hash ($2y$10$), the plain PIN
	 * appears nowhere in the stored card, and password_verify accepts it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-gift-card-issuance-req-loy-006
	 */
	public function testThePinIsStoredAsABcryptHashOnly(): void {
		$this->objects->method('findAll')->willReturn([]);

		$issued = $this->service()->issueGiftCard(new GiftCardIssue(programmeId: 'prog-1', initialBalance: 50.0));

		$card = $this->saved['card'][0];
		$this->assertStringStartsWith(prefix: '$2y$10$', string: $card['pin']);
		$this->assertTrue(condition: password_verify(password: $issued['pin'], hash: $card['pin']));
		$this->assertStringNotContainsString(needle: $issued['pin'], haystack: (string)json_encode(value: $card));
	}//end testThePinIsStoredAsABcryptHashOnly()

	/**
	 * REQ-LOY-007-01: redeeming EUR 50 from a EUR 50 card consumes all of it,
	 * leaves the card depleted at 0 and records a "redeem" transaction with
	 * amount 50 and balanceAfter 0.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/loyalty-program/spec.md#requirement-partial-gift-card-redemption-req-loy-007
	 */
	public function testAFullRedemptionDepletesTheCardAndLedgersARedeem(): void {
		$card = [
			'@self' => ['id' => 'card-1'],
			'status' => 'active',
			'currentBalance' => 50.0,
			'expiresOn' => '2999-01-01T00:00:00+00:00',
			'pin' => password_hash('1234', PASSWORD_BCRYPT, ['cost' => 4]),
		];
		$this->objects->method('find')->willReturn($this->entity(payload: $card));
		$this->objects->method('findAll')->willReturn([]);

		$result = $this->service()->redeemGiftCard(giftCardId: 'card-1', pin: '1234', amount: 50.0, posTransactionId: 'pos-50');

		$this->assertSame(expected: 50.0, actual: $result['amountApplied']);
		$this->assertSame(expected: 0.0, actual: $this->saved['card'][0]['currentBalance']);
		$this->assertSame(expected: 'depleted', actual: $this->saved['card'][0]['status']);
		$this->assertCount(expectedCount: 1, haystack: $this->saved['tx']);
		$tx = $this->saved['tx'][0];
		$this->assertSame(
			expected: ['redeem', 50.0, 0.0, 'pos-50'],
			actual: [$tx['type'], $tx['amount'], $tx['balanceAfter'], $tx['posTransactionId']]
		);
	}//end testAFullRedemptionDepletesTheCardAndLedgersARedeem()
}//end class
