<?php

/**
 * Pipelinq ActivityItemNormalizer.
 *
 * Turns a row of one timeline source (a contact moment ticket, a task, a mail
 * or calendar link, a note, a WhatsApp/SMS message) into the unified activity
 * item the timeline returns, with its author's display name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-activity-events-must-cover-all-entity-types
 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-names-authors-by-display-name
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTime;
use OCA\Pipelinq\Service\Support\NonEmptyString;
use OCP\IDateTimeFormatter;
use OCP\IUserManager;
use Throwable;

/**
 * Normalises timeline source rows into activity items.
 *
 * @spec openspec/specs/activity-timeline/spec.md#requirement-activity-events-must-cover-all-entity-types
 */
class ActivityItemNormalizer {
	use NonEmptyString;

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves an author's display name.
	 * @param IDateTimeFormatter $dateTimeFormatter Writes a booking's time in the reader's language.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IDateTimeFormatter $dateTimeFormatter,
	) {
	}//end __construct()

	/**
	 * Normalise a raw row into the unified activity item shape. Every item
	 * carries `userName`, its author's display name (the user id when the user
	 * is unknown).
	 *
	 * @param array{type: string, object: array<string,mixed>} $source The source-type key
	 *        (interaction|task|emailLink|calendarLink|note|message) and the raw row.
	 * @param ActivityOrigin $origin The originating entity type and id, for back-reference.
	 *
	 * @return array<string,mixed>|null The normalised item, or null if it should be skipped.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-names-authors-by-display-name
	 */
	public function normalize(array $source, ActivityOrigin $origin): ?array {
		$item = $this->normalizeBySource(source: $source, origin: $origin);
		return $this->withUserName(item: $item);
	}//end normalize()

	/**
	 * The item with its author's display name as `userName`, unless it already carries one.
	 *
	 * @param array<string,mixed>|null $item The normalised item, or null.
	 *
	 * @return array<string,mixed>|null The item, or null when it was skipped.
	 */
	private function withUserName(?array $item): ?array {
		if ($item === null) {
			return null;
		}

		$item['userName'] ??= $this->displayName(userId: $item['user']);
		return $item;
	}//end withUserName()

	/**
	 * The display name of a user, the id itself when the user is unknown.
	 *
	 * @param string|null $userId The user id.
	 *
	 * @return string|null The display name, or null without a user.
	 */
	private function displayName(?string $userId): ?string {
		if ($userId === null) {
			return null;
		}

		return $this->userManager->get($userId)?->getDisplayName() ?? $userId;
	}//end displayName()

	/**
	 * Normalise a raw note (a comment on the record) into an activity item.
	 *
	 * @param array<string,mixed> $note The note as NotesService reads it.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-lists-notes-and-messages
	 */
	private function normalizeNote(array $note, ActivityOrigin $origin): array {
		return [
			'type' => 'note',
			'id' => (string)($note['id'] ?? ''),
			'title' => (string)($note['message'] ?? ''),
			'description' => '',
			'date' => $this->stringOrNull(value: ($note['timestamp'] ?? null)),
			'user' => $this->stringOrNull(value: ($note['authorId'] ?? null)),
			'userName' => $this->stringOrNull(value: ($note['authorName'] ?? null)),
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [],
		];
	}//end normalizeNote()

	/**
	 * Normalise a raw WhatsApp/SMS message into an activity item.
	 *
	 * @param array<string,mixed> $message The channelMessage object.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-lists-notes-and-messages
	 */
	private function normalizeMessage(array $message, ActivityOrigin $origin): array {
		return [
			'type' => 'message',
			'id' => (string)($message['id'] ?? $message['uuid'] ?? ''),
			'title' => (string)($message['body'] ?? ''),
			'description' => '',
			'date' => $this->stringOrNull(value: ($message['sentAt'] ?? null)),
			'user' => null,
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'channel' => $this->stringOrNull(value: ($message['channel'] ?? null)),
				'direction' => $this->stringOrNull(value: ($message['direction'] ?? null)),
				'deliveryStatus' => $this->stringOrNull(value: ($message['deliveryStatus'] ?? null)),
			],
		];
	}//end normalizeMessage()

	/**
	 * Normalise an appointment booking into a calendar activity. It is dated
	 * the day it was booked; its title is the booking's subject (else its
	 * service's name) and the appointment's time.
	 *
	 * @param array<string,mixed> $booking The appointmentBooking object, with `serviceName`.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 *
	 * @spec openspec/specs/activity-timeline/spec.md#requirement-the-timeline-lists-bookings-and-linked-mail
	 */
	private function normalizeBooking(array $booking, ActivityOrigin $origin): array {
		$subject = $this->stringOrNull(value: ($booking['subject'] ?? $booking['title'] ?? $booking['serviceName'] ?? null));
		$startAt = $this->stringOrNull(value: ($booking['startAt'] ?? null));
		$bookedAt = $this->stringOrNull(value: ($booking['statusHistory'][0]['changedAt'] ?? null)) ?? $startAt;
		$bookedOn = null;
		if ($bookedAt !== null) {
			$bookedOn = substr($bookedAt, 0, 10);
		}

		return [
			'type' => 'calendar',
			'id' => (string)($booking['id'] ?? $booking['uuid'] ?? ''),
			'title' => implode(', ', array_filter([$subject, $this->formatMoment(moment: $startAt)])),
			'description' => '',
			'date' => $bookedOn,
			'user' => null,
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'startAt' => $startAt,
				'status' => $this->stringOrNull(value: ($booking['status'] ?? null)),
			],
		];
	}//end normalizeBooking()

	/**
	 * A moment as date and time in the reader's language, or null.
	 *
	 * @param string|null $moment An ISO 8601 moment.
	 *
	 * @return string|null The written moment.
	 */
	private function formatMoment(?string $moment): ?string {
		if ($moment === null) {
			return null;
		}

		try {
			return $this->dateTimeFormatter->formatDateTime(new DateTime($moment), 'long', 'short');
		} catch (Throwable) {
			return $moment;
		}
	}//end formatMoment()

	/**
	 * Normalise a raw object of one source into the unified activity item shape.
	 *
	 * @param array{type: string, object: array<string,mixed>} $source The internal source-type key and the raw object array.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed>|null The normalised item, or null if it should be skipped.
	 */
	private function normalizeBySource(array $source, ActivityOrigin $origin): ?array {
		$object = $source['object'];
		return match ($source['type']) {
			'interaction' => $this->normalizeInteraction(object: $object, origin: $origin),
			'task' => $this->normalizeTask(object: $object, origin: $origin),
			'emailLink' => $this->normalizeEmailLink(object: $object, origin: $origin),
			'calendarLink' => $this->normalizeCalendarLink(object: $object, origin: $origin),
			'note' => $this->normalizeNote(note: $object, origin: $origin),
			'message' => $this->normalizeMessage(message: $object, origin: $origin),
			'booking' => $this->normalizeBooking(booking: $object, origin: $origin),
			'linkedEmail' => $this->normalizeLinkedEmail(object: $object, origin: $origin),
			'leafEvent' => $this->normalizeLeafEvent(event: $object, origin: $origin),
			default => null,
		};
	}//end normalizeBySource()

	/**
	 * Normalise a contact moment ticket (a worklog when its channel is worklog) into an activity item.
	 *
	 * @param array<string,mixed> $object The raw row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 */
	private function normalizeInteraction(array $object, ActivityOrigin $origin): array {
		$id = (string)($object['id'] ?? $object['uuid'] ?? '');

		// Ticket field names (unify-ticket-supertype): subject -> title,
		// summary -> description, contactedAt -> occurredAt, agent -> assignee.
		$channel = (string)($object['channel'] ?? '');
		return [
			'type' => $this->interactionType(channel: $channel),
			'id' => $id,
			'title' => (string)($object['title'] ?? $object['description'] ?? ''),
			'description' => (string)($object['description'] ?? ''),
			'date' => $this->stringOrNull(value: ($object['occurredAt'] ?? null)),
			'user' => $this->stringOrNull(value: ($object['assignee'] ?? null)),
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => $this->interactionMetadata(object: $object, channel: $channel),
		];
	}//end normalizeInteraction()

	/**
	 * The activity type of a contact moment: a worklog on the worklog channel, else an interaction.
	 *
	 * @param string $channel The channel the contact moment was held on.
	 *
	 * @return string The activity type.
	 */
	private function interactionType(string $channel): string {
		if ($channel === 'worklog') {
			return 'worklog';
		}

		return 'interaction';
	}//end interactionType()

	/**
	 * The channel, direction, duration and outcome of an interaction.
	 *
	 * @param array<string, mixed> $object  The interaction object.
	 * @param string               $channel The channel it was held on.
	 *
	 * @return array<string, string|null> The metadata.
	 */
	private function interactionMetadata(array $object, string $channel): array {
		return [
			'channel' => $channel,
			'direction' => $this->stringOrNull(value: ($object['direction'] ?? null)),
			'duration' => $this->stringOrNull(value: ($object['duration'] ?? null)),
			'outcome' => $this->stringOrNull(value: ($object['outcome'] ?? null)),
		];
	}//end interactionMetadata()

	/**
	 * Normalise a CRM task into an activity item.
	 *
	 * @param array<string,mixed> $object The raw row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 */
	private function normalizeTask(array $object, ActivityOrigin $origin): array {
		$id = (string)($object['id'] ?? $object['uuid'] ?? '');

		return [
			'type' => 'task',
			'id' => $id,
			'title' => (string)($object['subject'] ?? $object['title'] ?? ''),
			'description' => (string)($object['description'] ?? ''),
			'date' => $this->stringOrNull(value: ($object['deadline'] ?? $object['createdAt'] ?? null)),
			'user' => $this->stringOrNull(value: ($object['assigneeUserId'] ?? null)),
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'status' => $this->stringOrNull(value: ($object['status'] ?? null)),
				'priority' => $this->stringOrNull(value: ($object['priority'] ?? null)),
			],
		];
	}//end normalizeTask()

	/**
	 * Normalise an email link row into an activity item.
	 *
	 * @param array<string,mixed> $object The raw row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 */
	private function normalizeEmailLink(array $object, ActivityOrigin $origin): array {
		$id = (string)($object['id'] ?? $object['uuid'] ?? '');

		return [
			'type' => 'email',
			'id' => $id,
			'title' => (string)($object['subject'] ?? ''),
			'description' => (string)($object['sender'] ?? ''),
			'date' => $this->stringOrNull(value: ($object['date'] ?? null)),
			'user' => null,
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'direction' => $this->stringOrNull(value: ($object['direction'] ?? null)),
				'messageId' => $this->stringOrNull(value: ($object['messageId'] ?? null)),
			],
		];
	}//end normalizeEmailLink()

	/**
	 * Normalise a calendar link row into an activity item.
	 *
	 * @param array<string,mixed> $object The raw row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 */
	private function normalizeCalendarLink(array $object, ActivityOrigin $origin): array {
		$id = (string)($object['id'] ?? $object['uuid'] ?? '');

		return [
			'type' => 'calendar',
			'id' => $id,
			'title' => (string)($object['title'] ?? $object['subject'] ?? ''),
			'description' => (string)($object['notes'] ?? $object['description'] ?? ''),
			'date' => $this->stringOrNull(value: ($object['startDate'] ?? null)),
			'user' => null,
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'endDate' => $this->stringOrNull(value: ($object['endDate'] ?? null)),
				'location' => $this->stringOrNull(value: ($object['location'] ?? null)),
				'uid' => $this->stringOrNull(value: ($object['eventUid'] ?? $object['uid'] ?? null)),
			],
		];
	}//end normalizeCalendarLink()

	/**
	 * Normalise an event read through the calendar leaf into an appointment item.
	 *
	 * A past event is completed activity, a future one scheduled. The item
	 * carries the event UID, which the timeline dedupes on.
	 *
	 * @param array<string,mixed> $event The leaf's event row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed>|null The activity item, or null for an event without a UID.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-leaf-linked-events-appear-on-the-record-timeline
	 */
	private function normalizeLeafEvent(array $event, ActivityOrigin $origin): ?array {
		$uid = $this->stringOrNull(value: ($event['uid'] ?? null));
		if ($uid === null) {
			return null;
		}

		$start = $this->stringOrNull(value: ($event['dtstart'] ?? null));

		return [
			'type' => 'calendar',
			'id' => $uid,
			'title' => (string)($event['summary'] ?? ''),
			'description' => (string)($event['description'] ?? ''),
			'date' => $start,
			'user' => null,
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => $this->leafEventMetadata(event: $event, uid: $uid),
		];
	}//end normalizeLeafEvent()

	/**
	 * `completed` for an event that started in the past, else `scheduled`.
	 *
	 * @param string|null $start The event start.
	 *
	 * @return string The status.
	 */
	private function leafEventStatus(string|null $start): string {
		$status = 'scheduled';
		if ($start !== null && strtotime($start) !== false && strtotime($start) < time()) {
			$status = 'completed';
		}

		return $status;
	}//end leafEventStatus()

	/**
	 * The calendar-leaf metadata of an event.
	 *
	 * @param array<string, mixed> $event The leaf event.
	 * @param string $uid The event uid.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function leafEventMetadata(array $event, string $uid): array {
		return [
			'uid' => $uid,
			'source' => 'calendar-leaf',
			'status' => $this->leafEventStatus(start: $this->stringOrNull(value: ($event['dtstart'] ?? null))),
			'endDate' => $this->stringOrNull(value: ($event['dtend'] ?? null)),
			'location' => $this->stringOrNull(value: ($event['location'] ?? null)),
		];
	}//end leafEventMetadata()

	/**
	 * Normalise an email linked through OpenRegister's reader into an activity item.
	 *
	 * @param array<string,mixed> $object The raw row.
	 * @param ActivityOrigin $origin The originating entity, for back-reference.
	 *
	 * @return array<string,mixed> The activity item.
	 */
	private function normalizeLinkedEmail(array $object, ActivityOrigin $origin): array {
		return [
			'type' => 'email',
			'id' => (string)($object['id'] ?? ''),
			'title' => (string)($object['subject'] ?? ''),
			'description' => (string)($object['sender'] ?? ''),
			'date' => $this->stringOrNull(value: ($object['mailDate'] ?? $object['linkedAt'] ?? null)),
			'user' => $this->stringOrNull(value: ($object['linkedBy'] ?? null)),
			'entityType' => $origin->entityType,
			'entityId' => $origin->entityId,
			'metadata' => [
				'mailAccountId' => $object['mailAccountId'] ?? null,
				'mailMessageId' => $object['mailMessageId'] ?? null,
			],
		];
	}//end normalizeLinkedEmail()
}//end class
