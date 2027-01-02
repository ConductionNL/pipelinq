<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Controller\PortalController;
use OCA\Pipelinq\Service\AppointmentDepositService;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Scriptable ObjectService fake for the portal controller.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Mirrors the real ObjectService signature.
 */
class PortalCoverageObjectService {

	/**
	 * find() results keyed by schema; a Throwable value is thrown.
	 *
	 * @var array<string, mixed>
	 */
	public array $find = [];

	/**
	 * findAll() result, or a Throwable to throw.
	 *
	 * @var mixed
	 */
	public mixed $findAll = ['results' => []];

	/**
	 * saveObject() result, or a Throwable to throw.
	 *
	 * @var mixed
	 */
	public mixed $save = ['id' => 'ct-new'];

	/**
	 * Number of saveObject() calls.
	 *
	 * @var int
	 */
	public int $saveCalls = 0;

	public function find(string $id, ?ObjectFindOptions $options = null): mixed {
		$result = ($this->find[(string)$options?->schema] ?? null);
		if ($result instanceof \Throwable) {
			throw $result;
		}

		return $result;
	}//end find()

	public function findAll(array $config): mixed {
		if ($this->findAll instanceof \Throwable) {
			throw $this->findAll;
		}

		return $this->findAll;
	}//end findAll()

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
		$this->saveCalls++;
		if ($this->save instanceof \Throwable) {
			throw $this->save;
		}

		return $this->save;
	}//end saveObject()
}//end class

/**
 * Coverage tests for PortalController's error branches, customer upsert and
 * signed-link verification on the public booking read.
 *
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
#[CoversClass(\OCA\Pipelinq\Controller\PortalController::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesTrait(\OCA\Pipelinq\Util\NullablePayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ConfiguredRegisterId::class)]
#[UsesTrait(\OCA\Pipelinq\Util\Base64UrlDecode::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AppointmentServiceLookup::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ManageLinkSigner::class)]
class PortalControllerCoverageTest extends TestCase {

	private const VALID_BOOK = [
		'customerName' => 'Jan',
		'email' => 'jan@example.test',
		'phone' => '0612345678',
		'serviceId' => 'svc-1',
		'startAt' => '2026-12-10T10:00:00+00:00',
	];

	private const SERVICE = ['id' => 'svc-1', 'bookableOnline' => true, 'durationMinutes' => 30];

	/**
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * @var array<int, string>
	 */
	private array $installedApps = ['openregister'];

	private bool $containerThrows = false;

	private PortalCoverageObjectService $objects;

	/**
	 * @var BookingService&MockObject
	 */
	private BookingService $booking;

	/**
	 * @var AppointmentDepositService&MockObject
	 */
	private AppointmentDepositService $deposit;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->config = [
			'register' => 'reg-1',
			'service_schema' => 'svc-schema',
			'booking_schema' => 'bk-schema',
			'contact_schema' => 'ct-schema',
			'appointment_portal_signing_key' => str_repeat('k', 64),
		];
		$this->objects = new PortalCoverageObjectService();
		$this->objects->find['svc-schema'] = self::SERVICE;
		$this->booking = $this->createMock(BookingService::class);
		$this->deposit = $this->createMock(AppointmentDepositService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function controller(): PortalController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null) => ($this->params[$key] ?? $default ?? '')
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => ($this->config[$key] ?? $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function () {
				if ($this->containerThrows === true) {
					throw new RuntimeException('container down');
				}

				return $this->objects;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturnCallback(fn () => $this->installedApps);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $path) => 'https://example.test' . $path);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1700000000);

		return new PortalController(
			$request,
			$this->booking,
			$this->deposit,
			$appConfig,
			$container,
			$appManager,
			$urlGenerator,
			new \OCA\Pipelinq\Service\ManageLinkSigner($appConfig, $time),
			$this->logger,
			new RegisterResolverService($appConfig),);
	}//end controller()

	public function testAvailabilityRejectsMalformedDate(): void {
		$this->params = ['serviceId' => 'svc-1', 'date' => '10-12-2026'];
		$this->booking->expects($this->never())->method('getAvailableSlots');

		$response = $this->controller()->availability();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'date must be YYYY-MM-DD'], $response->getData());
	}//end testAvailabilityRejectsMalformedDate()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unbookableServices(): array {
		return [
			'unknown service' => [null],
			'not bookable online' => [['bookableOnline' => false, 'durationMinutes' => 30]],
			'no duration' => [['bookableOnline' => true, 'durationMinutes' => 0]],
		];
	}//end unbookableServices()

	#[DataProvider('unbookableServices')]
	public function testBookRejectsUnbookableService(mixed $service): void {
		$this->params = self::VALID_BOOK;
		$this->objects->find['svc-schema'] = $service;
		$this->booking->expects($this->never())->method('createBooking');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Invalid booking request'], $response->getData());
	}//end testBookRejectsUnbookableService()

	public function testBookReturns503WhenBookingServiceFails(): void {
		$this->params = self::VALID_BOOK;
		$this->booking->method('createBooking')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with('Pipelinq portal: booking creation failed');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}//end testBookReturns503WhenBookingServiceFails()

	public function testBookUsesEmailTokenWhenNoContactSchema(): void {
		$this->params = self::VALID_BOOK;
		$this->config['contact_schema'] = '';
		$this->config['booking_schema'] = '';
		$this->booking->expects($this->once())->method('createBooking')
			->with($this->callback(fn (array $data) => $data['customerId'] === 'email:jan@example.test'
				&& $data['endAt'] === '2026-12-10T10:30:00+00:00'))
			->willReturn('bk-1');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(0, $this->objects->saveCalls);
	}//end testBookUsesEmailTokenWhenNoContactSchema()

	public function testTheDepositSessionFallsBackToEuroAndAGenericServiceName(): void {
		$this->params = self::VALID_BOOK;
		$this->objects->find['svc-schema'] = self::SERVICE + ['requiresDeposit' => true, 'depositAmount' => 5];
		$this->booking->method('createBooking')->willReturn('bk-1');
		$seen = [];
		$this->deposit->method('createDepositSession')->willReturnCallback(
			function (...$args) use (&$seen): array {
				$seen = $args;

				return ['sessionUrl' => 'https://pay.example.test/s'];
			}
		);

		$response = $this->controller()->book();

		$this->assertSame('https://pay.example.test/s', $response->getData()['paymentRedirect']);
		$this->assertSame(500, $seen[1]['amountCents']);
		$this->assertSame('EUR', $seen[1]['currency']);
		$this->assertStringContainsString('appointment', (string)$seen[1]['description']);
	}//end testTheDepositSessionFallsBackToEuroAndAGenericServiceName()

	public function testBookReusesExistingCustomer(): void {
		$this->params = self::VALID_BOOK;
		$this->objects->findAll = ['results' => [['@self' => ['id' => 'ct-existing']]]];
		$this->objects->find['bk-schema'] = new RuntimeException('booking read failed');
		$this->booking->expects($this->once())->method('createBooking')
			->with($this->callback(fn (array $data) => $data['customerId'] === 'ct-existing'))
			->willReturn('bk-1');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(0, $this->objects->saveCalls);
	}//end testBookReusesExistingCustomer()

	/**
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function customerFallbacks(): array {
		return [
			'lookup throws, save throws' => [new RuntimeException('find'), new RuntimeException('save')],
			'scalar first row, save returns no id' => [['results' => [42]], ['name' => 'Jan']],
			'empty lookup, save returns scalar' => [['results' => []], 'not-an-object'],
		];
	}//end customerFallbacks()

	#[DataProvider('customerFallbacks')]
	public function testBookFallsBackToEmailTokenWhenCustomerCannotBeResolved(mixed $findAll, mixed $save): void {
		$this->params = self::VALID_BOOK;
		$this->objects->findAll = $findAll;
		$this->objects->save = $save;
		$this->objects->find['bk-schema'] = 'scalar-booking';
		$this->booking->expects($this->once())->method('createBooking')
			->with($this->callback(fn (array $data) => $data['customerId'] === 'email:jan@example.test'))
			->willReturn('bk-1');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $this->objects->saveCalls);
	}//end testBookFallsBackToEmailTokenWhenCustomerCannotBeResolved()

	public function testBookOmitsPaymentRedirectWhenDepositSessionHasNoUrl(): void {
		$this->params = self::VALID_BOOK;
		$this->objects->find['svc-schema'] = self::SERVICE + ['requiresDeposit' => true, 'depositAmount' => 12.5];
		$this->booking->method('createBooking')->willReturn('bk-1');
		$this->deposit->expects($this->once())->method('createDepositSession')
			->with('bk-1', $this->callback(static fn (array $deposit): bool => $deposit['amountCents'] === 1250))
			->willReturn(['sessionUrl' => '']);

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertNull($response->getData()['paymentRedirect']);
	}//end testBookOmitsPaymentRedirectWhenDepositSessionHasNoUrl()

	public function testBookOmitsPaymentRedirectWhenDepositSessionFails(): void {
		$this->params = self::VALID_BOOK;
		$this->objects->find['svc-schema'] = self::SERVICE + ['requiresDeposit' => true, 'depositAmount' => 5];
		$this->booking->method('createBooking')->willReturn('bk-1');
		$this->deposit->method('createDepositSession')->willThrowException(new RuntimeException('psp down'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq portal: deposit session could not be opened');

		$response = $this->controller()->book();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertNull($response->getData()['paymentRedirect']);
	}//end testBookOmitsPaymentRedirectWhenDepositSessionFails()

	public function testGetBookingRejectsInvalidToken(): void {
		$this->params = ['token' => 'not.valid'];

		$response = $this->controller()->getBooking('bk-1');

		$this->assertSame(Http::STATUS_GONE, $response->getStatus());
	}//end testGetBookingRejectsInvalidToken()

	public function testGetBookingRejectsTokenForAnotherBooking(): void {
		$controller = $this->controller();
		$this->params = ['token' => $controller->signLink(bookingId: 'bk-other', action: 'cancel')];

		$response = $controller->getBooking('bk-1');

		$this->assertSame(Http::STATUS_GONE, $response->getStatus());
	}//end testGetBookingRejectsTokenForAnotherBooking()

	public function testGetBookingAcceptsMatchingToken(): void {
		$controller = $this->controller();
		$this->params = ['token' => $controller->signLink(bookingId: 'bk-1', action: 'cancel')];
		$this->objects->find['bk-schema'] = ['id' => 'bk-1', 'status' => 'confirmed', 'customerId' => 'secret'];

		$response = $controller->getBooking('bk-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('confirmed', $response->getData()['status']);
		$this->assertArrayNotHasKey('customerId', $response->getData());
	}//end testGetBookingAcceptsMatchingToken()

	public function testGetBookingWithEmptyIdIsNotFound(): void {
		$response = $this->controller()->getBooking('');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testGetBookingWithEmptyIdIsNotFound()

	public function testGetBookingIsNotFoundWhenOpenRegisterNotInstalled(): void {
		$this->installedApps = [];
		$this->objects->find['bk-schema'] = ['id' => 'bk-1'];

		$response = $this->controller()->getBooking('bk-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testGetBookingIsNotFoundWhenOpenRegisterNotInstalled()

	public function testGetBookingIsNotFoundWhenObjectServiceUnavailable(): void {
		$this->containerThrows = true;
		$this->objects->find['bk-schema'] = ['id' => 'bk-1'];

		$response = $this->controller()->getBooking('bk-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testGetBookingIsNotFoundWhenObjectServiceUnavailable()
}//end class
