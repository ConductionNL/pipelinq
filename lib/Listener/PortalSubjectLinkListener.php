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
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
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
        $class = $event::class;
        if ($class !== self::LINKED_EVENT && $class !== self::UNLINKED_EVENT) {
            return;
        }

        // The portaliq event classes are not a dependency, so read their two getters by name.
        $contactId  = trim((string) call_user_func([$event, 'getContactId']));
        $subjectRef = trim((string) call_user_func([$event, 'getSubjectRef']));
        if ($contactId === '' || $subjectRef === '') {
            return;
        }

        $this->apply(linking: $class === self::LINKED_EVENT, contactId: $contactId, subjectRef: $subjectRef);

    }//end handle()

    /**
     * Link or unlink, logging a failed write instead of failing the portaliq action.
     *
     * @param bool   $linking    True for a link, false for an unlink.
     * @param string $contactId  The contact id.
     * @param string $subjectRef The portal subject reference.
     *
     * @return void
     */
    private function apply(bool $linking, string $contactId, string $subjectRef): void
    {
        try {
            if ($linking === true) {
                $this->link(contactId: $contactId, subjectRef: $subjectRef);
                return;
            }

            $this->unlink(contactId: $contactId, subjectRef: $subjectRef);
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not update the portal subject of a contact: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
        }

    }//end apply()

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

        $this->write(contactId: $contactId, subjectRef: $subjectRef, expected: null);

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
        $this->write(contactId: $contactId, subjectRef: '', expected: $subjectRef);

    }//end unlink()

    /**
     * Write the stored contact back with only its subject changed.
     *
     * A save replaces the whole object (missing properties become null), so the contact is read first.
     *
     * @param string      $contactId  The contact id.
     * @param string      $subjectRef The subject to store ('' clears it).
     * @param string|null $expected   The subject the contact must hold now, or null for any.
     *
     * @return void
     */
    private function write(string $contactId, string $subjectRef, ?string $expected): void
    {
        $contact = $this->register->find(schemaKey: self::CONTACT, id: $contactId);
        if ($contact === null || ($expected !== null && (string) ($contact['portalSubject'] ?? '') !== $expected)) {
            return;
        }

        $contact['portalSubject'] = $subjectRef;
        $this->register->save(schemaKey: self::CONTACT, data: $contact, id: $contactId);

    }//end write()

    /**
     * Register this listener on both portaliq events.
     *
     * @param IRegistrationContext $context The app's registration context.
     *
     * @return void
     *
     * @spec openspec/changes/contact-keeps-portal-subject/specs/portal-subject/spec.md#requirement-a-contact-linked-to-a-portal-account-keeps-its-portal-subject-reference
     */
    public static function registerOn(IRegistrationContext $context): void
    {
        foreach ([self::LINKED_EVENT, self::UNLINKED_EVENT] as $event) {
            $context->registerEventListener(event: $event, listener: self::class);
        }

    }//end registerOn()
}//end class
