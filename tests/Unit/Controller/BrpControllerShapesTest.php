<?php

/**
 * Unit tests for BrpController's object-service answer shaping.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Controller\BrpController;
use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BrpMutationWebhookListenerInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\HaalCentraalClientInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * What the controller makes of an object-service answer that is an array, a
 * serialisable entity or neither, and of a BRP-persoon save that throws.
 */
#[CoversClass(\OCA\Pipelinq\Controller\BrpController::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class BrpControllerShapesTest extends TestCase {

	/**
	 * The controller over a configured register and the given doubles.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return BrpController
	 */
	private function controller(ObjectServiceInterface $objects, LoggerInterface $logger): BrpController {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg-1',
				'brpPersoon_schema' => 'schema-persoon',
				default => $default,
			}
		);

		return new BrpController(
			request: $this->createMock(IRequest::class),
			userSession: $this->createMock(IUserSession::class),
			accessPolicy: $this->createMock(ObjectOwnerAccessPolicy::class),
			groupManager: $this->createMock(IGroupManager::class),
			l10n: $this->createMock(IL10N::class),
			appConfig: $appConfig,
			validation: $this->createMock(BsnValidationService::class),
			cacheService: $this->createMock(BrpCacheServiceInterface::class),
			haalCentraal: $this->createMock(HaalCentraalClientInterface::class),
			audit: $this->createMock(BsnAuditServiceInterface::class),
			optOut: $this->createMock(OptOutServiceInterface::class),
			webhookListener: $this->createMock(BrpMutationWebhookListenerInterface::class),
			logger: $logger,
			objectService: $objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end controller()

	/**
	 * Call a private method of the controller.
	 *
	 * @param BrpController        $controller The controller.
	 * @param string               $method     The method.
	 * @param array<string, mixed> $args       Named arguments.
	 *
	 * @return mixed
	 */
	private function call(BrpController $controller, string $method, array $args): mixed {
		return (new ReflectionMethod(BrpController::class, $method))->invokeArgs($controller, $args);
	}//end call()

	/**
	 * A BRP-persoon save that throws is logged and the unsaved person returned.
	 *
	 * @return void
	 */
	public function testAFailedPersonSaveReturnsThePerson(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')
			->with(
				['id' => 'p-1', 'bsn' => '1'],
				$this->callback(static fn ($options): bool => $options->uuid === 'p-1' && $options->target->schema === 'schema-persoon')
			)
			->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('brpPersoon save failed', ['error' => 'db down']);

		$person = $this->call($this->controller($objects, $logger), 'saveBrpPerson', ['person' => ['id' => 'p-1', 'bsn' => '1']]);

		$this->assertSame(['id' => 'p-1', 'bsn' => '1'], $person);
	}//end testAFailedPersonSaveReturnsThePerson()

	/**
	 * An array answer is used as is; one without an array shape falls back.
	 *
	 * @return void
	 */
	public function testSavedOrFallback(): void {
		$controller = $this->controller($this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 's'], $this->call($controller, 'savedOrFallback', ['saved' => ['id' => 's'], 'fallback' => ['id' => 'f']]));
		$this->assertSame(['id' => 'f'], $this->call($controller, 'savedOrFallback', ['saved' => new stdClass(), 'fallback' => ['id' => 'f']]));
	}//end testSavedOrFallback()

	/**
	 * A found client that is already an array is used as is.
	 *
	 * @return void
	 */
	public function testClientAsArrayKeepsAnArray(): void {
		$controller = $this->controller($this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'c-1'], $this->call($controller, 'clientAsArray', ['existing' => ['id' => 'c-1']]));
		$this->assertSame([], $this->call($controller, 'clientAsArray', ['existing' => 'junk']));
	}//end testClientAsArrayKeepsAnArray()

	/**
	 * A stored person without an array shape reads as empty.
	 *
	 * @return void
	 */
	public function testPersonRowOfAnUnshapedObjectIsEmpty(): void {
		$controller = $this->controller($this->createMock(ObjectServiceInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertSame([], $this->call($controller, 'personRow', ['object' => new stdClass()]));
		$this->assertSame(['bsn' => '1'], $this->call($controller, 'personRow', ['object' => ['bsn' => '1']]));
	}//end testPersonRowOfAnUnshapedObjectIsEmpty()
}//end class
