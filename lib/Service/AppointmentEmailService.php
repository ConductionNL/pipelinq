<?php

/**
 * Pipelinq AppointmentEmailService.
 *
 * Composes confirmation + 24-hour reminder email content for the appointment
 * booking surface (member 07 of 12): subject lines, plain-text bodies, RFC-5545
 * `.ics` calendar attachments, and HMAC-SHA256-signed reschedule/cancel deep
 * links. Dispatch goes through Nextcloud's `IMailer` — the dispatch step is
 * intentionally a single private method so the transport can later be swapped
 * for the `email-calendar-sync` leaf (ADR-022 leaf-first) without touching the
 * composition logic.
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AppointmentEmailServiceInterface;
use OCA\Pipelinq\Service\Consent\ConsentAsk;
use OCA\Pipelinq\Util\ConfiguredRegisterId;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * AppointmentEmailService — composes confirmation + reminder emails.
 *
 * The service is registered as the BookingService email seam (see
 * {@see \OCA\Pipelinq\AppInfo\Application::boot}) so confirmation emails are
 * sent automatically when a booking is created or transitions into confirmed.
 * The ReminderDispatchJob calls {@see self::sendReminder} for due bookings.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   The class legitimately wires
 *  the OR container, mailer, URL generator, localisation and app config — every
 *  collaborator is needed for transactional booking email composition.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Composition, dispatch,
 *  localisation and ICS building for two email types drive the aggregate
 *  complexity; each method stays individually simple.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) The total is the sum of small private steps; each method stays under the method thresholds.
 */
class AppointmentEmailService implements AppointmentEmailServiceInterface {
	use NullablePayloadToArray;
	use ConfiguredRegisterId;
	use InjectedObjectService;

	/**
	 * App-config key for the signing secret used on reschedule/cancel deep links.
	 *
	 * The secret is auto-generated on first use; admins may rotate it via
	 * `occ config:app:set pipelinq appointment_link_secret --value=...`.
	 *
	 * @var string
	 */
	public const LINK_SECRET_KEY = 'appointment_link_secret';

	/**
	 * Signed-link expiry in seconds (30 days).
	 *
	 * @var int
	 */
	public const LINK_TTL_SECONDS = (30 * 24 * 3600);

	/**
	 * Booking schema app-config key.
	 *
	 * @var string
	 */
	public const BOOKING_SCHEMA_KEY = BookingService::BOOKING_SCHEMA_KEY;

	/**
	 * Service schema app-config key.
	 *
	 * @var string
	 */
	public const SERVICE_SCHEMA_KEY = BookingService::SERVICE_SCHEMA_KEY;

	/**
	 * Customer (contact) schema app-config key.
	 *
	 * @var string
	 */
	public const CUSTOMER_SCHEMA_KEY = BookingService::CUSTOMER_SCHEMA_KEY;

	/**
	 * Resource schema app-config key (read for resource display name in body).
	 *
	 * @var string
	 */
	public const RESOURCE_SCHEMA_KEY = 'resource_schema';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param IMailer $mailer The Nextcloud mailer.
	 * @param IURLGenerator $urlGenerator The URL generator for signed links.
	 * @param IL10N $l10n The localisation service.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param IntegriqConsentClient $integriq Asks integriq before each mail, as `reminder`.
	 * @param UnsubscribeMail $unsubscribeMail Puts integriq's link in the body and the headers.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private IMailer $mailer,
		private IURLGenerator $urlGenerator,
		private IL10N $l10n,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IntegriqConsentClient $integriq,
		private readonly UnsubscribeMail $unsubscribeMail,
	) {
	}//end __construct()

	/**
	 * Why the last send was refused by the opt-out check, or null.
	 *
	 * @var array{code:string,reason:string}|null
	 */
	private ?array $lastRefusal = null;

	/**
	 * Why the last send was refused by the opt-out check, or null when it was not.
	 *
	 * @return array{code:string,reason:string}|null The refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-28-opt-out-before-send/specs/consent-in-integriq/spec.md#requirement-pipelinq-asks-integriq-before-every-non-exempt-message-req-cii-002
	 */
	public function lastRefusal(): ?array {
		return $this->lastRefusal;
	}//end lastRefusal()

	/**
	 * Send a confirmation email for a booking (member 04 seam).
	 *
	 * Loads the booking + linked service/resource/customer, composes subject +
	 * body + `.ics` attachment + signed reschedule/cancel links, dispatches and
	 * stamps `confirmationSentAt` on success. Errors are logged and swallowed —
	 * the booking remains valid even when the email cannot leave the host
	 * (REQ-APT-006: dispatch is best-effort within the SLA).
	 *
	 * Method name matches the BookingService seam contract.
	 *
	 * @param string $bookingId The Booking UUID.
	 *
	 * @return bool True when the message was accepted for delivery.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function sendConfirmation(string $bookingId): bool {
		if ($bookingId === '') {
			return false;
		}

		$context = $this->loadContext(bookingId: $bookingId);
		if ($context === null) {
			return false;
		}

		$decision = $this->askIntegriq(context: $context);
		if ($decision['send'] === false) {
			return false;
		}

		$mail = $this->confirmationMail(context: $context, unsubscribe: $decision['unsubscribe']);
		$accepted = $this->dispatch(mail: $mail, unsubscribe: $decision['unsubscribe']);
		if ($accepted === true) {
			$this->stamp(bookingId: $bookingId, field: 'confirmationSentAt');
		}

		return $accepted;
	}//end sendConfirmation()

	/**
	 * The confirmation mail of a booking: subject with the service and local start, body and calendar file.
	 *
	 * @param array<string, mixed> $context     The booking context.
	 * @param array<string, mixed>|null $unsubscribe Integriq's unsubscribe material.
	 *
	 * @return AppointmentMail The mail.
	 */
	private function confirmationMail(array $context, ?array $unsubscribe): AppointmentMail {
		$startLocal = $this->formatLocal(iso: (string)($context['booking']['startAt'] ?? ''), pattern: 'd-m-Y H:i');
		$subject = $this->l10n->t(
			'Uw afspraak is bevestigd: %1$s, %2$s',
			[(string)($context['service']['name'] ?? ''), $startLocal]
		);
		$body = $this->unsubscribeMail->appendLine(body: $this->composeConfirmationBody(context: $context), unsubscribe: $unsubscribe);

		return new AppointmentMail(
			recipient: (string)$context['recipientEmail'],
			subject: $subject,
			body: $body,
			icsContent: $this->buildIcs(context: $context)
		);
	}//end confirmationMail()

	/**
	 * Send the 24-hour reminder for a booking (called by ReminderDispatchJob).
	 *
	 * @param string $bookingId The Booking UUID.
	 *
	 * @return bool True when the reminder was accepted for delivery.
	 *
	 * @throws DoesNotExistException When the register holds no booking with this id.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function sendReminder(string $bookingId): bool {
		if ($bookingId === '') {
			return false;
		}

		$context = $this->loadExistingContext(bookingId: $bookingId);
		if ($context === null) {
			return false;
		}

		$startLocal = $this->formatLocal(iso: (string)($context['booking']['startAt'] ?? ''), pattern: 'H:i');
		$subject = $this->l10n->t('Herinnering: Uw afspraak morgen om %s', [$startLocal]);
		$decision = $this->askIntegriq(context: $context);
		if ($decision['send'] === false) {
			return false;
		}

		$body = $this->unsubscribeMail->appendLine(body: $this->composeReminderBody(context: $context), unsubscribe: $decision['unsubscribe']);

		$mail = new AppointmentMail(recipient: (string)$context['recipientEmail'], subject: $subject, body: $body, icsContent: null);
		$accepted = $this->dispatch(mail: $mail, unsubscribe: $decision['unsubscribe']);
		if ($accepted === true) {
			$this->stamp(bookingId: $bookingId, field: 'reminderSentAt');
		}

		return $accepted;
	}//end sendReminder()

	/**
	 * Build the HMAC-SHA256-signed token for a reschedule/cancel deep link.
	 *
	 * Token format: `<bookingId>.<action>.<expiresAtUnix>.<sig>` where `sig` is
	 * `hash_hmac('sha256', "<bookingId>.<action>.<expiresAtUnix>", secret)`.
	 * Verification is intentionally deterministic (no DB) — the portal
	 * controller (member 05) only has to recompute the HMAC and check expiry.
	 *
	 * @param string $bookingId The Booking UUID.
	 * @param string $action `reschedule` or `cancel`.
	 * @param int $expiresAt Unix timestamp when the token expires.
	 *
	 * @return string The encoded token (URL-safe base64-free, slash-free payload).
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function signLinkToken(string $bookingId, string $action, int $expiresAt): string {
		$payload = $bookingId . '.' . $action . '.' . $expiresAt;
		$sig = hash_hmac('sha256', $payload, $this->linkSecret());
		return $payload . '.' . $sig;
	}//end signLinkToken()

	/**
	 * Compose the confirmation email body.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return string
	 */
	private function composeConfirmationBody(array $context): string {
		$startLocal = $this->formatLocal(iso: (string)($context['booking']['startAt'] ?? ''), pattern: 'd-m-Y H:i');
		$endLocal   = $this->formatLocal(iso: (string)($context['booking']['endAt'] ?? ''), pattern: 'H:i');
		$notes      = (string)($context['booking']['notes'] ?? '');

		$lines = $this->openingLines(context: $context, message: $this->l10n->t('Uw afspraak is bevestigd.'));
		$lines = array_merge(
			$lines,
			$this->serviceLines(context: $context, timeLine: $this->l10n->t('Datum en tijd: %1$s tot %2$s', [$startLocal, $endLocal]))
		);
		if ($notes !== '') {
			$lines = array_merge($lines, ['', $this->l10n->t('Opmerkingen:'), $notes]);
		}

		$lines = array_merge($lines, $this->closingLines(context: $context, farewell: $this->l10n->t('Tot ziens!')));

		return implode("\n", $lines);
	}//end composeConfirmationBody()

	/**
	 * The greeting, a blank line, the message and a blank line.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 * @param string               $message The translated message under the greeting.
	 *
	 * @return list<string> The lines.
	 */
	private function openingLines(array $context, string $message): array {
		$greetingName = (string)($context['customerName'] ?? '');
		if ($greetingName === '') {
			$greetingName = $this->l10n->t('klant');
		}

		return [$this->l10n->t('Beste %s,', [$greetingName]), '', $message, ''];
	}//end openingLines()

	/**
	 * The service, the resource when known, the given time line and the price when known.
	 *
	 * @param array<string, mixed> $context  Email composition context.
	 * @param string               $timeLine The translated time line.
	 *
	 * @return list<string> The lines.
	 */
	private function serviceLines(array $context, string $timeLine): array {
		$resourceName = (string)($context['resourceName'] ?? '');
		$price        = $this->formatPrice(context: $context);

		$lines = [$this->l10n->t('Dienst: %s', [(string)($context['service']['name'] ?? '')])];
		if ($resourceName !== '') {
			$lines[] = $this->l10n->t('Medewerker/locatie: %s', [$resourceName]);
		}

		$lines[] = $timeLine;
		if ($price !== '') {
			$lines[] = $this->l10n->t('Prijs: %s', [$price]);
		}

		return $lines;
	}//end serviceLines()

	/**
	 * The reschedule and cancel links, then the farewell.
	 *
	 * @param array<string, mixed> $context  Email composition context.
	 * @param string               $farewell The translated farewell.
	 *
	 * @return list<string> The lines.
	 */
	private function closingLines(array $context, string $farewell): array {
		return [
			'',
			$this->l10n->t('Wilt u uw afspraak verplaatsen of annuleren?'),
			$this->l10n->t('Afspraak verplaatsen: %s', [(string)($context['rescheduleLink'] ?? '')]),
			$this->l10n->t('Afspraak annuleren: %s', [(string)($context['cancelLink'] ?? '')]),
			'',
			$farewell,
		];
	}//end closingLines()

	/**
	 * Compose the reminder email body.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return string
	 */
	private function composeReminderBody(array $context): string {
		$startLocal = $this->formatLocal(iso: (string)($context['booking']['startAt'] ?? ''), pattern: 'd-m-Y H:i');

		$lines = array_merge(
			$this->openingLines(context: $context, message: $this->l10n->t('Een vriendelijke herinnering: uw afspraak is morgen.')),
			$this->serviceLines(context: $context, timeLine: $this->l10n->t('Tijd: %s', [$startLocal])),
			$this->closingLines(context: $context, farewell: $this->l10n->t('Tot morgen!'))
		);

		return implode("\n", $lines);
	}//end composeReminderBody()

	/**
	 * Build a RFC-5545 iCalendar attachment body.
	 *
	 * The format is intentionally minimal but RFC-compliant — DTSTAMP / UID /
	 * DTSTART / DTEND / SUMMARY / DESCRIPTION / ATTENDEE / ORGANIZER, CRLF line
	 * endings as the spec requires, and event UID stable across resends so
	 * Outlook/Gmail can update the calendar entry on reschedule.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	private function buildIcs(array $context): string {
		$lines = array_merge(
			['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Conduction//Pipelinq//EN', 'CALSCALE:GREGORIAN', 'METHOD:REQUEST', 'BEGIN:VEVENT'],
			[
				'UID:' . (string)($context['bookingId'] ?? '') . '@pipelinq',
				'DTSTAMP:' . $this->toIcsDateTime(iso: $this->nowIso()),
				'DTSTART:' . $this->toIcsDateTime(iso: (string)($context['booking']['startAt'] ?? '')),
				'DTEND:' . $this->toIcsDateTime(iso: (string)($context['booking']['endAt'] ?? '')),
				'SUMMARY:' . $this->icsEscape(value: (string)($context['service']['name'] ?? 'Booking')),
			],
			$this->icsOptionalLines(context: $context),
			['STATUS:CONFIRMED', 'END:VEVENT', 'END:VCALENDAR']
		);

		// RFC 5545 mandates CRLF line endings.
		return implode("\r\n", $lines) . "\r\n";
	}//end buildIcs()

	/**
	 * The DESCRIPTION, ATTENDEE and ORGANIZER lines of the event, each only when it has a value.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return list<string> The lines.
	 */
	private function icsOptionalLines(array $context): array {
		$desc      = $this->icsEscape(value: (string)($context['booking']['notes'] ?? ''));
		$attendee  = (string)($context['recipientEmail'] ?? '');
		$organiser = (string)($context['organiserEmail'] ?? '');

		$lines = [];
		if ($desc !== '') {
			$lines[] = 'DESCRIPTION:' . $desc;
		}

		if ($attendee !== '') {
			$lines[] = 'ATTENDEE;CN=' . $this->icsEscape(value: (string)($context['customerName'] ?? '')) . ';RSVP=TRUE:mailto:' . $attendee;
		}

		if ($organiser !== '') {
			$lines[] = 'ORGANIZER:mailto:' . $organiser;
		}

		return $lines;
	}//end icsOptionalLines()

	/**
	 * Dispatch an email through `IMailer` (the seam for the email-calendar-sync leaf).
	 *
	 * @param AppointmentMail          $mail        The recipient, subject, plain-text body and optional `.ics` attachment body.
	 * @param array<string,mixed>|null $unsubscribe Integriq's link material for the headers.
	 *
	 * @return bool True when accepted for delivery.
	 */
	private function dispatch(AppointmentMail $mail, ?array $unsubscribe = null): bool {
		if ($this->isValidRecipient(recipient: $mail->recipient) === false) {
			return false;
		}

		try {
			$message = $this->composeMessage(mail: $mail);
			$this->applySender(message: $message);
			$this->unsubscribeMail->applyHeaders(message: $message, unsubscribe: $unsubscribe);

			$failed = $this->mailer->send($message);
			return empty($failed) === true;
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq appointment email: dispatch failed', ['exception' => $e->getMessage()]);
			return false;
		}//end try
	}//end dispatch()

	/**
	 * Whether the recipient is a valid address, logging when it is not.
	 *
	 * @param string $recipient The recipient address.
	 *
	 * @return bool
	 */
	private function isValidRecipient(string $recipient): bool {
		if ($recipient === '' || $this->mailer->validateMailAddress($recipient) === false) {
			$this->logger->warning(
				'Pipelinq appointment email: no valid recipient',
				['recipient' => $recipient]
			);
			return false;
		}

		return true;
	}//end isValidRecipient()

	/**
	 * Build the message: recipient, subject, body and the optional `.ics` attachment.
	 *
	 * @param AppointmentMail $mail The recipient, subject, plain-text body and optional `.ics` attachment body.
	 *
	 * @return \OCP\Mail\IMessage
	 */
	private function composeMessage(AppointmentMail $mail): \OCP\Mail\IMessage {
		$message = $this->mailer->createMessage();
		$message->setTo([$mail->recipient]);
		$message->setSubject($mail->subject);
		$message->setPlainBody($mail->body);
		$this->attachIcs(message: $message, icsContent: $mail->icsContent);

		return $message;
	}//end composeMessage()

	/**
	 * Attach the `.ics` body to the message when there is one.
	 *
	 * @param \OCP\Mail\IMessage $message    The message.
	 * @param string|null        $icsContent Optional `.ics` attachment body.
	 *
	 * @return void
	 */
	private function attachIcs(\OCP\Mail\IMessage $message, string|null $icsContent): void {
		if ($icsContent !== null && $icsContent !== '') {
			$attachment = $this->mailer->createAttachment(
				$icsContent,
				'appointment.ics',
				'text/calendar; method=REQUEST; charset=UTF-8'
			);
			$message->attach($attachment);
		}
	}//end attachIcs()

	/**
	 * Set the configured sender on the message when it is a valid address.
	 *
	 * @param \OCP\Mail\IMessage $message The message.
	 *
	 * @return void
	 */
	private function applySender(\OCP\Mail\IMessage $message): void {
		$sender = $this->appConfig->getValueString(AppIdentity::APP_ID, 'appointment_email_sender', '');
		if ($sender !== '' && $this->mailer->validateMailAddress($sender) === true) {
			$message->setFrom([$sender]);
		}
	}//end applySender()

	/**
	 * Ask integriq whether this appointment mail may go, as `reminder`.
	 *
	 * A refusal is logged, kept for the caller, and stamped on the booking
	 * so it shows the mail as not sent, with the reason.
	 *
	 * @param array<string, mixed> $context The composition context.
	 *
	 * @return array{send:bool,code:string,reason:string,unsubscribe:array<string,mixed>|null} The decision.
	 *
	 * @spec openspec/changes/archive/2026-11-28-opt-out-before-send/specs/consent-in-integriq/spec.md#requirement-pipelinq-asks-integriq-before-every-non-exempt-message-req-cii-002
	 */
	private function askIntegriq(array $context): array {
		$this->lastRefusal = null;
		$decision = $this->integriq->decideOne(
			ask: new ConsentAsk(channel: 'email', category: IntegriqConsentClient::CATEGORY_REMINDER, requiresConsent: false),
			recipient: [
				'address' => (string)$context['recipientEmail'],
				'contactRef' => (string)($context['booking']['customerId'] ?? ''),
			],
		);
		if ($decision['send'] === true) {
			return $decision;
		}

		$this->lastRefusal = ['code' => $decision['code'], 'reason' => $decision['reason']];
		$this->logger->warning(
			'Pipelinq appointment email: not sent, integriq refused it',
			['booking' => (string)$context['bookingId'], 'code' => $decision['code']]
		);
		$this->stamp(bookingId: (string)$context['bookingId'], field: 'mailNotSentAt', extra: ['mailNotSentReason' => $decision['code']]);
		return $decision;
	}//end askIntegriq()

	/**
	 * Load the composition context (booking + service + customer + links).
	 *
	 * @param string $bookingId The Booking UUID.
	 *
	 * @return array<string, mixed>|null Context array or null when the booking is unrecoverable.
	 */
	private function loadContext(string $bookingId): ?array {
		$booking = $this->loadObject(schemaKey: self::BOOKING_SCHEMA_KEY, id: $bookingId);

		return $this->composeContext(bookingId: $bookingId, booking: $booking);
	}//end loadContext()

	/**
	 * Load the composition context, throwing when the register holds no such booking.
	 *
	 * @param string $bookingId The Booking UUID.
	 *
	 * @return array<string, mixed>|null Context array or null when the booking has no recipient.
	 *
	 * @throws DoesNotExistException When the booking does not exist.
	 */
	private function loadExistingContext(string $bookingId): ?array {
		$booking = $this->lookupObject(schemaKey: self::BOOKING_SCHEMA_KEY, id: $bookingId);

		return $this->composeContext(bookingId: $bookingId, booking: $booking);
	}//end loadExistingContext()

	/**
	 * Compose the context of a booking that was read, or null when there is none.
	 *
	 * @param string                    $bookingId The Booking UUID.
	 * @param array<string, mixed>|null $booking   The booking, or null when it could not be read.
	 *
	 * @return array<string, mixed>|null Context array or null when the booking is unrecoverable.
	 */
	private function composeContext(string $bookingId, ?array $booking): ?array {
		if ($booking === null) {
			return null;
		}

		$service = $this->loadObject(schemaKey: self::SERVICE_SCHEMA_KEY, id: (string)($booking['serviceId'] ?? ''));
		$customer = $this->loadObject(schemaKey: self::CUSTOMER_SCHEMA_KEY, id: (string)($booking['customerId'] ?? ''));

		$recipient = $this->recipientOf(customer: $customer, bookingId: $bookingId);
		if ($recipient === '') {
			return null;
		}

		// Signed reschedule + cancel links (30-day expiry).
		$expiresAt = (time() + self::LINK_TTL_SECONDS);

		return [
			'bookingId' => $bookingId,
			'booking' => $booking,
			'service' => ($service ?? []),
			'customerName' => $this->resolveCustomerName(customer: $customer),
			'resourceName' => $this->resolveResourceName(booking: $booking),
			'recipientEmail' => $recipient,
			'organiserEmail' => $this->appConfig->getValueString(AppIdentity::APP_ID, 'appointment_email_sender', ''),
			'rescheduleLink' => $this->portalLink(bookingId: $bookingId, action: 'reschedule', expiresAt: $expiresAt),
			'cancelLink' => $this->portalLink(bookingId: $bookingId, action: 'cancel', expiresAt: $expiresAt),
		];
	}//end composeContext()

	/**
	 * The customer's email address; logs the skip when it has none.
	 *
	 * @param array<string, mixed>|null $customer  The customer, or null when it could not be read.
	 * @param string                    $bookingId The Booking UUID (for the log line).
	 *
	 * @return string The address, or '' when there is none.
	 */
	private function recipientOf(?array $customer, string $bookingId): string {
		$recipient = $this->resolveCustomerEmail(customer: $customer);
		if ($recipient === '') {
			$this->logger->info(
				'Pipelinq appointment email: skipped — no recipient email on customer',
				['booking' => $bookingId]
			);
		}

		return $recipient;
	}//end recipientOf()

	/**
	 * The signed portal link that reschedules or cancels a booking.
	 *
	 * @param string $bookingId The Booking UUID.
	 * @param string $action    'reschedule' or 'cancel' (also the portal path).
	 * @param int    $expiresAt Unix expiry of the link.
	 *
	 * @return string The absolute link.
	 */
	private function portalLink(string $bookingId, string $action, int $expiresAt): string {
		$token = $this->signLinkToken(bookingId: $bookingId, action: $action, expiresAt: $expiresAt);

		return $this->urlGenerator->getAbsoluteURL('/index.php/apps/pipelinq/portal/' . $action)
			. '?link=' . rawurlencode($token) . '&bookingId=' . rawurlencode($bookingId);
	}//end portalLink()

	/**
	 * Stamp a timestamp field on a booking (best-effort).
	 *
	 * @param string $bookingId The Booking UUID.
	 * @param string $field Field name (`confirmationSentAt`, `reminderSentAt` or `mailNotSentAt`).
	 * @param array<string, string> $extra More fields to set with it.
	 *
	 * @return void
	 */
	private function stamp(string $bookingId, string $field, array $extra = []): void {
		$scope = $this->bookingScope();
		if ($scope === null) {
			return;
		}

		$data = $this->loadForStamp(scope: $scope, bookingId: $bookingId);
		if ($data === null) {
			return;
		}

		$data = $this->stamped(data: $data, field: $field, extra: $extra);
		$this->saveStamped(scope: $scope, data: $data, bookingId: $bookingId, field: $field);
	}//end stamp()

	/**
	 * The register and booking schema, or null when either is unconfigured.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function bookingScope(): array|null {
		$register = $this->registerId();
		$schema = $this->schemaId(key: self::BOOKING_SCHEMA_KEY);
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$register, $schema];
	}//end bookingScope()

	/**
	 * Load the booking as an array, logging a failed lookup.
	 *
	 * @param array{0: string, 1: string} $scope     The register and booking schema.
	 * @param string                      $bookingId The Booking UUID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadForStamp(array $scope, string $bookingId): array|null {
		[$register, $schema] = $scope;
		try {
			$found = $this->getObjectService()->find(id: $bookingId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq appointment email: stamp lookup failed', ['booking' => $bookingId]);
			return null;
		}

		return $this->toArray(object: $found);
	}//end loadForStamp()

	/**
	 * The booking with the timestamp and extra fields set and `@self` dropped.
	 *
	 * @param array<string, mixed>  $data  The booking.
	 * @param string                $field The timestamp field.
	 * @param array<string, string> $extra More fields to set with it.
	 *
	 * @return array<string, mixed>
	 */
	private function stamped(array $data, string $field, array $extra): array {
		$data[$field] = $this->nowIso();
		foreach ($extra as $key => $value) {
			$data[$key] = $value;
		}

		if (array_key_exists('@self', $data) === true) {
			unset($data['@self']);
		}

		return $data;
	}//end stamped()

	/**
	 * Save the stamped booking, logging a failed save.
	 *
	 * @param array{0: string, 1: string} $scope     The register and booking schema.
	 * @param array<string, mixed>        $data      The stamped booking.
	 * @param string                      $bookingId The Booking UUID.
	 * @param string                      $field     The timestamp field.
	 *
	 * @return void
	 */
	private function saveStamped(array $scope, array $data, string $bookingId, string $field): void {
		[$register, $schema] = $scope;
		try {
			$this->getObjectService()->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $bookingId)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Pipelinq appointment email: stamp save failed',
				['booking' => $bookingId, 'field' => $field]
			);
		}
	}//end saveStamped()

	/**
	 * Resolve a customer's email — from the OR mirror first, then the NC Contacts manager.
	 *
	 * @param array<string, mixed>|null $customer The customer mirror (or null).
	 *
	 * @return string
	 */
	private function resolveCustomerEmail(?array $customer): string {
		if ($customer === null) {
			return '';
		}

		$value = $this->directCustomerEmail(customer: $customer);
		if ($value !== '') {
			return $value;
		}

		return $this->listedCustomerEmail(emails: ($customer['emails'] ?? null));
	}//end resolveCustomerEmail()

	/**
	 * The first non-empty email field of the customer mirror.
	 *
	 * @param array<string, mixed> $customer The customer mirror.
	 *
	 * @return string
	 */
	private function directCustomerEmail(array $customer): string {
		foreach (['email', 'emailAddress', 'mail'] as $key) {
			$value = (string)($customer[$key] ?? '');
			if ($value !== '') {
				return $value;
			}
		}

		return '';
	}//end directCustomerEmail()

	/**
	 * The first non-empty address in the customer's `emails` list.
	 *
	 * @param mixed $emails The customer's `emails`.
	 *
	 * @return string
	 */
	private function listedCustomerEmail(mixed $emails): string {
		if (is_array($emails) === true) {
			foreach ($emails as $entry) {
				$value = $this->emailEntryAddress(entry: $entry);
				if ($value !== '') {
					return $value;
				}
			}
		}

		return '';
	}//end listedCustomerEmail()

	/**
	 * The address of one `emails` entry: the string itself, or its `value` / `address`.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return string
	 */
	private function emailEntryAddress(mixed $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['value'] ?? $entry['address'] ?? '');
		}

		return '';
	}//end emailEntryAddress()

	/**
	 * Resolve a customer's display name from the mirror.
	 *
	 * @param array<string, mixed>|null $customer The customer mirror.
	 *
	 * @return string
	 */
	private function resolveCustomerName(?array $customer): string {
		if ($customer === null) {
			return '';
		}

		foreach (['fullName', 'displayName', 'name'] as $key) {
			$value = (string)($customer[$key] ?? '');
			if ($value !== '') {
				return $value;
			}
		}

		$first = (string)($customer['firstName'] ?? '');
		$last = (string)($customer['lastName'] ?? '');
		return trim($first . ' ' . $last);
	}//end resolveCustomerName()

	/**
	 * Resolve a resource display name from the first resource assignment.
	 *
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return string
	 */
	private function resolveResourceName(array $booking): string {
		$assignments = ($booking['resourceAssignments'] ?? []);
		if (is_array($assignments) === false || $assignments === []) {
			return '';
		}

		$first = $assignments[0] ?? null;
		if (is_array($first) === false) {
			return '';
		}

		$resourceId = (string)($first['resourceId'] ?? '');
		if ($resourceId === '') {
			return '';
		}

		$resource = $this->loadObject(schemaKey: self::RESOURCE_SCHEMA_KEY, id: $resourceId);
		if ($resource === null) {
			return '';
		}

		return (string)($resource['name'] ?? '');
	}//end resolveResourceName()

	/**
	 * Resolve the booked service's price as a human-readable string.
	 *
	 * @param array<string, mixed> $context Email composition context.
	 *
	 * @return string
	 */
	private function formatPrice(array $context): string {
		$service = ($context['service'] ?? []);
		if (is_array($service) === false) {
			return '';
		}

		$price = (float)($service['price'] ?? 0.0);
		$currency = (string)($service['currency'] ?? 'EUR');
		if ($price <= 0.0) {
			return '';
		}

		return $currency . ' ' . number_format($price, 2, ',', '.');
	}//end formatPrice()

	/**
	 * Load an OpenRegister object by app-config schema key, returning null on failure.
	 *
	 * @param string $schemaKey App-config key (e.g. self::BOOKING_SCHEMA_KEY).
	 * @param string $id Object UUID/slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadObject(string $schemaKey, string $id): ?array {
		try {
			return $this->lookupObject(schemaKey: $schemaKey, id: $id);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end loadObject()

	/**
	 * Load an object, throwing only when the lookup ran and found nothing.
	 *
	 * A read failure or an unconfigured schema returns null, so it stays "not sent".
	 *
	 * @param string $schemaKey App-config key (e.g. self::BOOKING_SCHEMA_KEY).
	 * @param string $id Object UUID/slug.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws DoesNotExistException When the object does not exist.
	 */
	private function lookupObject(string $schemaKey, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$register = $this->registerId();
		$schema = $this->schemaId(key: $schemaKey);
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			$found = $this->getObjectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (DoesNotExistException $e) {
			$found = null;
		} catch (\Throwable $e) {
			return null;
		}

		if ($found === null) {
			throw new DoesNotExistException('No object '.$id.' in schema '.$schemaKey);
		}

		return $this->toArray(object: $found);
	}//end lookupObject()

	/**
	 * Read or lazily-generate the HMAC signing secret.
	 *
	 * @return string
	 */
	private function linkSecret(): string {
		$secret = $this->appConfig->getValueString(AppIdentity::APP_ID, self::LINK_SECRET_KEY, '');
		if ($secret !== '') {
			return $secret;
		}

		try {
			$secret = bin2hex(random_bytes(32));
		} catch (\Throwable $e) {
			// Fallback: deterministic but unique-per-instance fallback.
			$secret = hash('sha256', AppIdentity::APP_ID . '|' . (string)microtime(true));
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::LINK_SECRET_KEY, $secret);
		return $secret;
	}//end linkSecret()

	/**
	 * Format an ISO timestamp in Europe/Amsterdam local time.
	 *
	 * @param string $iso ISO-8601 timestamp.
	 * @param string $pattern PHP date format pattern.
	 *
	 * @return string
	 */
	private function formatLocal(string $iso, string $pattern): string {
		if ($iso === '') {
			return '';
		}

		try {
			$dateTime = new DateTimeImmutable($iso);
			$dateTime = $dateTime->setTimezone(new DateTimeZone('Europe/Amsterdam'));
			return $dateTime->format($pattern);
		} catch (\Throwable $e) {
			return $iso;
		}
	}//end formatLocal()

	/**
	 * Convert an ISO timestamp to iCalendar UTC `YYYYMMDDTHHMMSSZ` format.
	 *
	 * @param string $iso ISO-8601 timestamp.
	 *
	 * @return string
	 */
	private function toIcsDateTime(string $iso): string {
		try {
			$dateTime = new DateTimeImmutable($iso);
			$dateTime = $dateTime->setTimezone(new DateTimeZone('UTC'));
			return $dateTime->format('Ymd\THis\Z');
		} catch (\Throwable $e) {
			return '';
		}
	}//end toIcsDateTime()

	/**
	 * Escape a string for an iCalendar text field per RFC 5545 § 3.3.11.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function icsEscape(string $value): string {
		$value = str_replace('\\', '\\\\', $value);
		$value = str_replace([',', ';'], ['\\,', '\\;'], $value);
		$value = str_replace(["\r\n", "\n", "\r"], '\\n', $value);
		return $value;
	}//end icsEscape()

	/**
	 * Now in ISO-8601 UTC.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end nowIso()
}//end class
