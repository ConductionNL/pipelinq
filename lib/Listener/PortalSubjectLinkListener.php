<?php

/**
 * PortalSubjectLinkListener: keeps a contact's portal subject reference in step
 * with the portal account link portaliq owns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/contact-keeps-portal-subject/specs/portal-subject/spec.md#requirement-a-contact-linked-to-a-portal-account-keeps-its-portal-subject-reference
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use Closure;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `portalSubject` on the contact portaliq names when it links a portal account,
 * and clears it when the link is removed. Portaliq's event classes are named by string:
 * with portaliq absent they are never dispatched. A subject another contact already
 * holds is never written to a second contact.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/contact-keeps-portal-subject/specs/portal-subject/spec.md#requirement-a-contact-linked-to-a-portal-account-keeps-its-portal-subject-reference
 */
class PortalSubjectLinkListener implements IEventListener
{

    /**
     * The portaliq event raised when a portal account is linked to a contact.
     */
    public const LINKED_EVENT = 'OCA\Portaliq\Event\PortalSubjectLinkedEvent';

    /**
     * The portaliq event raised when that link is removed.
     */
    public const UNLINKED_EVENT = 'OCA\Portaliq\Event\PortalSubjectUnlinkedEvent';

    /**
     * The contact schema key.
     */
    private const CONTACT = 'contact';

    /**
     * Constructor.
     *
     * @param MainRegisterReader $register The main register.
     * @param LoggerInterface    $logger   Logger.
     */
    public function __construct(
        private readonly MainRegisterReader $register,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()

    /**
     * Write or clear the contact's portal subject for a link or unlink event.
     *
     * @param Event $event The portaliq event.
     *
     * @return void
     *
     * @spec openspec/changes/contact-keeps-portal-subject/specs/portal-subject/spec.md#requirement-a-contact-linked-to-a-portal-account-keeps-its-portal-subject-reference
     */
    #[Override]
    public function handle(Event $event): void
    {
        $ids = $this->idsOf(event: $event);
        if ($ids === null) {
            return;
        }

        [$contactId, $subjectRef] = $ids;
        if ($event::class === self::LINKED_EVENT) {
            $this->guarded(work: fn () => $this->link(contactId: $contactId, subjectRef: $subjectRef));
            return;
        }

        $this->guarded(work: fn () => $this->unlink(contactId: $contactId, subjectRef: $subjectRef));

    }//end handle()

    /**
     * The contact id and subject reference of a portaliq link or unlink event, or null for anything else.
     *
     * @param Event $event The event.
     *
     * @return array{0: string, 1: string}|null
     */
    private function idsOf(Event $event): ?array
    {
        if ($event::class !== self::LINKED_EVENT && $event::class !== self::UNLINKED_EVENT) {
            return null;
        }

        // The portaliq event classes are not a dependency, so read their two getters by name.
        $contactId  = trim((string) call_user_func([$event, 'getContactId']));
        $subjectRef = trim((string) call_user_func([$event, 'getSubjectRef']));
        if ($contactId === '' || $subjectRef === '') {
            return null;
        }

        return [$contactId, $subjectRef];

    }//end idsOf()

    /**
     * Run a write, logging a failure instead of failing the portaliq action.
     *
     * @param Closure $work The write.
     *
     * @return void
     */
    private function guarded(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not update the portal subject of a contact: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
        }

    }//end guarded()

    /**
     * Whether a contact other than this one already holds the subject.
     *
     * @param string $contactId  The contact id.
     * @param string $subjectRef The portal subject reference.
     *
     * @return bool
     */
    private function heldByAnother(string $contactId, string $subjectRef): bool
    {
        foreach ($this->register->findAll(schemaKey: self::CONTACT, filters: ['portalSubject' => $subjectRef]) as $holder) {
            if ((string) ($holder['id'] ?? ($holder['@self']['id'] ?? '')) !== $contactId) {
                return true;
            }
        }

        return false;

    }//end heldByAnother()

    /**
     * Store the subject on the contact, unless another contact already holds it or the contact is gone.
     *
     * @param string $contactId  The contact id.
     * @param string $subjectRef The portal subject reference.
     *
     * @return void
     */
    private function link(string $contactId, string $subjectRef): void
    {
        if ($this->heldByAnother(contactId: $contactId, subjectRef: $subjectRef) === true) {
            $this->logger->warning(
                'Pipelinq kept a portal subject on the contact that holds it; another contact asked for it.',
                ['app' => AppIdentity::APP_ID]
            );
            return;
        }

        $this->write(contactId: $contactId, change: static fn (array $contact): array => ['portalSubject' => $subjectRef] + $contact);

    }//end link()

    /**
     * Clear the subject (an empty string, as the schema is not nullable), only while the contact still holds it.
     *
     * @param string $contactId  The contact id.
     * @param string $subjectRef The portal subject reference that was unlinked.
     *
     * @return void
     */
    private function unlink(string $contactId, string $subjectRef): void
    {
        $this->write(
            contactId: $contactId,
            change: static fn (array $contact): ?array => self::clearedIfHolding(contact: $contact, subjectRef: $subjectRef)
        );

    }//end unlink()

    /**
     * The contact with its subject cleared, or null when it no longer holds that subject.
     *
     * @param array<string, mixed> $contact    The stored contact.
     * @param string               $subjectRef The subject that was unlinked.
     *
     * @return array<string, mixed>|null
     */
    private static function clearedIfHolding(array $contact, string $subjectRef): ?array
    {
        if ((string) ($contact['portalSubject'] ?? '') !== $subjectRef) {
            return null;
        }

        return ['portalSubject' => ''] + $contact;

    }//end clearedIfHolding()

    /**
     * Write the stored contact back with the change applied.
     *
     * A save replaces the whole object (missing properties become null), so the contact is read first.
     *
     * @param string  $contactId The contact id.
     * @param Closure $change    Takes the stored contact and returns it changed, or null to write nothing.
     *
     * @return void
     */
    private function write(string $contactId, Closure $change): void
    {
        $contact = $this->register->find(schemaKey: self::CONTACT, id: $contactId);
        if ($contact === null) {
            return;
        }

        $changed = $change($contact);
        if ($changed !== null) {
            $this->register->save(schemaKey: self::CONTACT, data: $changed, id: $contactId);
        }

    }//end write()
}//end class
