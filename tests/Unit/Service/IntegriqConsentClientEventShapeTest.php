<?php

/**
 * IntegriqConsentClient: an integriq whose event classes have the wrong shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Consent\ConsentAsk;
use OCA\Pipelinq\Service\IntegriqConsentClient;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An event class that is no event, and a handled decision event without decisions,
 * both fail closed.
 */
#[CoversClass(\OCA\Pipelinq\Service\IntegriqConsentClient::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentAsk::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentQuestion::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppServices::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
class IntegriqConsentClientEventShapeTest extends TestCase {

	/**
	 * Declare the fixture classes below integriq's namespace root.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if (class_exists('OCA\\Integriq\\ShapeFixture\\NotAnEvent', false) === false) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- the client only resolves classes below integriq's namespace.
			eval(
				'namespace OCA\\Integriq\\ShapeFixture;'
				.'class NotAnEvent {}'
				.'class CapturingChange extends \\OCP\\EventDispatcher\\Event {'
				.' public static array $args = [];'
				.' public function __construct(mixed ...$args) { self::$args = $args; }'
				.'}'
				.'class HandledWithoutDecision extends \\OCP\\EventDispatcher\\Event {'
				.' public function isHandled(): bool { return true; }'
				.'}'
				.'class ThrowingDecision extends \\OCP\\EventDispatcher\\Event {'
				.' public function __construct() { throw new \\RuntimeException(\'boom\'); }'
				.'}'
			);
		}
	}//end setUpBeforeClass()

	/**
	 * A change event class that is no event is not dispatched and not recorded.
	 *
	 * @return void
	 */
	public function testChangeEventThatIsNoEventIsNotRecorded(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		$client = new IntegriqConsentClient(
			dispatcher: $dispatcher,
			appConfig: $this->createMock(IAppConfig::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
			logger: $this->createMock(LoggerInterface::class),
			changeEvent: 'ShapeFixture\\NotAnEvent'
		);

		self::assertSame(
			['recorded' => false, 'recordId' => null, 'code' => IntegriqConsentClient::CODE_UNAVAILABLE, 'reason' => 'the change event is not an event'],
			$client->record(['address' => 'a@example.nl', 'state' => 'opted-out', 'channel' => 'email'])
		);
	}//end testChangeEventThatIsNoEventIsNotRecorded()

	/**
	 * The change event gets the request's fields in its constructor's order, with their defaults.
	 *
	 * @return void
	 */
	public function testTheChangeEventGetsTheRequestInOrder(): void {
		$client = new IntegriqConsentClient(
			dispatcher: $this->createMock(type: IEventDispatcher::class),
			appConfig: $this->createMock(type: IAppConfig::class),
			urlGenerator: $this->createMock(type: IURLGenerator::class),
			logger: $this->createMock(type: LoggerInterface::class),
			changeEvent: 'ShapeFixture\\CapturingChange'
		);
		$client->record(
			[
				'address' => 'a@example.nl',
				'state' => 'opted-out',
				'channel' => 'email',
				'ref' => 'r-1',
				'evidence' => 'form',
				'correlationId' => 'c-1',
				'purpose' => 'marketing',
			]
		);

		self::assertSame(
			expected: ['pipelinq', 'a@example.nl', 'opted-out', 'channel', 'email', 'r-1', '', '', ['text' => 'form'], '', 'c-1', '', 'marketing'],
			actual: \OCA\Integriq\ShapeFixture\CapturingChange::$args
		);
	}//end testTheChangeEventGetsTheRequestInOrder()

	/**
	 * A handled decision event that cannot give a decision leaves the recipient unanswered.
	 *
	 * @return void
	 */
	public function testHandledEventWithoutDecisionIsUnanswered(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['why'] === 'integriq did not answer for this recipient')
		);

		$client = new IntegriqConsentClient(
			dispatcher: $dispatcher,
			appConfig: $this->createMock(IAppConfig::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
			logger: $logger,
			decisionEvent: 'ShapeFixture\\HandledWithoutDecision'
		);

		$decision = $client->decideOne(
			ask: new ConsentAsk(channel: 'email', category: 'marketing', requiresConsent: true),
			recipient: ['address' => 'a@example.nl']
		);

		self::assertFalse($decision['send']);
		self::assertSame(IntegriqConsentClient::CODE_UNAVAILABLE, $decision['code']);
	}//end testHandledEventWithoutDecisionIsUnanswered()

	/**
	 * Why a decision event could not be asked, as the warning names it.
	 *
	 * @return array<string, array{string, string}> The decision event class and the reason.
	 */
	public static function unaskableDecisionEvents(): array {
		return [
			'not installed' => ['ShapeFixture\\DoesNotExist', 'integriq or its decision event is not installed'],
			'not an event' => ['ShapeFixture\\NotAnEvent', 'the decision event is not an event'],
			'cannot be built' => ['ShapeFixture\\ThrowingDecision', 'the question failed: boom'],
		];
	}//end unaskableDecisionEvents()

	/**
	 * A decision event that cannot be asked is not dispatched and leaves the recipient unanswered, with the reason.
	 *
	 * @param string $decisionEvent The decision event class, relative to integriq's namespace.
	 * @param string $reason        The reason the warning gives.
	 *
	 * @return void
	 *
	 */
	#[DataProvider('unaskableDecisionEvents')]
	public function testAnUnaskableDecisionEventLeavesTheRecipientUnansweredWithItsReason(string $decisionEvent, string $reason): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['why'] === $reason)
		);

		$client = new IntegriqConsentClient(
			dispatcher: $dispatcher,
			appConfig: $this->createMock(IAppConfig::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
			logger: $logger,
			decisionEvent: $decisionEvent
		);

		$decision = $client->decideOne(
			ask: new ConsentAsk(channel: 'email', category: 'marketing', requiresConsent: true),
			recipient: ['address' => 'a@example.nl']
		);

		self::assertFalse($decision['send']);
	}//end testAnUnaskableDecisionEventLeavesTheRecipientUnansweredWithItsReason()
}//end class
