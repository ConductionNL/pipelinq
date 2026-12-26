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
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Listener\Support\ConfiguredSchemaObjectRead;
use OCA\Pipelinq\Service\ActivityService;
use OCA\Pipelinq\Util\StoredReference;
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
	use StoredReference;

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
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly NotificationServiceInterface $notifications,
		private readonly ActivityService $activity,
		private readonly IUserSession $userSession,
		private readonly RegisterResolverServiceInterface $registerResolver,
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
		$lead       = $this->leadOf(quote: $quote);
		$params     = $this->paramsOf(quote: $quote, lead: $lead);
		$notice     = ['subject' => 'quote_'.$now, 'quoteId' => (string)($entity->getUuid() ?? ''), 'params' => $params];
		$assignees  = ['lead' => ($lead['assignee'] ?? null), 'quote' => ($quote['assignee'] ?? null)];
		$recipients = self::recipientsOf(assignees: $assignees, now: $now);
		foreach (array_unique(array_filter($recipients)) as $userId) {
			$this->tell(notice: $notice, userId: $userId);
		}

		$this->tellAuthor(notice: $notice, recipients: $recipients);
	}//end handle()

	/**
	 * The lead a quote belongs to, or an empty array when it has none or it cannot be read.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return array<string, mixed> The lead.
	 */
	private function leadOf(array $quote): array {
		$leadId = self::reference(value: $quote['lead'] ?? null);
		if ($leadId === '') {
			return [];
		}

		return ($this->fetch(uuid: $leadId) ?? []);
	}//end leadOf()

	/**
	 * The notification parameters: the quote's number, its lead's title and who made the change.
	 *
	 * @param array<string, mixed> $quote The quote.
	 * @param array<string, mixed> $lead  Its lead (empty without one).
	 *
	 * @return array{title: string, leadTitle: string, author: string} The parameters.
	 */
	private function paramsOf(array $quote, array $lead): array {
		return [
			'title' => (string)($quote['number'] ?? $quote['title'] ?? ''),
			'leadTitle' => (string)($lead['title'] ?? $quote['title'] ?? ''),
			'author' => (string)($this->userSession->getUser()?->getUID() ?? ''),
		];
	}//end paramsOf()

	/**
	 * Who is told: the lead's assignee, and on acceptance first the quote's assignee.
	 *
	 * @param array{lead: mixed, quote: mixed} $assignees The lead's and the quote's assignee references.
	 * @param string                           $now       'sent' or 'accepted'.
	 *
	 * @return list<string> The user ids, '' for an assignee that is not set.
	 */
	private static function recipientsOf(array $assignees, string $now): array {
		$recipients = [self::reference(value: $assignees['lead'])];
		if ($now === 'accepted') {
			array_unshift($recipients, self::reference(value: $assignees['quote']));
		}

		return $recipients;
	}//end recipientsOf()

	/**
	 * Show the change in one user's activity stream and notify them, unless they made it.
	 *
	 * @param array{subject: string, quoteId: string, params: array{title: string, leadTitle: string, author: string}} $notice The change.
	 * @param string                                                                                                   $userId The user.
	 *
	 * @return void
	 */
	private function tell(array $notice, string $userId): void {
		// Everyone concerned sees it in their activity stream; the person who
		// made the change is not notified about it.
		$this->publish(notice: $notice, userId: $userId);
		if ($userId === $notice['params']['author']) {
			return;
		}

		$this->notifications->sendNotification(
			userId: $userId,
			subject: $notice['subject'],
			parameters: $notice['params'],
			objectType: 'quote',
			objectId: $notice['quoteId']
		);
	}//end tell()

	/**
	 * Show the change in its author's own activity stream when the author was not told already.
	 *
	 * @param array{subject: string, quoteId: string, params: array{title: string, leadTitle: string, author: string}} $notice     The change.
	 * @param list<string>                                                                                             $recipients Who was told.
	 *
	 * @return void
	 */
	private function tellAuthor(array $notice, array $recipients): void {
		$author = $notice['params']['author'];
		if ($author !== '' && in_array($author, $recipients, true) === false) {
			$this->publish(notice: $notice, userId: $author);
		}
	}//end tellAuthor()

	/**
	 * Show the change in one user's activity stream.
	 *
	 * @param array{subject: string, quoteId: string, params: array{title: string, leadTitle: string, author: string}} $notice The change.
	 * @param string                                                                                                   $userId The user.
	 *
	 * @return void
	 */
	private function publish(array $notice, string $userId): void {
		$this->activity->publishQuoteChange(
			subject: $notice['subject'],
			parameters: $notice['params'],
			objectId: $notice['quoteId'],
			affectedUser: $userId
		);
	}//end publish()
}//end class
