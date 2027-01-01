<?php

/**
 * Scenario tests for RoutingService suggestions: skill match, workload order,
 * availability and capacity.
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
 * @spec openspec/specs/skill-routing/spec.md#requirement-skill-based-routing-suggestion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\RoutingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the real RoutingService over a request in category "vergunningen",
 * two skills and a set of agent profiles whose open-request counts the test
 * chooses per colleague.
 */
class RoutingSuggestionScenarioTest extends TestCase {

	/**
	 * Open requests per colleague (user id => number of non-terminal requests).
	 *
	 * @var array<string, int>
	 */
	private array $openRequests = [];

	/**
	 * Suggestions for a request in "vergunningen" list only the colleagues
	 * holding a skill for that category, fewest open items first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md#requirement-skill-based-routing-suggestion-enterprise
	 */
	public function testSuggestAgentsBasedOnCategoryMatch(): void {
		$this->openRequests = ['anna' => 3, 'bram' => 1, 'cees' => 0];

		$result = $this->suggest(
			profiles: [
				self::profile(userId: 'anna', skills: ['skill-permits']),
				self::profile(userId: 'bram', skills: ['skill-permits', 'skill-waste']),
				self::profile(userId: 'cees', skills: ['skill-waste']),
			]
		);

		$this->assertFalse(condition: $result['noMatch']);
		$this->assertSame(expected: 0, actual: $result['atCapacity']);
		$this->assertSame(expected: ['bram', 'anna'], actual: array_column($result['suggestions'], 'userId'));
		$this->assertSame(expected: [1, 3], actual: array_column($result['suggestions'], 'workload'));
		$this->assertSame(expected: ['Vergunningen', 'Vergunningen'], actual: array_column($result['suggestions'], 'matchedSkill'));
	}//end testSuggestAgentsBasedOnCategoryMatch()

	/**
	 * A colleague whose open items reach maxConcurrent is left out and counted
	 * as one matching agent at capacity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md#requirement-skill-based-routing-suggestion-enterprise
	 */
	public function testAnAgentAtCapacityIsExcludedAndCounted(): void {
		$this->openRequests = ['jan.devries' => 5, 'anna' => 2];

		$result = $this->suggest(
			profiles: [
				self::profile(userId: 'jan.devries', skills: ['skill-permits'], maxConcurrent: 5),
				self::profile(userId: 'anna', skills: ['skill-permits'], maxConcurrent: 5),
			]
		);

		$this->assertSame(expected: ['anna'], actual: array_column($result['suggestions'], 'userId'));
		$this->assertSame(expected: 1, actual: $result['atCapacity']);
		$this->assertFalse(condition: $result['noMatch']);
	}//end testAnAgentAtCapacityIsExcludedAndCounted()

	/**
	 * A colleague who set isAvailable to false is never suggested, and is not
	 * counted as at capacity either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md#requirement-skill-based-routing-suggestion-enterprise
	 */
	public function testAnUnavailableAgentIsExcluded(): void {
		$this->openRequests = ['jan.devries' => 0, 'anna' => 4];

		$result = $this->suggest(
			profiles: [
				self::profile(userId: 'jan.devries', skills: ['skill-permits'], available: false),
				self::profile(userId: 'anna', skills: ['skill-permits']),
			]
		);

		$this->assertSame(expected: ['anna'], actual: array_column($result['suggestions'], 'userId'));
		$this->assertSame(expected: 0, actual: $result['atCapacity']);
	}//end testAnUnavailableAgentIsExcluded()

	/**
	 * An agent whose profile holds the skill of the request's category is
	 * eligible, next to colleagues holding other skills.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md#scenario-assign-skills-to-an-agent
	 */
	public function testAnAgentWithTheAssignedSkillsIsEligibleForRouting(): void {
		$this->openRequests = ['jan.devries' => 0];

		$result = $this->suggest(
			profiles: [
				self::profile(userId: 'jan.devries', skills: ['skill-permits', 'skill-waste']),
			]
		);

		$this->assertFalse(condition: $result['noMatch']);
		$this->assertSame(expected: ['jan.devries'], actual: array_column($result['suggestions'], 'userId'));
		$this->assertSame(expected: ['Vergunningen'], actual: array_column($result['suggestions'], 'matchedSkill'));
	}//end testAnAgentWithTheAssignedSkillsIsEligibleForRouting()

	/**
	 * An agent whose skills array no longer holds the category's skill gets no
	 * suggestion for it, while a colleague who still holds it does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skill-routing/spec.md#scenario-remove-a-skill-from-an-agent
	 */
	public function testAnAgentWhoseSkillWasRemovedIsNoLongerSuggested(): void {
		$this->openRequests = ['jan.devries' => 0, 'anna' => 2];

		$result = $this->suggest(
			profiles: [
				self::profile(userId: 'jan.devries', skills: ['skill-waste']),
				self::profile(userId: 'anna', skills: ['skill-permits']),
			]
		);

		$this->assertSame(expected: ['anna'], actual: array_column($result['suggestions'], 'userId'));

		$this->openRequests = ['jan.devries' => 0];
		$alone = $this->suggest(
			profiles: [
				self::profile(userId: 'jan.devries', skills: ['skill-waste']),
			]
		);

		$this->assertTrue(condition: $alone['noMatch']);
		$this->assertSame(expected: [], actual: $alone['suggestions']);
	}//end testAnAgentWhoseSkillWasRemovedIsNoLongerSuggested()

	/**
	 * Ask the real service for suggestions on request "req-1" (category
	 * "vergunningen") over the given agent profiles.
	 *
	 * @param array<int, array<string, mixed>> $profiles The agent profiles.
	 *
	 * @return array<string, mixed> The suggestion answer.
	 */
	private function suggest(array $profiles): array {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'pipelinq',
				'skill_schema' => 'skill',
				'agentProfile_schema' => 'agentProfile',
				default => $default,
			}
		);

		$ticketService = $this->createMock(originalClassName: TicketService::class);
		$ticketService->method('getSchemaId')->willReturn('ticket');
		$ticketService->method('findByType')->willReturnCallback(
			fn (string $ticketType, array $extraFilters = [], int $limit = 0): array => array_fill(
				0,
				($this->openRequests[$extraFilters['assignee'] ?? ''] ?? 0),
				['status' => 'in_progress']
			)
		);

		$request = new ObjectEntity();
		$request->setUuid('req-1');
		$request->setObject(['title' => 'Aanvraag parkeervergunning', 'category' => 'vergunningen']);

		$entities = array_map(
			static fn (array $profile): ObjectEntity => self::entity(uuid: 'profile-' . $profile['userId'], payload: $profile),
			$profiles
		);

		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($request);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = []): array => match ($config['filters']['schema'] ?? '') {
				'skill' => [
					self::entity(uuid: 'skill-permits', payload: ['title' => 'Vergunningen', 'categories' => ['vergunningen'], 'isActive' => true]),
					self::entity(uuid: 'skill-waste', payload: ['title' => 'Afval', 'categories' => ['afval'], 'isActive' => true]),
				],
				'agentProfile' => $entities,
				default => [],
			}
		);

		$service = new RoutingService(
			appConfig: $appConfig,
			ticketService: $ticketService,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $objectService,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		return $service->getSuggestedAgents(entityType: 'request', entityId: 'req-1');
	}//end suggest()

	/**
	 * An agent profile payload.
	 *
	 * @param string             $userId        The colleague.
	 * @param array<int, string> $skills        The skill ids held.
	 * @param int                $maxConcurrent The capacity.
	 * @param bool               $available     Whether the colleague takes work.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private static function profile(string $userId, array $skills, int $maxConcurrent=10, bool $available=true): array {
		return [
			'userId' => $userId,
			'displayName' => ucfirst($userId),
			'skills' => $skills,
			'isAvailable' => $available,
			'maxConcurrent' => $maxConcurrent,
		];
	}//end profile()

	/**
	 * Wrap a payload in an ObjectEntity, the shape findAll() returns.
	 *
	 * @param string               $uuid    The object UUID.
	 * @param array<string, mixed> $payload The object payload.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(string $uuid, array $payload): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($payload);
		return $entity;
	}//end entity()
}//end class
