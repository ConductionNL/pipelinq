<?php

/**
 * Unit tests for OpenDealsController: the Open deals KPI of a contact or client.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/detail-pages-read-at-a-glance/specs/client-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Controller\OpenDealsController;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Counts and sums open deals, under the user's RBAC.
 */
#[CoversClass(\OCA\Pipelinq\Controller\OpenDealsController::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\OptionalPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class OpenDealsControllerTest extends TestCase {

	/**
	 * The controller over the given request parameters and object service.
	 *
	 * @param array<string, string>  $params  Request parameters.
	 * @param ObjectServiceInterface $objects The object service double.
	 * @param array<string, string>  $config  App-config overrides.
	 * @param bool                   $signedIn Whether a user is signed in.
	 *
	 * @return OpenDealsController The controller.
	 */
	private function controller(array $params, ObjectServiceInterface $objects, array $config = [], bool $signedIn = true): OpenDealsController {
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);

		$values = array_merge(
			[
				'register' => '20',
				'lead_schema' => '30',
				'contact_schema' => '31',
				'client_schema' => '32',
			],
			$config
		);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $values[$key] ?? $default
		);

		$session = $this->createStub(IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createStub(IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new OpenDealsController($request, $appConfig, $objects, $session, new RegisterResolverService($appConfig));
	}//end controller()

	/**
	 * Two open deals of the contact are counted and summed; nothing else is.
	 *
	 * @return void
	 */
	public function testCountsAndSumsTheOpenDealsOfAContact(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());
		$objects->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $config): bool => $config['filters'] === [
				'register' => '20',
				'schema' => '30',
				'contact' => 'c-1',
				'status' => 'open',
			])
		)->willReturn([
			['contact' => 'c-1', 'status' => 'open', 'value' => 12500],
			['contact' => 'c-1', 'status' => 'open', 'value' => 3600],
			// A row the store returned anyway is checked again, not trusted.
			['contact' => 'c-1', 'status' => 'won', 'value' => 99999],
		]);

		$response = $this->controller(['contact' => 'c-1'], $objects)->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['openDealCount' => 2, 'openDealValue' => 16100.0], $response->getData());
	}//end testCountsAndSumsTheOpenDealsOfAContact()

	/**
	 * A contact the user cannot read answers 404 and no deals are read.
	 *
	 * @return void
	 */
	public function testUnreadablePartyIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->never())->method('findAll');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(['contact' => 'c-x'], $objects)->index()->getStatus());
	}//end testUnreadablePartyIsNotFound()

	/**
	 * Naming no party, or both, is a bad request.
	 *
	 * @return void
	 */
	public function testExactlyOnePartyIsRequired(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller([], $objects)->index()->getStatus());
		$this->assertSame(
			Http::STATUS_BAD_REQUEST,
			$this->controller(['contact' => 'c-1', 'client' => 'k-1'], $objects)->index()->getStatus()
		);
	}//end testExactlyOnePartyIsRequired()

	/**
	 * Signed out answers 401; an unconfigured party schema or a lookup that
	 * throws answers 404; a deals read that throws answers 503.
	 *
	 * @return void
	 */
	public function testRefusalsAndFailures(): void {
		$untouched = $this->createMock(ObjectServiceInterface::class);
		$untouched->expects($this->never())->method('find');
		$untouched->expects($this->never())->method('findAll');
		$anonymous = $this->controller(['contact' => 'c-1'], $untouched, signedIn: false)->index();
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $anonymous->getData());
		$this->assertSame(
			Http::STATUS_NOT_FOUND,
			$this->controller(['client' => 'k-1'], $untouched, config: ['client_schema' => ''])->index()->getStatus()
		);

		$throwingFind = $this->createMock(ObjectServiceInterface::class);
		$throwingFind->method('find')->willThrowException(new \RuntimeException('rbac'));
		$throwingFind->expects($this->never())->method('findAll');
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(['client' => 'k-1'], $throwingFind)->index()->getStatus());

		$throwingFindAll = $this->createStub(ObjectServiceInterface::class);
		$throwingFindAll->method('find')->willReturn(new ObjectEntity());
		$throwingFindAll->method('findAll')->willThrowException(new \RuntimeException('down'));
		$unavailable = $this->controller(['client' => 'k-1'], $throwingFindAll)->index();
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $unavailable->getStatus());
		$this->assertSame(['error' => 'Deals unavailable'], $unavailable->getData());
	}//end testRefusalsAndFailures()
}//end class
