<?php

/**
 * Pipelinq Notifier.
 *
 * Notifier for preparing Pipelinq notification messages.
 *
 * @category Notification
 * @package  OCA\Pipelinq\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Notification;

use DateTime;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;
use Override;

/**
 * Notifier for Pipelinq notifications.
 *
 * @spec openspec/specs/notifications-activity/spec.md
 */
class Notifier implements INotifier {
	/**
	 * The handler group of every subject this notifier renders.
	 *
	 * @var array<string, string>
	 */
	private const SUBJECT_GROUPS = [
		'lead_assigned' => 'assignment',
		'request_assigned' => 'assignment',
		'ticket_assigned' => 'assignment',
		'ticket_reassigned_away' => 'assignment',
		'task_assigned' => 'assignment',
		'task_reassigned' => 'assignment',
		'lead_lost' => 'assignment',
		'task_completed' => 'task',
		'task_expired' => 'task',
		'followup_event_upcoming' => 'reminder',
		'followup_task_due' => 'reminder',
		'lead_stage_changed' => 'change',
		'request_status_changed' => 'change',
		'ticket_status_changed' => 'change',
		'note_added' => 'change',
		'lead_won' => 'change',
		'quote_sent' => 'quote',
		'quote_accepted' => 'quote',
		'quote_expired' => 'quote',
		'quote_expiring' => 'quote',
		'forecast_snapshot_partial_failure' => 'system',
		'wip_sync_failed' => 'system',
		'billing_handoff_failed' => 'system',
		'export_job_switched_off' => 'system',
		'export_mail_delivery_failed' => 'system',
		'pipeline_value_drop' => 'system',
		'social_share_requested' => 'social',
		'social_relink_needed' => 'social',
		'competitor_page_changed' => 'watch',
		'full_export_ready' => 'export',
		'full_export_failed' => 'export',
	];

	/**
	 * Subjects that open a page of their own rather than the object they name.
	 *
	 * @var array<string, string>
	 */
	private const SUBJECT_PAGES = [
		'competitor_page_changed' => 'marketing/competitors',
		'pipeline_value_drop' => 'pipeline',
	];

	/**
	 * The route path of an object type whose page is not at `#/<type>s/<id>`.
	 *
	 * @var array<string, string>
	 */
	private const OBJECT_PATHS = [
		'exportJob' => 'export/jobs',
	];

	/**
	 * Constructor.
	 *
	 * @param IFactory $l10nFactory The l10n factory.
	 * @param IURLGenerator $urlGenerator The URL generator.
	 */
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Get the notifier ID.
	 *
	 * @return string The notifier ID.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 */
	#[Override]
	public function getID(): string {
		return AppIdentity::APP_ID;
	}//end getID()

	/**
	 * Get the notifier name.
	 *
	 * @return string The notifier name.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 */
	#[Override]
	public function getName(): string {
		return $this->l10nFactory->get(AppIdentity::APP_ID)->t('Pipelinq');
	}//end getName()

	/**
	 * Prepare a notification for display.
	 *
	 * @param INotification $notification The notification to prepare.
	 * @param string $languageCode The language code.
	 *
	 * @return INotification The prepared notification.
	 *
	 * @spec openspec/specs/notifications-activity/spec.md
	 */
	#[Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== AppIdentity::APP_ID) {
			throw new UnknownNotificationException();
		}

		$l = $this->l10nFactory->get(AppIdentity::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();

		$this->applyNotificationSubject(
			notification: $notification,
			context: ['l' => $l, 'params' => $params]
		);

		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(appName: AppIdentity::APP_ID, file: 'app-dark.svg')));
		$notification->setLink($this->linkFor(notification: $notification, params: $params));

		return $notification;
	}//end prepare()

	/**
	 * Where the notification opens: a ready export's archive in Files, else the page of its subject or object.
	 *
	 * @param INotification        $notification The notification.
	 * @param array<string, mixed> $params       Its subject parameters.
	 *
	 * @return string
	 */
	private function linkFor(INotification $notification, array $params): string {
		$fileId = (string)($params['fileId'] ?? '');
		if ($notification->getSubject() === 'full_export_ready' && $fileId !== '') {
			// The archive itself, opened in Files (data-portability REQ-DPE-002).
			return $this->urlGenerator->linkToRouteAbsolute('files.viewcontroller.showFile', ['fileid' => $fileId]);
		}

		return $this->pageLink(notification: $notification);
	}//end linkFor()

	/**
	 * The app page of the notification's subject, or else of its object.
	 *
	 * @param INotification $notification The notification.
	 *
	 * @return string
	 */
	private function pageLink(INotification $notification): string {
		$baseUrl = $this->urlGenerator->linkToRouteAbsolute('pipelinq.dashboard.page');
		$objectType = $notification->getObjectType();
		$objectPath = '#/' . (self::OBJECT_PATHS[$objectType] ?? $objectType . 's') . '/' . $notification->getObjectId();
		if (isset(self::SUBJECT_PAGES[$notification->getSubject()]) === true) {
			$objectPath = self::SUBJECT_PAGES[$notification->getSubject()];
			$baseUrl    = rtrim($baseUrl, '/') . '/';
		}

		return $baseUrl . $objectPath;
	}//end pageLink()

	/**
	 * Apply the subject text to a notification based on its subject type.
	 *
	 * @param INotification $notification The notification.
	 * @param array{l: object, params: array<string, mixed>} $context The l10n translator and the subject parameters.
	 *
	 * @return void
	 *
	 * @throws UnknownNotificationException If the subject is not recognized.
	 */
	private function applyNotificationSubject(INotification $notification, array $context): void {
		$title = $context['params']['title'] ?? '';
		$context += [
			'title' => $title,
			'richParams' => $this->buildRichParams(notification: $notification, title: $title),
		];

		match (self::SUBJECT_GROUPS[$notification->getSubject()] ?? null) {
			'assignment' => $this->applyAssignmentSubject(notification: $notification, context: $context),
			'task' => $this->applyTaskSubject(notification: $notification, context: $context),
			'reminder' => $this->applyReminderSubject(notification: $notification, context: $context),
			'change' => $this->applyChangeSubject(notification: $notification, context: $context),
			'system' => $this->applySystemSubject(notification: $notification, context: $context),
			'social' => $this->applySocialSubject(notification: $notification, context: $context),
			'watch' => $this->applyWatchSubject(notification: $notification, context: $context),
			'export' => $this->applyExportSubject(notification: $notification, context: $context),
			'quote' => $this->applyQuoteSubject(notification: $notification, context: $context),
			default => throw new UnknownNotificationException(),
		};
	}//end applyNotificationSubject()

	/**
	 * Build rich parameters for a notification.
	 *
	 * @param INotification $notification The notification.
	 * @param string $title The entity title.
	 *
	 * @return array The rich parameters.
	 */
	private function buildRichParams(INotification $notification, string $title): array {
		return [
			'title' => [
				'type' => 'highlight',
				'id' => $notification->getObjectId(),
				'name' => $title,
			],
		];
	}//end buildRichParams()

	/**
	 * An item assigned, reassigned or lost: the title in both subjects.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applyAssignmentSubject(INotification $notification, array $context): void {
		$texts = $this->assignmentTexts(subject: $notification->getSubject(), context: $context);

		$this->setSubjects(notification: $notification, subject: [...$texts, $context['richParams']]);

		if (in_array($notification->getSubject(), ['task_assigned', 'task_reassigned'], true) === true) {
			$this->applyTaskAssignmentMessage(notification: $notification, l: $context['l'], params: (array)$context['params']);
		}
	}//end applyAssignmentSubject()

	/**
	 * The plain and the rich subject of an item assigned, reassigned or lost.
	 *
	 * @param string $subject The notification subject.
	 * @param array<string, mixed> $context The translator (`l`), the parameters and the title.
	 *
	 * @return array{0: string, 1: string} The plain and the rich subject.
	 */
	private function assignmentTexts(string $subject, array $context): array {
		['l' => $l, 'title' => $title] = $context;
		return match ($subject) {
			'lead_assigned' => [$l->t('Lead assigned: %s', [$title]), $l->t('Lead assigned: {title}')],
			'request_assigned' => [$l->t('Request assigned: %s', [$title]), $l->t('Request assigned: {title}')],
			'ticket_assigned' => [$l->t('Ticket assigned: %s', [$title]), $l->t('Ticket assigned: {title}')],
			'ticket_reassigned_away' => $this->reassignedAwayTexts(l: $l, params: (array)$context['params']),
			'task_assigned' => [$l->t('Task assigned: %s', [$title]), $l->t('Task assigned: {title}')],
			'task_reassigned' => [$l->t('Task reassigned to you: %s', [$title]), $l->t('Task reassigned to you: {title}')],
			default => [$l->t('Deal lost: %s', [$title]), $l->t('Deal lost: {title}')],
		};
	}//end assignmentTexts()

	/**
	 * The texts of a request that moved to a colleague: plain, and with the title as a link.
	 *
	 * @param IL10N $l The translator.
	 * @param array<string, mixed> $params The notification's parameters; `newAssignee` is who has the request now.
	 *
	 * @return array{0: string, 1: string} The plain and the rich subject.
	 */
	private function reassignedAwayTexts(IL10N $l, array $params): array {
		$newAssignee = (string)($params['newAssignee'] ?? '');

		return [
			$l->t('Request \'%1$s\' has been reassigned to %2$s', [(string)($params['title'] ?? ''), $newAssignee]),
			str_replace('{newAssignee}', $newAssignee, $l->t('Request \'{title}\' has been reassigned to {newAssignee}')),
		];
	}//end reassignedAwayTexts()

	/**
	 * The message of a task assigned or reassigned: its deadline and, when
	 * it is about a client, the client's name. None when neither is known.
	 *
	 * @param INotification        $notification The notification.
	 * @param IL10N                $l            The translator.
	 * @param array<string, mixed> $params       The notification's parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
	 */
	private function applyTaskAssignmentMessage(INotification $notification, IL10N $l, array $params): void {
		$parts    = [];
		$deadline = (string)($params['deadline'] ?? '');
		if ($deadline !== '') {
			$parts[] = $l->t('Deadline: %s', [$this->readableDeadline(l: $l, deadline: $deadline)]);
		}

		$client = trim((string)($params['client'] ?? ''));
		if ($client !== '') {
			$parts[] = $l->t('Client: %s', [$client]);
		}

		if ($parts !== []) {
			$notification->setParsedMessage(implode(' · ', $parts));
		}
	}//end applyTaskAssignmentMessage()

	/**
	 * A task deadline as the reader's language writes a date and time; the
	 * stored text when it is not a date.
	 *
	 * @param IL10N  $l        The translator.
	 * @param string $deadline The stored deadline (ISO 8601).
	 *
	 * @return string The deadline to show.
	 *
	 * @spec openspec/specs/callback-management/spec.md#requirement-task-notification-integration
	 */
	private function readableDeadline(IL10N $l, string $deadline): string {
		try {
			// Nextcloud formats a \DateTime; anything else is read as a timestamp (0 for an object).
			$formatted = $l->l('datetime', new DateTime($deadline), ['width' => 'short']);
		} catch (\Exception $e) {
			return $deadline;
		}

		if (is_string($formatted) === true) {
			return $formatted;
		}

		return $deadline;
	}//end readableDeadline()

	/**
	 * A follow-up reminder: a meeting linked to a lead starts soon, or a follow-up task falls due.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-follow-up-reminders-driven-by-the-calendar-leaf
	 */
	private function applyReminderSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		if ($notification->getSubject() === 'followup_event_upcoming') {
			$notification->setParsedSubject(
				$l->t('Upcoming meeting for %1$s: %2$s at %3$s', [$params['lead'] ?? '', $title, $params['start'] ?? ''])
			);
			$notification->setRichSubject(subject: $l->t('Upcoming meeting: {title}'), parameters: $context['richParams']);
			return;
		}

		$notification->setParsedSubject($l->t('Follow-up due: %1$s (deadline: %2$s)', [$title, $params['deadline'] ?? '']));
		$notification->setRichSubject(subject: $l->t('Follow-up due: {title}'), parameters: $context['richParams']);
	}//end applyReminderSubject()

	/**
	 * A task completed (with its result) or expired (with its deadline).
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applyTaskSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		if ($notification->getSubject() === 'task_completed') {
			$notification->setParsedSubject($l->t('Task completed: %1$s (%2$s)', [$title, $params['resultText'] ?? '']));
			$notification->setRichSubject(subject: $l->t('Task completed: {title}'), parameters: $context['richParams']);
			// The bell shows the rich subject, so the result is the message.
			$result = trim((string)($params['resultText'] ?? ''));
			if ($result !== '') {
				$notification->setParsedMessage($l->t('Result: %s', [$result]));
			}

			return;
		}

		$notification->setParsedSubject($l->t('Task expired: %1$s (deadline: %2$s)', [$title, $params['deadline'] ?? '']));
		$notification->setRichSubject(subject: $l->t('Task expired: {title}'), parameters: $context['richParams']);
		$deadline = (string)($params['deadline'] ?? '');
		if ($deadline !== '') {
			$notification->setParsedMessage($l->t('Deadline: %s', [$this->readableDeadline(l: $l, deadline: $deadline)]));
		}
	}//end applyTaskSubject()

	/**
	 * A lead moved stage or was won, a request changed status, a note was added.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applyChangeSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		$stage = $params['stage'] ?? '';
		$status = $params['status'] ?? '';
		$type = $params['entityType'] ?? 'item';
		$value = $params['value'] ?? '';
		$texts = match ($notification->getSubject()) {
			'lead_stage_changed' => [$l->t('Lead %1$s moved to %2$s', [$title, $stage]), $l->t('{title} moved to %1$s', [$stage])],
			'request_status_changed' => [$l->t('Request %1$s: %2$s', [$title, $status]), $l->t('{title}: %1$s', [$status])],
			'ticket_status_changed' => [$l->t('Ticket %1$s: %2$s', [$title, $status]), $l->t('{title}: %1$s', [$status])],
			'note_added' => [$l->t('New note on %1$s: %2$s', [$type, $title]), $l->t('New note on %1$s: {title}', [$type])],
			default => [$l->t('Deal won: %1$s (EUR %2$s)', [$title, $value]), $l->t('Deal won: {title} (EUR %1$s)', [$value])],
		};

		$this->setSubjects(notification: $notification, subject: [...$texts, $context['richParams']]);
	}//end applyChangeSubject()

	/**
	 * A quote sent or accepted: "Quote {quoteNumber} sent for {leadTitle}".
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
	 */
	private function applyQuoteSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		$lead = (string)($params['leadTitle'] ?? '');
		$texts = match ($notification->getSubject()) {
			'quote_sent' => [$l->t('Quote %1$s sent for %2$s', [$title, $lead]), $l->t('Quote {title} sent for %1$s', [$lead])],
			'quote_expired' => [$l->t('Quote %1$s has expired', [$title]), $l->t('Quote {title} has expired')],
			'quote_expiring' => self::expiringSubject(l: $l, title: $title, days: (int)($params['days'] ?? 0)),
			default => [$l->t('Quote %1$s accepted for %2$s', [$title, $lead]), $l->t('Quote {title} accepted for %1$s', [$lead])],
		};

		$this->setSubjects(notification: $notification, subject: [...$texts, $context['richParams']]);
	}//end applyQuoteSubject()

	/**
	 * Set the parsed and the rich subject of a notification.
	 *
	 * @param INotification $notification The notification.
	 * @param array{0: string, 1: string, 2: array<string, mixed>} $subject The parsed subject, the rich subject and its parameters.
	 *
	 * @return void
	 */
	private function setSubjects(INotification $notification, array $subject): void {
		$notification->setParsedSubject($subject[0]);
		$notification->setRichSubject(subject: $subject[1], parameters: $subject[2]);
	}//end setSubjects()

	/**
	 * "Quote {number} expires in {days} days", plural-aware.
	 *
	 * @param \OCP\IL10N $l     The translator.
	 * @param string      $title The quote number.
	 * @param int         $days  Days left.
	 *
	 * @return array{0: string, 1: string} The parsed and the rich subject.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-expiry-warning
	 */
	private static function expiringSubject(\OCP\IL10N $l, string $title, int $days): array {
		return [
			$l->n('Quote %1$s expires in %2$s day', 'Quote %1$s expires in %2$s days', $days, [$title, $days]),
			$l->n('Quote {title} expires in %1$s day', 'Quote {title} expires in %1$s days', $days, [$days]),
		];
	}//end expiringSubject()

	/**
	 * A background job reporting a failure: forecast snapshots, WIP sync,
	 * billing handoff, an export job switched off.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applySystemSubject(INotification $notification, array $context): void {
		match ($notification->getSubject()) {
			'forecast_snapshot_partial_failure' => $this->applyForecastPartialFailureSubject(notification: $notification, context: $context),
			'wip_sync_failed' => $this->applyWipSyncFailedSubject(notification: $notification, context: $context),
			'export_job_switched_off' => $this->applyExportSwitchOffSubject(notification: $notification, context: $context),
			'export_mail_delivery_failed' => $this->applyExportMailFailedSubject(notification: $notification, context: $context),
			'pipeline_value_drop' => $this->applyPipelineValueDropSubject(notification: $notification, context: $context),
			default => $this->applyBillingHandoffFailedSubject(notification: $notification, context: $context),
		};
	}//end applySystemSubject()

	/**
	 * Some forecast snapshots could not be generated for a period.
	 *
	 * @param INotification        $notification The notification.
	 * @param array<string, mixed> $context      The translator (`l`) and the parameters.
	 *
	 * @return void
	 */
	private function applyForecastPartialFailureSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params] = $context;
		$notification->setParsedSubject($l->t('Forecast snapshot job: partial failure for %1$s', [(string)($params['period'] ?? '')]));
		$notification->setParsedMessage($l->t('Some forecast snapshots could not be generated: %1$s', [(string)($params['errors'] ?? '')]));
	}//end applyForecastPartialFailureSubject()

	/**
	 * A time entry could not be synced to shillinq's WIP.
	 *
	 * @param INotification        $notification The notification.
	 * @param array<string, mixed> $context      The translator (`l`) and the parameters.
	 *
	 * @return void
	 */
	private function applyWipSyncFailedSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params] = $context;
		$title = (string)($params['title'] ?? '');
		$notification->setParsedSubject($l->t('WIP sync failed for time entry %1$s', [$title]));
		$richParams = $this->buildRichParams(notification: $notification, title: $title);
		$notification->setRichSubject($l->t('WIP sync failed for time entry {title}'), $richParams);
	}//end applyWipSyncFailedSubject()

	/**
	 * A shillinq time-intake batch could not be delivered (every other system subject).
	 *
	 * @param INotification        $notification The notification.
	 * @param array<string, mixed> $context      The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applyBillingHandoffFailedSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		$batchId = (string)($params['batchId'] ?? '');
		$notification->setParsedSubject($l->t('Billing handoff failed for %1$s', [$title]));
		$notification->setParsedMessage(
			$l->t('The shillinq time-intake batch %1$s could not be delivered. Re-send it from the client\'s billing section.', [$batchId])
		);
		$notification->setRichSubject($l->t('Billing handoff failed for {title}'), $context['richParams']);
	}//end applyBillingHandoffFailedSubject()

	/**
	 * The open pipeline value fell by the threshold or more since yesterday:
	 * the drop in percent and both values in euro (board PqAdmin, Waarschuwingsdrempels).
	 *
	 * @param INotification        $notification The notification.
	 * @param array<string, mixed> $context      The translator (`l`) and the parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	private function applyPipelineValueDropSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params] = $context;
		$separator = '.';
		if (str_starts_with((string) $l->getLanguageCode(), 'en') === true) {
			$separator = ',';
		}

		$notification->setParsedSubject(
			$l->t(
				'Pipelinq: the pipeline value fell %1$s%% compared with yesterday (from %2$s to %3$s euro).',
				[
					(string) (int) ($params['percent'] ?? 0),
					number_format((float) ($params['from'] ?? 0), 0, ',', $separator),
					number_format((float) ($params['to'] ?? 0), 0, ',', $separator),
				]
			)
		);
	}//end applyPipelineValueDropSubject()

	/**
	 * An export job switched off after repeated failed runs: the job, the
	 * number of failures and the last error.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/exports-switch-off-after-repeated-failure/specs/export-failure-switch-off/spec.md#requirement-administrators-are-told-once-when-a-job-is-switched-off-req-efs-002
	 */
	private function applyExportSwitchOffSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		$failures = (string)(int)($params['failures'] ?? 0);
		$notification->setParsedSubject(
			$l->t('Export job %1$s was switched off after %2$s failed runs in a row', [$title, $failures])
		);
		$notification->setRichSubject(
			$l->t('Export job {title} was switched off after %1$s failed runs in a row', [$failures]),
			$context['richParams']
		);
		$notification->setParsedMessage(
			$l->t(
				'Last error: %1$s. Fix the destination, then switch the job on again on the BI export page.',
				[(string)($params['error'] ?? '')]
			)
		);
	}//end applyExportSwitchOffSubject()

	/**
	 * A mailed report did not reach some of its recipients: the job, how many
	 * and why (reports-compare-periods-and-scheduled-delivery, REQ-RPD-002).
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applyExportMailFailedSubject(INotification $notification, array $context): void {
		['l' => $l, 'params' => $params, 'title' => $title] = $context;
		$failed = (string)(int)($params['failed'] ?? 0);
		$notification->setParsedSubject(
			$l->t('Report %1$s could not be mailed to %2$s recipients', [$title, $failed])
		);
		$notification->setRichSubject(
			$l->t('Report {title} could not be mailed to %1$s recipients', [$failed]),
			$context['richParams']
		);
		$notification->setParsedMessage(
			$l->t('Reason: %1$s', [(string)($params['error'] ?? '')])
		);
	}//end applyExportMailFailedSubject()

	/**
	 * A social post to share by hand, or an account to reconnect.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 */
	private function applySocialSubject(INotification $notification, array $context): void {
		$l = $context['l'];
		$handle = (string)($context['params']['handle'] ?? '');
		if ($notification->getSubject() === 'social_share_requested') {
			$notification->setParsedSubject($l->t('Please share this post on %1$s', [$handle]));
			$notification->setParsedMessage(
				$l->t(
					'The text is ready for you. Copy it, open the network and post it, '
					. 'then confirm in Pipelinq that you did. No application may post to '
					. 'this account for you.'
				)
			);
			return;
		}

		$notification->setParsedSubject($l->t('Reconnect your %1$s account', [$handle]));
		$notification->setParsedMessage(
			$l->t(
				'The connection to this account has ended, so posts to it are not '
				. 'going out. Reconnect it in Social accounts and the scheduled posts '
				. 'go out again.'
			)
		);
	}//end applySocialSubject()

	/**
	 * A watched competitor page that changed.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`), the parameters, the title and the rich parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-competitor-watches/spec.md#requirement-the-owner-of-a-watch-is-told-when-the-watched-page-changes
	 */
	private function applyWatchSubject(INotification $notification, array $context): void {
		$l = $context['l'];
		$competitor = (string)($context['params']['competitor'] ?? '');
		$page = (string)($context['params']['page'] ?? '');
		$notification->setParsedSubject($l->t('%1$s changed its page %2$s', [$competitor, $page]));
		$notification->setParsedMessage($l->t('The Competitors page lists the change with its summary.'));
	}//end applyWatchSubject()

	/**
	 * The full data export: the archive is ready, or it could not be built.
	 *
	 * @param INotification $notification The notification.
	 * @param array<string, mixed> $context The translator (`l`) and the parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/data-portability-full-export/specs/data-portability/spec.md#REQ-DPE-002
	 */
	private function applyExportSubject(INotification $notification, array $context): void {
		$l = $context['l'];
		$name = (string)($context['params']['name'] ?? '');
		if ($notification->getSubject() === 'full_export_ready') {
			$notification->setParsedSubject($l->t('Your data export is ready: %1$s', [$name]));
			$notification->setParsedMessage($l->t('The archive with all Pipelinq data is in your Files.'));
			return;
		}

		$notification->setParsedSubject($l->t('Your data export could not be built'));
		$notification->setParsedMessage($l->t('Nothing was stored. Try again; if it fails again, ask your administrator to check the log.'));
	}//end applyExportSubject()
}//end class
