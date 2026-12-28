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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An event class that is no event, and a handled decision event without decisions,
 * both fail closed.
 */
#[CoversClass(\OCA\Pipelinq\Service\IntegriqConsentClient::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentAsk::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentQuestion::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppId::class)]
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
				.'class HandledWithoutDecision extends \\OCP\\EventDispatcher\\Event {'
				.' public function isHandled(): bool { return true; }'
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
}//end class
