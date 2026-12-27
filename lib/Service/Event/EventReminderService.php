<?php

/**
 * Pipelinq EventReminderService.
 *
 * Sends an event's reminder to everyone with a confirmed place
 * (PqEvent: "Herinnering versturen"). The event is stamped with
 * reminderSentAt first, as the caller: a caller who may not change the
 * event is refused before a single mail goes out.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Event
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/campaign-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Event;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\EventReminderServiceInterface;
use OCA\Pipelinq\Service\CallerObjectReader;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Sends the reminder of one event.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Sending one reminder reads the
 *  event, its registrations and contacts, renders the mail and records the send;
 *  each collaborator is an interface the reminder needs.
 *
 * @spec openspec/specs/campaign-events/spec.md
 */
class EventReminderService implements EventReminderServiceInterface
{

    /**
     * Most registrations read for one event.
     */
    private const LIMIT = 1000;

    /**
     * Constructor.
     *
     * @param ObjectServiceInterface $objectService OpenRegister's object service.
     * @param CallerObjectReader     $reader        Reads the event as the caller.
     * @param IAppConfig             $appConfig     The register and schema ids.
     * @param IMailer                $mailer        Sends the mails.
     * @param IL10N                  $l10n          The mail's language.
     * @param LoggerInterface        $logger        Where a failed mail is named.
     */
    public function __construct(
        private readonly ObjectServiceInterface $objectService,
        private readonly CallerObjectReader $reader,
        private readonly IAppConfig $appConfig,
        private readonly IMailer $mailer,
        private readonly IL10N $l10n,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()

    /**
     * Send the reminder to every confirmed registration with an e-mail address.
     *
     * @param string $eventId The event.
     *
     * @return array{sent: int, skipped: int} How many mails went out, and how many registrations had no usable address.
     *
     * @throws RuntimeException `event_not_found` when the caller may not read it, `event_not_saved` when the caller may not change it.
     *
     * @spec openspec/specs/campaign-events/spec.md
     */
    public function send(string $eventId): array
    {
        $event = $this->reader->read(id: $eventId, schemaKey: 'campaignEvent_schema');
        if ($event === null) {
            throw new RuntimeException('event_not_found');
        }

        $this->stamp(eventId: $eventId, event: $event);

        $sent    = 0;
        $skipped = 0;
        foreach ($this->confirmedRegistrations(eventId: $eventId) as $registration) {
            if ($this->mail(event: $event, registration: $registration) === true) {
                $sent++;
                continue;
            }

            $skipped++;
        }

        return ['sent' => $sent, 'skipped' => $skipped];

    }//end send()

    /**
     * Write reminderSentAt on the event, as the caller.
     *
     * @param string               $eventId The event.
     * @param array<string, mixed> $event   The event's data.
     *
     * @return void
     *
     * @throws RuntimeException `event_not_saved` when the write is refused.
     */
    private function stamp(string $eventId, array $event): void
    {
        $register = $this->reader->register();
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'campaignEvent_schema', '');
        if ($register === '' || $schema === '') {
            throw new RuntimeException('event_not_saved: the register or the campaign event schema is not configured');
        }

        try {
            $this->objectService->saveObject(
                object: array_merge($event, ['reminderSentAt' => (new DateTimeImmutable())->format(DATE_ATOM)]),
                options: new ObjectSaveOptions(
                	target: new ObjectFindTarget(
	                		register: $register,
	                		schema: $schema
	                	),
                	uuid: $eventId
                )
            );
        } catch (Throwable $e) {
            throw new RuntimeException('event_not_saved: '.$e->getMessage(), 0, $e);
        }

    }//end stamp()

    /**
     * The event's registrations with a confirmed place.
     *
     * @param string $eventId The event.
     *
     * @return list<array<string, mixed>> The registrations.
     */
    private function confirmedRegistrations(string $eventId): array
    {
        $register = $this->reader->register();
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'eventRegistration_schema', '');
        if ($register === '' || $schema === '') {
            return [];
        }

        $rows = $this->objectService->findAll(
            [
                'filters' => ['register' => $register, 'schema' => $schema, 'event' => $eventId, 'status' => 'confirmed'],
                'limit'   => self::LIMIT,
            ]
        );

        return $this->registrationArrays(rows: $rows);

    }//end confirmedRegistrations()

    /**
     * The registrations as arrays, serialising objects and dropping anything else.
     *
     * @param array<mixed> $rows The registrations found.
     *
     * @return list<array<string, mixed>> The registrations.
     */
    private function registrationArrays(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $data = $row;
            if (($row instanceof \JsonSerializable) === true) {
                $data = $row->jsonSerialize();
            }

            if (is_array($data) === true) {
                $out[] = $data;
            }
        }

        return $out;

    }//end registrationArrays()

    /**
     * Mail one registration.
     *
     * @param array<string, mixed> $event        The event.
     * @param array<string, mixed> $registration The registration.
     *
     * @return bool True when the mail went out.
     */
    private function mail(array $event, array $registration): bool
    {
        $address = trim((string) ($registration['email'] ?? ''));
        if ($address === '' || $this->mailer->validateMailAddress($address) === false) {
            return false;
        }

        $title = (string) ($event['title'] ?? '');
        $body  = $this->reminderBody(event: $event, title: $title);

        return $this->deliver(address: $address, mail: ['title' => $title, 'body' => $body]);

    }//end mail()

    /**
     * Send the reminder message; a failed send is logged and reported false.
     *
     * @param string                              $address The recipient.
     * @param array{title: string, body: string} $mail    The event title and the plain-text body.
     *
     * @return bool True when the mail went out.
     */
    private function deliver(string $address, array $mail): bool
    {
        try {
            $this->mailer->send($this->reminderMessage(address: $address, mail: $mail));
            return true;
        } catch (Throwable $e) {
            $this->logger->error(
                'Pipelinq: an event reminder could not be sent',
                ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
            );
            return false;
        }

    }//end deliver()

    /**
     * The reminder message: subject, plain-text body and the same text as HTML.
     *
     * @param string                              $address The recipient.
     * @param array{title: string, body: string} $mail    The event title and the plain-text body.
     *
     * @return IMessage The message.
     */
    private function reminderMessage(string $address, array $mail): IMessage
    {
        $message = $this->mailer->createMessage();
        $message->setTo([$address]);
        $message->setSubject($this->l10n->t('Reminder: %s', [$mail['title']]));
        $message->setPlainBody($mail['body']);
        $message->setHtmlBody('<p>'.htmlspecialchars($mail['body'], ENT_QUOTES, 'UTF-8').'</p>');
        return $message;

    }//end reminderMessage()

    /**
     * The reminder text: the event, when and where.
     *
     * @param array<string, mixed> $event The event.
     * @param string               $title The event's title.
     *
     * @return string The plain-text body.
     */
    private function reminderBody(array $event, string $title): string
    {
        $when  = $this->when(event: $event);
        $where = trim((string) ($event['venue'] ?? ''));

        return $this->l10n->t('You are registered for %1$s on %2$s at %3$s. We look forward to seeing you.', [$title, $when, $where]);

    }//end reminderBody()

    /**
     * The event's start in the user's language, or '' without one.
     *
     * @param array<string, mixed> $event The event.
     *
     * @return string The date and time.
     */
    private function when(array $event): string
    {
        $start = trim((string) ($event['startAt'] ?? ''));
        if ($start === '') {
            return '';
        }

        try {
            return (string) $this->l10n->l('datetime', new DateTimeImmutable($start));
        } catch (Throwable $e) {
            return $start;
        }

    }//end when()

}//end class
