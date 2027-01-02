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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\RoutingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Coverage tests for RoutingService's configuration guards, failure paths and
 * skill/profile matching edge cases.
 */
#[CoversClass(\OCA\Pipelinq\Service\RoutingService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class RoutingServiceCoverageTest extends TestCase {

	/**
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'pipelinq',
		'lead_schema' => 'lead',
		'skill_schema' => 'skill',
		'agentProfile_schema' => 'agentProfile',
	];

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var TicketService&MockObject
	 */
	private TicketService $tickets;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->tickets = $this->createMock(TicketService::class);
		$this->tickets->method('getSchemaId')->willReturn('ticket');
		$this->tickets->method('findByType')->willReturn([]);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function service(): RoutingService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		return new RoutingService(
			appConfig: $appConfig,
			ticketService: $this->tickets,
			logger: $this->logger,
			objectService: $this->objects,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	/**
	 * Program findAll() per schema.
	 *
	 * @param array<string, mixed> $bySchema Rows (or a Throwable) per schema id.
	 *
	 * @return void
	 */
	private function findAllBySchema(array $bySchema): void {
		$this->objects->method('findAll')->willReturnCallback(
			static function (array $config = []) use ($bySchema): array {
				$result = ($bySchema[$config['filters']['schema'] ?? ''] ?? []);
				if ($result instanceof \Throwable) {
					throw $result;
				}

				return $result;
			}
		);
	}//end findAllBySchema()

	public function testSuggestionsAreNoMatchWhenLeadSchemaNotConfigured(): void {
		$this->config['lead_schema'] = '';
		$this->objects->expects($this->never())->method('find');
		$this->logger->expects($this->once())->method('warning')
			->with('RoutingService: register or schema not configured for lead');

		$result = $this->service()->getSuggestedAgents(entityType: 'lead', entityId: 'lead-1');

		$this->assertSame(['suggestions' => [], 'atCapacity' => 0, 'noMatch' => true], $result);
	}//end testSuggestionsAreNoMatchWhenLeadSchemaNotConfigured()

	public function testSuggestionsAreNoMatchWhenEntityLoadFails(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->logger->expects($this->once())->method('error')
			->with('RoutingService: failed to load entity', $this->callback(fn (array $ctx) => $ctx['entityId'] === 'r-1'));

		$result = $this->service()->getSuggestedAgents(entityType: 'request', entityId: 'r-1');

		$this->assertTrue($result['noMatch']);
	}//end testSuggestionsAreNoMatchWhenEntityLoadFails()

	public function testWorkloadIsZeroWithoutRegister(): void {
		$this->config['register'] = '';
		$this->tickets->expects($this->never())->method('findByType');

		$this->assertSame(0, $this->service()->getAgentWorkload('anna'));
	}//end testWorkloadIsZeroWithoutRegister()

	public function testWorkloadSkipsLeadCountWithoutLeadSchema(): void {
		$this->config['lead_schema'] = '';
		$this->objects->expects($this->never())->method('count');

		$this->assertSame(0, $this->service()->getAgentWorkload('anna'));
	}//end testWorkloadSkipsLeadCountWithoutLeadSchema()

	public function testWorkloadTreatsLeadCountFailureAsZero(): void {
		$this->objects->method('count')->willThrowException(new RuntimeException('db'));
		$this->logger->expects($this->once())->method('error')
			->with('RoutingService: failed to count open leads', ['exception' => 'db', 'userId' => 'anna']);

		$this->assertSame(0, $this->service()->getAgentWorkload('anna'));
	}//end testWorkloadTreatsLeadCountFailureAsZero()

	public function testFindMatchingAgentsNeedsACategory(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service()->findMatchingAgents(''));
	}//end testFindMatchingAgentsNeedsACategory()

	public function testFindMatchingAgentsNeedsTheSkillSchema(): void {
		$this->config['skill_schema'] = '';
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service()->findMatchingAgents('vergunningen'));
	}//end testFindMatchingAgentsNeedsTheSkillSchema()

	public function testFindMatchingAgentsIsEmptyWhenSkillsCannotLoad(): void {
		$this->findAllBySchema(['skill' => new RuntimeException('skills down')]);
		$this->logger->expects($this->once())->method('error')
			->with('RoutingService: failed to load skills', ['exception' => 'skills down', 'category' => 'vergunningen']);

		$this->assertSame([], $this->service()->findMatchingAgents('vergunningen'));
	}//end testFindMatchingAgentsIsEmptyWhenSkillsCannotLoad()

	public function testFindMatchingAgentsIgnoresSkillsWithoutId(): void {
		$this->findAllBySchema(['skill' => [['title' => 'No id', 'categories' => ['vergunningen']]]]);

		$this->assertSame([], $this->service()->findMatchingAgents('vergunningen'));
	}//end testFindMatchingAgentsIgnoresSkillsWithoutId()

	public function testFindMatchingAgentsIsEmptyWhenProfilesCannotLoad(): void {
		$this->findAllBySchema(
			[
				'skill' => [['@self' => ['id' => 'skill-1'], 'title' => 'Vergunningen', 'categories' => ['vergunningen']]],
				'agentProfile' => new RuntimeException('profiles down'),
			]
		);
		$this->logger->expects($this->once())->method('error')
			->with('RoutingService: failed to load agent profiles', ['exception' => 'profiles down']);

		$this->assertSame([], $this->service()->findMatchingAgents('vergunningen'));
	}//end testFindMatchingAgentsIsEmptyWhenProfilesCannotLoad()

	public function testFindMatchingAgentsKeepsOnlyProfilesHoldingAMatchingSkill(): void {
		$this->findAllBySchema(
			[
				'skill' => [['id' => 'skill-1', 'title' => 'Vergunningen', 'categories' => ['vergunningen']]],
				'agentProfile' => [
					['userId' => 'noskills', 'skills' => []],
					['userId' => 'scalar', 'skills' => 'skill-1'],
					['userId' => 'other', 'skills' => ['skill-9']],
					['userId' => 'anna', 'skills' => ['skill-9', 'skill-1']],
				],
			]
		);

		$matched = $this->service()->findMatchingAgents('vergunningen');

		$this->assertSame(['anna'], array_column($matched, 'userId'));
		$this->assertSame('Vergunningen', $matched[0]['matchedSkill']);
		$this->assertSame(['vergunningen'], $matched[0]['matchedCategories']);
	}//end testFindMatchingAgentsKeepsOnlyProfilesHoldingAMatchingSkill()
}//end class
