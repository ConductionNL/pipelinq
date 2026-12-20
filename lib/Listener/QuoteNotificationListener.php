<?php

/**
 * Pipelinq QuoteNotificationListener.
 *
 * A quote sent (draft -> sent) notifies its lead's assignee, "Quote
 * {quoteNumber} sent for {leadTitle}", unless the assignee sent it; a quote
 * accepted (-> accepted) notifies the quote's assignee and the lead's
 * assignee when that is someone else. Both publish an activity event of the
 * Quotes category in the stream of everyone concerned and of the author.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead;
use OCA\Pipelinq\Service\ActivityService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Notifies the people a sent or accepted quote concerns.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
 */
class QuoteNotificationListener implements IEventListener {
	use ConfiguredSchemaObjectRead;

	/**
	 * The app config key of the lead schema, read by ConfiguredSchemaObjectRead.
	 */
	private const OBJECT_SCHEMA_KEY = 'lead_schema';

	/**
	 * Logged when the quote's lead cannot be read.
	 */
	private const FETCH_FAILURE_MESSAGE = 'Pipelinq: could not read the lead of a sent or accepted quote';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                   $appConfig     The app config.
	 * @param ContainerInterface           $container     The container (OpenRegister's object service).
	 * @param LoggerInterface              $logger        The logger.
	 * @param NotificationServiceInterface $notifications The notification service.
	 * @param ActivityService              $activity      The activity service.
	 * @param IUserSession                 $userSession   The user session.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly NotificationServiceInterface $notifications,
		private readonly ActivityService $activity,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The quote this event moved into `sent` or `accepted`, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return array{0: \OCA\OpenRegister\Db\ObjectEntity, 1: array, 2: string}|null The entity, its data and the new status.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-sent-notification
	 */
	private function sentOrAccepted(Event $event): ?array {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return null;
		}

		$entity = $event->getNewObject();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		$quote = (array)$entity->getObject();
		$old   = (array)($event->getOldObject()?->getObject() ?? []);
		$was   = (string)($old['status'] ?? '');
		$now   = (string)($quote['status'] ?? '');
		if ($was === $now || in_array($now, ['sent', 'accepted'], true) === false) {
			return null;
		}

		return [$entity, $quote, $now];
	}//end sentOrAccepted()

	/**
	 * Notify on a quote's send or acceptance.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-sent-notification
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-accepted-notification
	 */
	#[Override]
	public function handle(Event $event): void {
		$change = $this->sentOrAccepted(event: $event);
		if ($change === null) {
			return;
		}

		[$entity, $quote, $now] = $change;

		$quoteId = (string)($entity->getUuid() ?? '');
		$lead    = [];
		$leadId  = self::reference(value: $quote['lead'] ?? null);
		if ($leadId !== '') {
			$lead = ($this->fetch(uuid: $leadId) ?? []);
		}

		$number    = (string)($quote['number'] ?? $quote['title'] ?? '');
		$leadTitle = (string)($lead['title'] ?? $quote['title'] ?? '');
		$author    = (string)($this->userSession->getUser()?->getUID() ?? '');
		$params    = ['title' => $number, 'leadTitle' => $leadTitle, 'author' => $author];

		$recipients = [self::reference(value: $lead['assignee'] ?? null)];
		if ($now === 'accepted') {
			array_unshift($recipients, self::reference(value: $quote['assignee'] ?? null));
		}

		foreach (array_unique(array_filter($recipients)) as $userId) {
			// Everyone concerned sees it in their activity stream; the person who
			// made the change is not notified about it.
			$this->activity->publishQuoteChange(subject: 'quote_'.$now, parameters: $params, objectId: $quoteId, affectedUser: $userId);
			if ($userId === $author) {
				continue;
			}

			$this->notifications->sendNotification(
				userId: $userId,
				subject: 'quote_'.$now,
				parameters: $params,
				objectType: 'quote',
				objectId: $quoteId
			);
		}

		if ($author !== '' && in_array($author, $recipients, true) === false) {
			$this->activity->publishQuoteChange(subject: 'quote_'.$now, parameters: $params, objectId: $quoteId, affectedUser: $author);
		}
	}//end handle()

	/**
	 * A reference's id or user id: a string as is, an object's id or uuid.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string The id, empty when there is none.
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? '');
		}

		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end reference()
}//end class
