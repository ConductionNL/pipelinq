<?php

/**
 * Tail tests for PosPaymentService.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Payment\PaymentProviderInterface;
use OCA\Pipelinq\Service\PosPaymentService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * The transaction write fails closed when the register is unconfigured at
 * write time, even after the read found the transaction.
 */
#[CoversClass(\OCA\Pipelinq\Service\PosPaymentService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Payment\PosTransactionStore::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class PosPaymentServiceTail2Test extends TestCase {

	/**
	 * A capture whose register setting is gone by the time of the write
	 * does not write and logs the refusal.
	 *
	 * @return void
	 */
	public function testTheWriteIsRefusedWhenTheRegisterIsGoneAtWriteTime(): void {
		$registerReads = 0;
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$registerReads): string {
				if ($key === 'register') {
					$registerReads++;
					// Two reads by the two loads; the write's own read finds it removed.
					return $registerReads <= 2 ? '16' : '';
				}

				return $key === 'posTransaction_schema' ? '41' : $default;
			}
		);

		$objects = new class {
			/**
			 * Saves made.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * Answer a find.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): array {
				return ['id' => $id, 'paymentProvider' => 'mollie', 'paymentSessionId' => 'tr_1', '@self' => ['id' => $id]];
			}

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object The object.
			 * @param mixed                ...$rest The rest.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed ...$rest): array {
				$this->saves[] = $object;
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$provider = $this->createMock(PaymentProviderInterface::class);
		$provider->method('capture')->willReturn(['status' => 'captured']);

		$service = $this->getMockBuilder(PosPaymentService::class)
			->setConstructorArgs([$container, $appConfig, $this->createMock(ICrypto::class), $this->createMock(IGroupManager::class), $this->createMock(IUserSession::class), $logger])
			->onlyMethods(['getPaymentProvider'])
			->getMock();
		$service->method('getPaymentProvider')->willReturn($provider);

		$result = $service->capturePayment('txn-1');

		$this->assertSame([], $objects->saves, 'Nothing is written without a register.');
		$this->assertSame('captured', $result['transaction']['paymentStatus']);
		$this->assertArrayNotHasKey('@self', $result['transaction']);
		$this->assertContains(
			['Pipelinq POS payment: saveTransaction refused — register/posTransaction_schema not configured', ['transactionId' => 'txn-1']],
			$warnings
		);
	}//end testTheWriteIsRefusedWhenTheRegisterIsGoneAtWriteTime()
}//end class
