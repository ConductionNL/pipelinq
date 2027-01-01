<?php

/**
 * Coverage tests for SurveyDispatchService's guard and degrade paths.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SurveyDispatchService;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Guard and degrade paths of the survey dispatch.
 */
#[CoversClass(\OCA\Pipelinq\Service\SurveyDispatchService::class)]
#[UsesClass(\OCA\Pipelinq\Service\CompletedInteraction::class)]
#[UsesClass(\OCA\Pipelinq\Service\SurveyInvitationOccasion::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\JsonSerializableRows::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class SurveyDispatchServiceCoverageTest extends TestCase {

	/**
	 * ObjectService mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service.
	 *
	 * @param string $rulesJson Rules config.
	 * @param string $schema    Invitation schema.
	 *
	 * @return SurveyDispatchService
	 */
	private function service(string $rulesJson = '[]', string $schema = 'invitation'): SurveyDispatchService {
		$values = ['register' => 'reg', 'surveyInvitation_schema' => $schema, SurveyDispatchService::RULES_KEY => $rulesJson];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('tok');

		return new SurveyDispatchService($appConfig, $this->objects, $random, $this->logger, new RegisterResolverService($appConfig));
	}//end service()

	/**
	 * Rules that decode to a scalar are no rules; a rule with a non-array trigger never matches.
	 *
	 * @return void
	 */
	public function testRulesShapeGuards(): void {
		$this->assertSame([], $this->service(rulesJson: '5')->rules());

		$service = $this->service(rulesJson: '[{"enabled":true,"trigger":"lead"}]');
		$this->assertSame([], $service->matchingRules(entityType: 'lead', status: 'won'));
		$this->assertSame([], $service->onInteractionCompleted(entityType: 'lead', entity: ['status' => 'won'], contact: []));
	}//end testRulesShapeGuards()

	/**
	 * Suppression reasons: no contact id, no cooldown, unparseable or empty sentAt, phone channel.
	 *
	 * @return void
	 */
	public function testSuppressionReasons(): void {
		$service = $this->service();
		$now = new DateTimeImmutable('2026-06-15T12:00:00Z');

		$this->assertSame('no-channel-address', $service->suppressionReason(rule: [], contact: ['email' => 'a@b.test'], now: $now));

		// Cooldown 0 disables the cooldown check entirely.
		$this->assertNull(
			$service->suppressionReason(
				rule: ['cooldownDays' => 0],
				contact: ['id' => 'c1', 'email' => 'a@b.test'],
				recentInvitations: [['sentAt' => '2026-06-15T12:00:00Z']],
				now: $now
			)
		);

		// Empty and unparseable sentAt do not count.
		$this->assertNull(
			$service->suppressionReason(
				rule: [],
				contact: ['id' => 'c1', 'email' => 'a@b.test'],
				recentInvitations: [['sentAt' => ''], ['sentAt' => 'not a date'], ['sentAt' => '2026-01-01T00:00:00Z']],
				now: $now
			)
		);

		// SMS channel reads the phone.
		$this->assertSame('no-channel-address', $service->suppressionReason(rule: ['channel' => 'sms'], contact: ['id' => 'c1', 'email' => 'a@b.test'], now: $now));
		$this->assertNull($service->suppressionReason(rule: ['channel' => 'sms'], contact: ['id' => 'c1', 'phone' => ' +316 '], now: $now));
	}//end testSuppressionReasons()

	/**
	 * A contact without reference reads no history; a failing save is logged and nothing is returned.
	 *
	 * @return void
	 */
	public function testOnInteractionCompletedWithFailingSave(): void {
		$rules = '[{"id":"r1","enabled":true,"surveyRef":"s","trigger":{"entityType":"lead","statusEquals":"won"}}]';
		$service = $this->service(rulesJson: $rules);
		$this->objects->expects($this->never())->method('findAll');
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('error')
			->with('SurveyDispatchService: the invitation could not be saved', ['exception' => 'disk full']);

		$this->assertSame([], $service->onInteractionCompleted(entityType: 'lead', entity: ['status' => 'won'], contact: []));
	}//end testOnInteractionCompletedWithFailingSave()

	/**
	 * read and write refuse an unconfigured surface; a failing read is logged.
	 *
	 * @return void
	 */
	public function testReadWriteDegrade(): void {
		$service = $this->service(schema: '');
		$this->objects->expects($this->never())->method('findAll');
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('debug')->with('SurveyDispatchService: the survey surface is not configured');
		$this->assertSame([], $service->read(filters: []));
		$this->assertFalse($service->write(invitation: ['token' => 't']));

		$service = $this->service();
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')
			->with('SurveyDispatchService: the invitation read failed', ['exception' => 'down']);
		$this->assertSame([], $service->read(filters: ['contactRef' => 'c1']));
	}//end testReadWriteDegrade()
}//end class
