<?php

/**
 * SurveyResponseService: the refusals, unreadable objects and failed writes of the token path.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/customer-satisfaction/spec.md#requirement-tokenized-invitation-response-collection
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\DetractorFollowUpService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SurveyDispatchService;
use OCA\Pipelinq\Service\SurveyOptOutService;
use OCA\Pipelinq\Service\SurveyResponseService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for {@see SurveyResponseService}.
 */
#[CoversClass(\OCA\Pipelinq\Service\SurveyResponseService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class SurveyResponseServiceCoverageTest extends TestCase {

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [
		'register'              => 'reg-1',
		'survey_schema'         => 'sch-survey',
		'client_schema'         => 'sch-client',
		'surveyResponse_schema' => 'sch-response',
	];

	/**
	 * The invitations the dispatch double reads.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $invitations = [];

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * The dispatch double.
	 *
	 * @var SurveyDispatchService&MockObject
	 */
	private SurveyDispatchService $dispatch;

	/**
	 * The follow-up double.
	 *
	 * @var DetractorFollowUpService&MockObject
	 */
	private DetractorFollowUpService $followUp;

	/**
	 * The opt-out double.
	 *
	 * @var SurveyOptOutService&MockObject
	 */
	private SurveyOptOutService $optOut;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects  = $this->createMock(ObjectServiceInterface::class);
		$this->dispatch = $this->getMockBuilder(SurveyDispatchService::class)->disableOriginalConstructor()->onlyMethods(['read', 'write'])->getMock();
		$this->dispatch->method('read')->willReturnCallback(fn (): array => $this->invitations);
		$this->followUp = $this->getMockBuilder(DetractorFollowUpService::class)->disableOriginalConstructor()->onlyMethods(['process'])->getMock();
		$this->followUp->method('process')->willReturnArgument(0);
		$this->optOut = $this->getMockBuilder(SurveyOptOutService::class)->disableOriginalConstructor()->onlyMethods(['record'])->getMock();
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The service over the doubles.
	 *
	 * @return SurveyResponseService
	 */
	private function service(): SurveyResponseService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		return new SurveyResponseService($appConfig, $this->objects, $this->dispatch, $this->followUp, $this->optOut, $this->logger, new RegisterResolverService($appConfig));
	}

	/**
	 * An entity double.
	 *
	 * @param mixed  $data   What jsonSerialize answers.
	 * @param string $schema Its schema.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(mixed $data, string $schema = 'sch-survey'): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getRegister')->willReturn('reg-1');
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('jsonSerialize')->willReturn($data);
		$entity->method('getUuid')->willReturn('resp-1');

		return $entity;
	}

	/**
	 * An open invitation for token `tok`.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return void
	 */
	private function openInvitation(array $overrides = []): void {
		$this->invitations = [array_merge(['id' => 'inv-1', 'token' => 'tok', 'status' => 'sent', 'surveyRef' => 'survey-1', 'contactRef' => 'contact-1'], $overrides)];
	}

	/**
	 * The states of invitations by status and expiry.
	 *
	 * @return void
	 */
	public function testStates(): void {
		$service = $this->service();
		$now     = new DateTimeImmutable('2026-06-01T00:00:00+00:00');

		$this->assertSame('unknown', $service->stateOf(invitation: null));
		$this->assertSame('expired', $service->stateOf(invitation: ['status' => 'expired'], now: $now));
		$this->assertSame('closed', $service->stateOf(invitation: ['status' => 'responded'], now: $now));
		$this->assertSame('expired', $service->stateOf(invitation: ['status' => 'sent', 'expiresAt' => '2026-05-01T00:00:00+00:00'], now: $now));
		$this->assertSame('open', $service->stateOf(invitation: ['status' => 'scheduled'], now: $now));
		$this->assertSame('unknown', $service->stateOf(invitation: ['status' => 'suppressed'], now: $now));
	}

	/**
	 * An unreadable expiry is logged and ignored.
	 *
	 * @return void
	 */
	public function testAnUnreadableExpiryIsIgnored(): void {
		$this->logger->expects($this->once())->method('debug')
			->with('SurveyResponseService: an invitation carries an unusable expiry', ['expiresAt' => 'not a date']);

		$this->assertSame('open', $this->service()->stateOf(invitation: ['status' => 'sent', 'expiresAt' => 'not a date']));
	}

	/**
	 * A blank token, or one nobody holds, is no invitation; an expired one is gone.
	 *
	 * @return void
	 */
	public function testTokensWithoutAnInvitation(): void {
		$this->dispatch->expects($this->exactly(2))->method('read');
		$this->openInvitation(['status' => 'expired']);

		$this->assertNull($this->service()->invitationFor(token: '   '));
		$this->assertSame(['status' => 404, 'state' => 'unknown'], $this->service()->show(token: 'other'));
		$this->assertSame(['status' => 410, 'state' => 'expired'], $this->service()->submit(token: 'tok', answers: []));
	}

	/**
	 * The first text answer is the verbatim; any other kind is none.
	 *
	 * @return void
	 */
	public function testOnlyATextAnswerIsTheVerbatim(): void {
		$survey = ['questions' => [['key' => 'pick', 'kind' => 'choice'], ['key' => 'free', 'kind' => 'text'], ['key' => 'nps', 'kind' => 'nps']]];

		$this->assertSame(
			['npsScore' => null, 'averageRating' => null, 'verbatim' => 'later'],
			$this->service()->score(survey: $survey, answers: ['pick' => 'A', 'free' => ' later ', 'nps' => 'n/a'])
		);
		$this->assertSame('', $this->service()->score(survey: ['questions' => [['key' => 'pick', 'kind' => 'choice']]], answers: ['pick' => 'A'])['verbatim']);
		$this->assertSame(
			'Goed',
			$this->service()->score(survey: ['questions' => [['key' => 'free', 'kind' => 'text']]], answers: ['free' => ' Goed '])['verbatim']
		);
	}

	/**
	 * A survey that cannot be read, or reads as no object, shows nothing of it.
	 *
	 * @return void
	 */
	public function testAnUnreadableSurveyShowsNothingOfIt(): void {
		$this->openInvitation();
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('db down')),
			$this->entity(data: 'not an array')
		);
		$this->logger->expects($this->once())->method('warning')
			->with(
				'SurveyResponseService: an object on the public path could not be read',
				['schemaKey' => 'survey_schema', 'uuid' => 'survey-1', 'exception' => 'db down']
			);

		$this->assertSame([], $this->service()->show(token: 'tok')['survey']);
		$this->assertSame([], $this->service()->show(token: 'tok')['survey']);
	}

	/**
	 * Without a survey reference or a schema nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutASurveyReferenceNothingIsRead(): void {
		$this->openInvitation(['surveyRef' => '']);
		$this->objects->expects($this->never())->method('find');

		$this->assertSame(200, $this->service()->show(token: 'tok')['status']);

		$this->openInvitation();
		$this->config['survey_schema'] = '';
		$this->assertSame([], $this->service()->show(token: 'tok')['survey']);
	}

	/**
	 * A response that cannot be saved is a 500 and closes nothing.
	 *
	 * @return void
	 */
	public function testAResponseThatCannotBeSavedIsA500(): void {
		$this->openInvitation();
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$this->dispatch->expects($this->never())->method('write');
		$this->logger->expects($this->once())->method('error')
			->with('SurveyResponseService: the response could not be saved', ['exception' => 'disk full']);

		$this->assertSame(['status' => 500, 'error' => 'The response could not be saved.'], $this->service()->submit(token: 'tok', answers: []));
	}

	/**
	 * Without a response schema the response is not saved.
	 *
	 * @return void
	 */
	public function testWithoutAResponseSchemaTheResponseIsNotSaved(): void {
		$this->openInvitation();
		$this->config['surveyResponse_schema'] = '';
		$this->objects->expects($this->never())->method('saveObject');

		$this->assertSame(500, $this->service()->submit(token: 'tok', answers: [])['status']);
	}

	/**
	 * A respondent who opts out is recorded against their contact.
	 *
	 * @return void
	 */
	public function testAnOptOutIsRecorded(): void {
		$this->openInvitation();
		$this->objects->method('saveObject')->willReturn($this->entity(data: []));
		$this->dispatch->method('write')->willReturn(true);
		$this->optOut->expects($this->once())->method('record')->with('contact-1');

		$result = $this->service()->submit(token: 'tok', answers: [], optOut: true);

		$this->assertSame(201, $result['status']);
		$this->assertSame('resp-1', $result['response']['id']);
	}
}
