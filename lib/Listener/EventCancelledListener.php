<?php

/**
 * Pipelinq EventCancelledListener.
 *
 * When a campaign event's registration status turns to cancelled, everyone
 * who holds a place or waits for one gets a notice. The mails go out in the
 * deferred job, not in the request that cancelled the event.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/marketing-events/tasks.md#3.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\EventEmailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\EventRegistrationServiceInterface;
use OCA\Pipelinq\Listener\Support\DefersObjectWork;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Notifies the registrations of a campaign event that was cancelled.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/marketing-events/tasks.md#3.1
 */
class EventCancelledListener implements IEventListener, DeferredObjectWork {
	use DefersObjectWork;


	/**
	 * The deferred-work handler key.
	 */
	public const HANDLER_KEY = 'event-cancelled';

	/**
	 * The registration statuses that are told: a place, or waiting for one.
	 */
	private const NOTIFIED = ['confirmed', 'waitlist'];

	/**
	 * Constructor.
	 *
	 * The registration and mail services are resolved from the container in
	 * the deferred run only: this listener runs on every object update of
	 * every app, and building them for the rest is work nobody asked for.
	 *
	 * @param ContainerInterface                $container     Resolves the registration and mail services on first use.
	 * @param IAppConfig                        $appConfig     The event schema id.
	 * @param ListenerDeferralService           $deferral      Defers the mails to a background job.
	 * @param LoggerInterface                   $logger        Logs a notice that could not be sent.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly ListenerDeferralService $deferral,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Defer the notices when an event turns cancelled.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-events/tasks.md#3.1
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$new = $event->getNewObject();
		if ($this->isCampaignEvent(schema: (string)$new->getSchema()) === false) {
			return;
		}

		$was = (string)($event->getOldObject()?->getObject()['signupStatus'] ?? '');
		$uuid = (string)$new->getUuid();
		if ($uuid === '' || self::becameCancelled(was: $was, event: $new->getObject()) === false) {
			return;
		}

		$this->deferObjectWork(uuid: $uuid);
	}//end handle()

	/**
	 * Whether a schema id is the configured campaign event schema.
	 *
	 * @param string $schema The object's schema id.
	 *
	 * @return bool True when the schema is set up and matches.
	 */
	private function isCampaignEvent(string $schema): bool {
		$configured = $this->appConfig->getValueString(AppIdentity::APP_ID, 'campaignEvent_schema', '');

		return $configured !== '' && $schema === $configured;
	}//end isCampaignEvent()

	/**
	 * Whether this save cancelled the event: it is cancelled now and was not before.
	 *
	 * @param string                    $was   The signup status before the save.
	 * @param array<string, mixed>|null $event The event data after the save.
	 *
	 * @return bool True when the event became cancelled.
	 */
	private static function becameCancelled(string $was, ?array $event): bool {
		return $was !== 'cancelled' && self::isCancelled(event: $event) === true;
	}//end becameCancelled()

	/**
	 * Mail everyone with a place or on the waiting list, if the event is still cancelled.
	 *
	 * @param array<string, mixed> $entry The deferred entry (`uuid`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-events/tasks.md#3.1
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$uuid = (string)($entry['uuid'] ?? '');
		if ($uuid === '') {
			return;
		}

		$registrations = $this->container->get(EventRegistrationServiceInterface::class);
		$current = $registrations->event(eventId: $uuid);
		// Re-decided against the event as it is now: one reopened since is not announced as cancelled.
		if ($current === null || self::isCancelled(event: $current) === false) {
			return;
		}

		foreach (self::NOTIFIED as $status) {
			foreach ($registrations->registrationsWithStatus(eventId: $uuid, status: $status) as $registration) {
				$this->notify(event: $current, registration: $registration);
			}
		}
	}//end runDeferredWork()

	/**
	 * Send one notice; a failure is logged and the others still go out.
	 *
	 * @param array<string, mixed> $event        The cancelled event.
	 * @param array<string, mixed> $registration The registration.
	 *
	 * @return void
	 */
	private function notify(array $event, array $registration): void {
		try {
			$this->container->get(EventEmailServiceInterface::class)->sendEventCancelled(event: $event, registration: $registration);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: an event cancellation notice could not be sent',
				['registration' => (string)($registration['uuid'] ?? $registration['id'] ?? ''), 'reason' => $e->getMessage()]
			);
		}
	}//end notify()

	/**
	 * Whether an event's registration status is cancelled.
	 *
	 * @param array<string, mixed>|null $event The event data.
	 *
	 * @return bool
	 */
	private static function isCancelled(?array $event): bool {
		return (string)($event['signupStatus'] ?? '') === 'cancelled';
	}//end isCancelled()
}//end class
