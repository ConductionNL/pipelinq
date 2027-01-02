<?php

/**
 * Pipelinq ActivityService.
 *
 * Service for publishing Pipelinq activity events to the Nextcloud activity stream.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\Activity\IManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Service for publishing Pipelinq activity events.
 *
 * The `setSubject()` call in {@see self::publish()} writes to the Nextcloud
 * Activity stream (`OCP\Activity\IManager`/`IEvent`), which is a distinct
 * surface from notifications. It is intentionally NOT migrated to
 * `x-openregister-notifications`: the annotation runtime emits
 * `nc-notification` channel notifications and does not feed the Activity
 * stream, so replacing this call would silently drop the activity feed.
 * Notification-channel delivery for lifecycle transitions is covered
 * declaratively by the schema annotations (see {@see NotificationService}).
 *
 * @spec openspec/changes/archive/2026-05-31-pipelinq-or-lifecycle-notification/tasks.md#task-3.2
 */
class ActivityService {
	/**
	 * The "created" activity subject per entity type. A type not listed here
	 * has no pipelinq created activity.
	 *
	 * @var array<string, string>
	 */
	private const CREATED_SUBJECTS = [
		'lead' => 'lead_created',
		'ticket' => 'ticket_created',
	];

	/**
	 * Constructor.
	 *
	 * @param IManager $activityManager The activity manager.
	 * @param IUserSession $userSession The user session.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private IManager $activityManager,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish a created event for a lead or request.
	 *
	 * Only the entity types in {@see self::CREATED_SUBJECTS} have a pipelinq
	 * "created" activity. Any other type publishes nothing: a contact used to
	 * fall through to `lead_created` and read "Lead created: " with an empty
	 * name, while OpenRegister already writes "Contact <name> created" for it.
	 *
	 * @param ObjectEventTarget $target The new object: its type, title, id and assignee.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
	 * @spec openspec/specs/notifications-activity/spec.md#requirement-each-object-type-publishes-its-own-created-activity
	 */
	public function publishCreated(ObjectEventTarget $target): void {
		$entityType = $target->entityType;
		$type       = self::CREATED_SUBJECTS[$entityType] ?? null;
		if ($type === null) {
			return;
		}

		$subject = new ActivitySubject(subject: $type, type: 'pipelinq_assignment', parameters: ['title' => $target->title, 'entityType' => $entityType]);
		$object = new ActivityObject(objectType: $entityType, objectId: $target->objectId, affectedUser: $target->affectedUser());
		$this->publish(subject: $subject, object: $object);
	}//end publishCreated()

	/**
	 * Publish an assignment event for a lead or ticket.
	 *
	 * @param ObjectEventTarget $target The object and its new assignee.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
	 */
	public function publishAssigned(ObjectEventTarget $target): void {
		$type = 'lead_assigned';
		if ($target->entityType === 'ticket') {
			$type = 'ticket_assigned';
		}

		$parameters = ['title' => $target->title, 'entityType' => $target->entityType, 'assignee' => $target->assignee];
		$subject = new ActivitySubject(subject: $type, type: 'pipelinq_assignment', parameters: $parameters);
		$object = new ActivityObject(objectType: $target->entityType, objectId: $target->objectId, affectedUser: $target->assignee);
		$this->publish(subject: $subject, object: $object);
	}//end publishAssigned()

	/**
	 * Publish a stage change event for a lead.
	 *
	 * @param ObjectEventTarget $target   The lead: its title, id and assignee.
	 * @param string            $newStage The new stage name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
	 */
	public function publishStageChanged(ObjectEventTarget $target, string $newStage): void {
		$parameters = ['title' => $target->title, 'stage' => $newStage];
		$subject = new ActivitySubject(subject: 'lead_stage_changed', type: 'pipelinq_stage_status', parameters: $parameters);
		$object = new ActivityObject(objectType: 'lead', objectId: $target->objectId, affectedUser: $target->affectedUser());
		$this->publish(subject: $subject, object: $object);
	}//end publishStageChanged()

	/**
	 * Publish a status change event for a ticket.
	 *
	 * @param ObjectEventTarget $target    The ticket: its title, id and assignee.
	 * @param string            $newStatus The new status name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
	 */
	public function publishStatusChanged(ObjectEventTarget $target, string $newStatus): void {
		$parameters = ['title' => $target->title, 'status' => $newStatus];
		$subject = new ActivitySubject(subject: 'ticket_status_changed', type: 'pipelinq_stage_status', parameters: $parameters);
		$object = new ActivityObject(objectType: 'ticket', objectId: $target->objectId, affectedUser: $target->affectedUser());
		$this->publish(subject: $subject, object: $object);
	}//end publishStatusChanged()

	/**
	 * Publish a note added event.
	 *
	 * @param ObjectEventTarget $target The entity the note is on: its type, title, id and assignee.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-timeline-must-capture-all-interaction-types
	 */
	public function publishNoteAdded(ObjectEventTarget $target): void {
		$parameters = ['title' => $target->title, 'entityType' => $target->entityType];
		$subject = new ActivitySubject(subject: 'note_added', type: 'pipelinq_notes', parameters: $parameters);
		$object = new ActivityObject(objectType: $target->entityType, objectId: $target->objectId, affectedUser: $target->affectedUser());
		$this->publish(subject: $subject, object: $object);
	}//end publishNoteAdded()

	/**
	 * Publish a deal won event.
	 *
	 * @param ObjectEventTarget $target The lead: its title, id and assignee.
	 * @param string            $value  The deal value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 */
	public function publishDealWon(ObjectEventTarget $target, string $value): void {
		$this->publish(
			subject: new ActivitySubject(subject: 'lead_won', type: 'pipelinq_deals', parameters: ['title' => $target->title, 'value' => $value]),
			object: new ActivityObject(objectType: 'lead', objectId: $target->objectId, affectedUser: $target->affectedUser())
		);
	}//end publishDealWon()

	/**
	 * Publish a deal lost event.
	 *
	 * @param string $title The lead title.
	 * @param string $objectId The object ID.
	 * @param ?string $affectedUser The affected user or null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-reverse-2026-05-26-be-activity-notify/tasks.md#task-1
	 */
	public function publishDealLost(
		string $title,
		string $objectId,
		?string $affectedUser = null,
	): void {
		$this->publish(
			subject: new ActivitySubject(subject: 'lead_lost', type: 'pipelinq_deals', parameters: ['title' => $title]),
			object: new ActivityObject(objectType: 'lead', objectId: $objectId, affectedUser: $affectedUser)
		);
	}//end publishDealLost()

	/**
	 * Publish a quote sent or accepted, in the Quotes category, in the stream
	 * of one user (the author's own stream when none is named).
	 *
	 * @param array{subject: string, params: array<string, mixed>, quoteId: string} $notice The notice: `subject` is quote_sent or
	 *        quote_accepted, `params` holds the quote number (title) and the lead's title (leadTitle), `quoteId` is the quote id.
	 * @param ?string $affectedUser The user whose stream shows it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
	 */
	public function publishQuoteChange(array $notice, ?string $affectedUser=null): void {
		$texts = [
			'title'     => (string)($notice['params']['title'] ?? ''),
			'leadTitle' => (string)($notice['params']['leadTitle'] ?? ''),
		];
		$this->publish(
			subject: new ActivitySubject(subject: $notice['subject'], type: 'pipelinq_quotes', parameters: $texts),
			object: new ActivityObject(objectType: 'quote', objectId: $notice['quoteId'], affectedUser: $affectedUser)
		);
	}//end publishQuoteChange()

	/**
	 * Publish an activity event.
	 *
	 * @param ActivitySubject $subject What the activity says.
	 * @param ActivityObject  $object  What it is about and who it is addressed to.
	 *
	 * @return void
	 */
	private function publish(ActivitySubject $subject, ActivityObject $object): void {
		try {
			$author = $this->currentAuthor();

			$event = $this->activityManager->generateEvent();
			$event->setApp(AppIdentity::APP_ID)
				->setType($subject->type)
				->setAuthor($author)
				->setTimestamp(time())
				->setSubject(subject: $subject->subject, parameters: $subject->parameters)
				->setObject(objectType: $object->objectType, objectId: (int)$object->objectId, objectName: $subject->parameters['title'] ?? '');

			$recipient = $object->recipient(author: $author);
			if ($recipient !== '') {
				$event->setAffectedUser($recipient);
			}

			$this->activityManager->publish($event);
		} catch (\Exception $e) {
			$this->logger->error(
				'Failed to publish Pipelinq activity',
				['subject' => $subject->subject, 'type' => $subject->type, 'exception' => $e->getMessage()]
			);
		}//end try
	}//end publish()

	/**
	 * The signed-in user's UID, or an empty string when nobody is signed in.
	 *
	 * @return string
	 */
	private function currentAuthor(): string {
		$currentUser = $this->userSession->getUser();
		$author = '';
		if ($currentUser !== null) {
			$author = $currentUser->getUID();
		}

		return $author;
	}//end currentAuthor()
}//end class
