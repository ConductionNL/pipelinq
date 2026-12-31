<?php

/**
 * Scenario test: Navi reads OpenRegister under the standard access context.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/dashboard/spec.md#scenario-query-scoped-to-users-data
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\NaviConversationStore;
use OCA\Pipelinq\Service\NaviService;
use OCA\Pipelinq\Service\TicketService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every OpenRegister query Navi dispatches keeps RBAC and multi-tenancy on.
 */
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class NaviServiceScopeTest extends TestCase {

	/**
	 * A query reads leads through findAll with RBAC and multi-tenancy left on,
	 * so OpenRegister returns only what the signed-in user may read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-query-scoped-to-users-data
	 */
	public function testEveryQueryRunsUnderTheStandardAccessContext(): void {
		$calls = [];
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$calls): array {
				$calls[] = ['filters' => ($config['filters'] ?? []), 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return [['status' => 'won'], ['status' => 'open']];
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = ''): string {
				if ($key === 'register') {
					return 'register-1';
				}

				return $key;
			}
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$timeFactory = $this->createMock(originalClassName: ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(1000000);

		$service = new NaviService(
			appConfig: $appConfig,
			logger: $logger,
			ticketService: $this->createMock(originalClassName: TicketService::class),
			conversationStore: new NaviConversationStore(
				config: $this->createMock(originalClassName: IConfig::class),
				timeFactory: $timeFactory,
				logger: $logger
			),
			objectService: $objectService,
		);

		$service->processQuery(query: 'What is my conversion rate?', userId: 'alice');

		$this->assertNotEmpty(actual: $calls, message: 'The query never reached OpenRegister');
		foreach ($calls as $call) {
			$this->assertTrue(condition: $call['rbac'], message: 'RBAC was switched off');
			$this->assertTrue(condition: $call['multitenancy'], message: 'Multi-tenancy was switched off');
			$this->assertSame(expected: 'register-1', actual: $call['filters']['register']);
		}
	}//end testEveryQueryRunsUnderTheStandardAccessContext()
}//end class
