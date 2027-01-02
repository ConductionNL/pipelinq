<?php

/**
 * Pipelinq OpenMailService.
 *
 * What a mail client's side pane asks about the mail that is open: who the
 * sender is in pipelinq, and to log that mail as a contact moment. Every read
 * and write runs as the signed-in colleague, so they see and touch only what
 * they may.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\MailAddIn
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\MailAddIn;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use OCA\Pipelinq\Kernel\Contracts\OpenMailServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use OCA\Pipelinq\Service\CallerObjectReader;
use OCA\Pipelinq\Service\ContactSyncService;
use OCA\Pipelinq\Service\EmailMatchService;
use OutOfBoundsException;
use Override;

/**
 * Looks up a mail's sender and logs a mail as a contact moment.
 *
 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md
 */
class OpenMailService implements OpenMailServiceInterface {
	/**
	 * How much of a mail's text is kept on the contact moment. A mail body
	 * is personal data, so only the opening is stored.
	 */
	public const PREVIEW_MAX_CHARS = 1000;

	/**
	 * The longest title the ticket schema takes.
	 */
	private const TITLE_MAX_CHARS = 255;

	/**
	 * The app config key of the schema behind each record type a mail can
	 * be matched to or logged on.
	 *
	 * @var array<string, string>
	 */
	private const SCHEMA_KEYS = [
		'contact' => 'contact_schema',
		'client' => 'client_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param EmailMatchService $matcher Finds the records an address belongs to.
	 * @param CallerObjectReader $reader Reads a record as the signed-in user.
	 * @param TicketServiceInterface $tickets Writes the contact moment.
	 * @param ContactSyncService $contactSync The contact-first create.
	 */
	public function __construct(
		private readonly EmailMatchService $matcher,
		private readonly CallerObjectReader $reader,
		private readonly TicketServiceInterface $tickets,
		private readonly ContactSyncService $contactSync,
	) {
	}//end __construct()

	/**
	 * The records a sender's address belongs to, as far as the caller may
	 * see them, and an organisation to suggest when there are none.
	 *
	 * @param string $email The sender's address.
	 *
	 * @return array{matches: array<int, array<string, string>>, organisation: array<string, string>|null}
	 *
	 * @throws InvalidArgumentException When the address is not an email address.
	 *
	 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md#requirement-the-pane-shows-the-senders-record-or-adds-it-req-mai-002
	 */
	#[Override]
	public function lookup(string $email): array {
		$email = strtolower(trim($email));
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new InvalidArgumentException('email is not an email address');
		}

		$matches = $this->matchesFor(email: $email);
		$organisation = null;
		if ($matches === []) {
			$organisation = $this->organisationFor(email: $email);
		}

		return ['matches' => $matches, 'organisation' => $organisation];
	}//end lookup()

	/**
	 * The summaries of the records the address matches that the caller may read.
	 *
	 * @param string $email The normalised address.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function matchesFor(string $email): array {
		$matches = [];
		foreach ($this->matcher->matchEmailToEntities(address: $email) as $match) {
			$summary = $this->summary(entityType: (string)$match['entityType'], entityId: (string)$match['entityId']);
			if ($summary !== null) {
				$matches[] = $summary;
			}
		}

		return $matches;
	}//end matchesFor()

	/**
	 * The organisation the address's domain belongs to, as the caller may
	 * read it; null when there is none.
	 *
	 * @param string $email The normalised address.
	 *
	 * @return array<string, string>|null
	 */
	private function organisationFor(string $email): ?array {
		$found = $this->matcher->matchDomainToOrganization(domain: substr($email, (strrpos($email, '@') + 1)));
		if ($found === null) {
			return null;
		}

		return $this->summary(entityType: 'client', entityId: (string)$found['entityId']);
	}//end organisationFor()

	/**
	 * Add a mail's sender as a contact person, the Nextcloud contact first.
	 *
	 * A client named with the sender must be one the caller may read.
	 *
	 * @param string $name The sender's name.
	 * @param string $email The sender's address.
	 * @param string $client The id of the client they belong to, or ''.
	 *
	 * @return array<string, mixed> The created contact.
	 *
	 * @throws InvalidArgumentException When the name or the address is missing or malformed.
	 * @throws OutOfBoundsException When the caller cannot read the client.
	 *
	 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md#requirement-the-pane-shows-the-senders-record-or-adds-it-req-mai-002
	 */
	#[Override]
	public function addSender(string $name, string $email, string $client = ''): array {
		$form = self::senderForm(name: $name, email: $email);
		return $this->contactSync->createWithContact(objectType: 'contact', form: $this->withSenderClient(form: $form, client: trim($client)));
	}//end addSender()

	/**
	 * The trimmed name and lower-cased address of a sender.
	 *
	 * @param string $name  The sender's name.
	 * @param string $email The sender's address.
	 *
	 * @return array{name: string, email: string} The form.
	 *
	 * @throws InvalidArgumentException When the name or the address is missing or malformed.
	 */
	private static function senderForm(string $name, string $email): array {
		$name = trim($name);
		$email = strtolower(trim($email));
		if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new InvalidArgumentException('A name and an email address are required.');
		}

		return ['name' => $name, 'email' => $email];
	}//end senderForm()

	/**
	 * The form with the client the sender belongs to, which the caller must be able to read.
	 *
	 * @param array<string, string> $form   The sender form.
	 * @param string                $client The trimmed client id, or ''.
	 *
	 * @return array<string, string> The form.
	 *
	 * @throws OutOfBoundsException When the caller cannot read the client.
	 */
	private function withSenderClient(array $form, string $client): array {
		if ($client !== '') {
			if ($this->reader->read(id: $client, schemaKey: self::SCHEMA_KEYS['client']) === null) {
				throw new OutOfBoundsException('client not found');
			}

			$form['client'] = $client;
		}

		return $form;
	}//end withSenderClient()

	/**
	 * Log a mail as an inbound contact moment on a contact or a client.
	 *
	 * The target is read as the caller first: a record they may not see is
	 * a record they may not log on.
	 *
	 * @param array{entityType: string, entityId: string} $target The record to log on: its type (`contact` or `client`) and id.
	 * @param array{subject: string, sentAt: string, preview: string} $mail The mail's subject, when it was sent (any ISO 8601 instant)
	 *        and the opening of its text.
	 *
	 * @return array<string, string> The contact moment's id and the fields written.
	 *
	 * @throws InvalidArgumentException When a field is missing or malformed.
	 * @throws OutOfBoundsException When the caller cannot read the target record.
	 *
	 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md#requirement-a-mail-can-be-logged-as-a-contact-moment-req-mai-003
	 */
	#[Override]
	public function logMail(array $target, array $mail): array {
		$payload = $this->contactMomentFor(entityType: $target['entityType'], entityId: $target['entityId']);
		$fields = ['title' => $this->required(value: $mail['subject'], field: 'subject'), 'occurredAt' => $this->occurredAt(sentAt: $mail['sentAt'])];

		return $this->savedMail(payload: $payload, mail: $fields + ['preview' => trim($mail['preview'])]);
	}//end logMail()

	/**
	 * Save the mail as an inbound contact moment on the target's payload.
	 *
	 * @param array<string, string>                                    $payload The contact moment fields of the target.
	 * @param array{title: string, occurredAt: string, preview: string} $mail    The trimmed subject, the sent-at instant and the trimmed preview.
	 *
	 * @return array<string, string> The contact moment's id and the fields written.
	 */
	private function savedMail(array $payload, array $mail): array {
		$payload['title'] = mb_substr($mail['title'], 0, self::TITLE_MAX_CHARS);
		$payload['channel'] = 'email';
		$payload['direction'] = 'inbound';
		$payload['occurredAt'] = $mail['occurredAt'];
		$payload = self::withPreview(payload: $payload, preview: $mail['preview']);

		$saved = $this->tickets->save(ticketType: TicketServiceInterface::TYPE_CONTACTMOMENT, payload: $payload);
		return (['id' => $this->uuidOf(saved: $saved)] + $payload);
	}//end savedMail()

	/**
	 * The payload with the opening of the mail as its description, when there is one.
	 *
	 * @param array<string, string> $payload The contact moment fields.
	 * @param string                $preview The trimmed opening of the mail's text.
	 *
	 * @return array<string, string> The payload.
	 */
	private static function withPreview(array $payload, string $preview): array {
		if ($preview !== '') {
			$payload['description'] = mb_substr($preview, 0, self::PREVIEW_MAX_CHARS);
		}

		return $payload;
	}//end withPreview()

	/**
	 * A required value, trimmed.
	 *
	 * @param string $value The value.
	 * @param string $field Its name, for the refusal.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty once trimmed.
	 */
	private function required(string $value, string $field): string {
		$value = trim($value);
		if ($value === '') {
			throw new InvalidArgumentException($field . ' is required');
		}

		return $value;
	}//end required()

	/**
	 * The moment a mail was sent, as an ATOM date and time.
	 *
	 * @param string $sentAt The sent-at text.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty or no date and time.
	 */
	private function occurredAt(string $sentAt): string {
		$sentAt = $this->required(value: $sentAt, field: 'sentAt');
		try {
			$instant = new DateTimeImmutable($sentAt);
		} catch (Exception $e) {
			throw new InvalidArgumentException('sentAt is not a date and time');
		}

		return $instant->format(DateTimeInterface::ATOM);
	}//end occurredAt()

	/**
	 * The saved object's uuid; '' when it has none.
	 *
	 * @param mixed $saved The saved object.
	 *
	 * @return string
	 */
	private function uuidOf($saved): string {
		if (method_exists($saved, 'getUuid') === true) {
			return (string)$saved->getUuid();
		}

		return '';
	}//end uuidOf()

	/**
	 * The start of a contact moment on a record the caller may read.
	 *
	 * A contact person's moment also names their client, so it shows on
	 * both pages.
	 *
	 * @param string $entityType `contact` or `client`.
	 * @param string $entityId The record's id.
	 *
	 * @return array<string, string> The `contact` and `client` links.
	 *
	 * @throws InvalidArgumentException When the type or id is not usable.
	 * @throws OutOfBoundsException When the caller cannot read the record.
	 */
	private function contactMomentFor(string $entityType, string $entityId): array {
		$entityId = trim($entityId);
		$record   = $this->linkedRecord(entityType: $entityType, entityId: $entityId);
		if ($entityType === 'client') {
			return ['client' => $entityId];
		}

		$links = ['contact' => $entityId];
		$client = ($record['client'] ?? null);
		if (is_string($client) === true && $client !== '') {
			$links['client'] = $client;
		}

		return $links;
	}//end contactMomentFor()

	/**
	 * The contact or client a contact moment is linked to, when the caller can read it.
	 *
	 * @param string $entityType `contact` or `client`.
	 * @param string $entityId   The record's id, trimmed.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws InvalidArgumentException When the type or id is not usable.
	 * @throws OutOfBoundsException When the caller cannot read the record.
	 */
	private function linkedRecord(string $entityType, string $entityId): array {
		if (isset(self::SCHEMA_KEYS[$entityType]) === false || $entityId === '') {
			throw new InvalidArgumentException('entityType must be contact or client, with an entityId');
		}

		$record = $this->reader->read(id: $entityId, schemaKey: self::SCHEMA_KEYS[$entityType]);
		if ($record === null) {
			throw new OutOfBoundsException('record not found');
		}

		return $record;
	}//end linkedRecord()

	/**
	 * What the pane shows of one record, or null when the caller may not
	 * read it.
	 *
	 * @param string $entityType `contact` or `client`.
	 * @param string $entityId The record's id.
	 *
	 * @return array<string, string>|null The type, id, name and address, and a contact's client.
	 */
	private function summary(string $entityType, string $entityId): ?array {
		if (isset(self::SCHEMA_KEYS[$entityType]) === false) {
			return null;
		}

		$record = $this->reader->read(id: $entityId, schemaKey: self::SCHEMA_KEYS[$entityType]);
		if ($record === null) {
			return null;
		}

		$summary = ['entityType' => $entityType, 'entityId' => $entityId];
		$summary += ['name' => (string)($record['name'] ?? ''), 'email' => (string)($record['email'] ?? '')];
		return $this->withClient(summary: $summary, clientId: $this->contactsClient(summary: $summary, record: $record));
	}//end summary()

	/**
	 * The client a contact belongs to; '' for a client, or a contact without one.
	 *
	 * @param array<string, string> $summary The summary so far.
	 * @param array<string, mixed>  $record  The record read.
	 *
	 * @return string
	 */
	private function contactsClient(array $summary, array $record): string {
		$clientId = ($record['client'] ?? null);
		if ($summary['entityType'] !== 'contact' || is_string($clientId) === false) {
			return '';
		}

		return $clientId;
	}//end contactsClient()

	/**
	 * A contact person is shown with the client they belong to, when the
	 * caller may read that client too.
	 *
	 * @param array<string, string> $summary  The summary so far.
	 * @param string                $clientId The contact's client, '' for none.
	 *
	 * @return array<string, string>
	 */
	private function withClient(array $summary, string $clientId): array {
		if ($clientId === '') {
			return $summary;
		}

		$client = $this->reader->read(id: $clientId, schemaKey: self::SCHEMA_KEYS['client']);
		if ($client !== null) {
			$summary['clientId'] = $clientId;
			$summary['clientName'] = (string)($client['name'] ?? '');
		}

		return $summary;
	}//end withClient()
}//end class
