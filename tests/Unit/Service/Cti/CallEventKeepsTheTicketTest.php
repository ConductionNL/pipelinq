<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An `ended` (or `answered`) call event sends only its own fields. They are
 * laid over the stored contact moment, so the save carries the ticket's
 * direction and the call's numbers: a save of the bare fields was refused
 * with "A interaction ticket requires direction." and the call never ended
 * (screen-pop-incoming-call 3.2, found live).
 *
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\Cti\AdapterRegistry;
use OCA\Pipelinq\Service\Cti\CtiAdapterInterface;
use OCA\Pipelinq\Service\Cti\Result\CtiWebhookResult;
use OCA\Pipelinq\Service\CtiContactMatcher;
use OCA\Pipelinq\Service\CtiDispositionService;
use OCA\Pipelinq\Service\CtiService;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that a call event keeps the stored contact moment.
 */
class CallEventKeepsTheTicketTest extends TestCase {
	/**
	 * Saves made on the ticket store, as [ticketType, payload, uuid].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: string|null}>
	 */
	private array $saves = [];

	/**
	 * An ended call saves the stored ticket with the end laid over it.
	 *
	 * @return void
	 */
	public function testAnEndedCallKeepsTheStoredTicket(): void {
		$stored = [
			'ticketType' => 'interaction',
			'title' => 'CTI inbound call',
			'direction' => 'inbound',
			'from_number' => '+31612345678',
			'client' => 'client-1',
		];
		$service = $this->service(event: new CtiWebhookResult(eventType: 'ended', externalCallId: 'call-1', durationSeconds: 42, raw: []), stored: $stored);

		$service->handleWebhook('callvoip', ['event' => 'ended'], '{}', 'sig');

		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		[$type, $payload, $uuid] = $this->saves[0];
		$this->assertSame(expected: 'interaction', actual: $type);
		$this->assertSame(expected: 'cm-1', actual: $uuid);
		$this->assertSame(expected: 'inbound', actual: $payload['direction']);
		$this->assertSame(expected: '+31612345678', actual: $payload['from_number']);
		$this->assertSame(expected: 'client-1', actual: $payload['client']);
		$this->assertSame(expected: 42, actual: $payload['duration_seconds']);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T/', string: $payload['ended_at']);
	}//end testAnEndedCallKeepsTheStoredTicket()

	/**
	 * A contact moment that can no longer be read is saved with the event's fields alone.
	 *
	 * @return void
	 */
	public function testAnUnreadableTicketSavesTheEventFieldsAlone(): void {
		$service = $this->service(event: new CtiWebhookResult(eventType: 'ended', externalCallId: 'call-1', raw: []), stored: null);

		$service->handleWebhook('callvoip', ['event' => 'ended'], '{}', 'sig');

		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		$this->assertSame(expected: ['ended_at', 'duration_seconds', 'ticketType'], actual: array_keys($this->saves[0][1]));
	}//end testAnUnreadableTicketSavesTheEventFieldsAlone()

	/**
	 * A CtiService whose call contact moment `cm-1` is stored as given.
	 *
	 * @param CtiWebhookResult          $event  The parsed event.
	 * @param array<string, mixed>|null $stored The stored contact moment, or null when it cannot be read.
	 *
	 * @return CtiService
	 */
	private function service(CtiWebhookResult $event, ?array $stored): CtiService {
		$adapter = $this->createMock(originalClassName: CtiAdapterInterface::class);
		$adapter->method('verifyWebhookSignature')->willReturn(true);
		$adapter->method('handleInboundWebhook')->willReturn($event);
		$registry = $this->createMock(originalClassName: AdapterRegistry::class);
		$registry->method('get')->willReturn($adapter);

		$entity = null;
		if ($stored !== null) {
			$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
			$entity->method('jsonSerialize')->willReturn($stored + ['@self' => ['id' => 'cm-1'], 'id' => 'cm-1']);
			$entity->method('getObject')->willReturn($stored);
		}

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturn($entity);

		$tickets = $this->createMock(originalClassName: TicketService::class);
		$tickets->method('isConfigured')->willReturn(true);
		$tickets->method('findByType')->willReturn([['id' => 'cm-1']]);
		$tickets->method('getObjectService')->willReturn($objects);
		$tickets->method('getRegisterId')->willReturn('27');
		$tickets->method('getSchemaId')->willReturn('68');
		$tickets->method('save')->willReturnCallback(
			function (string $ticketType, array $payload, ?string $uuid = null): object {
				$this->saves[] = [$ticketType, $payload + ['ticketType' => $ticketType], $uuid];
				return (object)$payload;
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn(new PassThroughSystemAccount());

		return new CtiService(
			container: $container,
			appConfig: $appConfig,
			adapterRegistry: $registry,
			phoneNormaliser: new PhoneNormaliser(appConfig: $appConfig, logger: $this->createMock(originalClassName: LoggerInterface::class)),
			contactMatcher: $this->createMock(originalClassName: CtiContactMatcher::class),
			dispositionService: $this->createMock(originalClassName: CtiDispositionService::class),
			ticketService: $tickets,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()
}//end class
