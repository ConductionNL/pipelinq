<?php

/**
 * LinkShareContactsListener: answers keepiq's question which contact persons
 * match a search text, for the "Deel via link met een klant" dialog.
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
 * @spec openspec/changes/link-share-contacts/specs/link-share-contacts/spec.md#requirement-pipelinq-answers-keepiq-s-contact-search-as-the-searching-user
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Override;
use Throwable;

/**
 * Contact persons as `{name, email, phone?}` rows, read through OpenRegister
 * with RBAC and multitenancy ON as the signed-in user, so the sender sees no
 * contact they could not open in pipelinq. Keepiq's event class is named by
 * string: with keepiq absent it is never dispatched.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/link-share-contacts/specs/link-share-contacts/spec.md#requirement-pipelinq-answers-keepiq-s-contact-search-as-the-searching-user
 */
class LinkShareContactsListener implements IEventListener
{

    /**
     * The keepiq event this listener answers.
     */
    public const EVENT = 'OCA\Keepiq\Event\LinkShare\LinkShareContactsRequestedEvent';

    /**
     * At most this many contacts per answer.
     */
    private const LIMIT = 20;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container   OpenRegister's ObjectService.
     * @param IAppConfig         $appConfig   The register and contact schema.
     * @param IUserSession       $userSession The signed-in user.
     * @param LoggerInterface    $logger      Logger.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly IAppConfig $appConfig,
        private readonly IUserSession $userSession,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()

    /**
     * Answer the search, or answer nothing when the asker is not the signed-in user or the read fails.
     *
     * @param Event $event The keepiq event.
     *
     * @return void
     *
     * @spec openspec/changes/link-share-contacts/specs/link-share-contacts/spec.md#requirement-pipelinq-answers-keepiq-s-contact-search-as-the-searching-user
     */
    #[Override]
    public function handle(Event $event): void
    {
        if (is_a($event, self::EVENT) === false
            || method_exists($event, 'getSearch') === false
            || method_exists($event, 'getRequestingUid') === false
            || method_exists($event, 'answer') === false
        ) {
            return;
        }

        $event->answer($this->contacts(search: (string) $event->getSearch(), asker: (string) $event->getRequestingUid()));

    }//end handle()

    /**
     * The matching contact persons, or [] when they cannot be read as the asker.
     *
     * @param string $search The search text.
     * @param string $asker  The uid keepiq asks for.
     *
     * @return list<array<string, string>>
     */
    private function contacts(string $search, string $asker): array
    {
        // OpenRegister applies the SESSION user's rights; a question for anyone else gets no rows.
        $user = $this->userSession->getUser();
        if ($user === null || $user->getUID() !== $asker || trim($search) === '') {
            return [];
        }

        $register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
        if ($register === '' || $schema === '') {
            return [];
        }

        try {
            $found = $this->container->get('OCA\OpenRegister\Service\ObjectService')->findAll(
                config: [
                    'filters' => ['register' => $register, 'schema' => $schema],
                    'search'  => $search,
                    'limit'   => self::LIMIT,
                ],
                _rbac: true,
                _multitenancy: true
            );
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not answer the link share contact search: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
            return [];
        }

        $rows = [];
        foreach ((array) $found as $object) {
            $row = $this->row(data: $this->data(object: $object));
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;

    }//end contacts()

    /**
     * A contact as an answer row, or null without a name or e-mail address.
     *
     * @param array<string, mixed> $data The contact's data.
     *
     * @return array<string, string>|null
     */
    private function row(array $data): ?array
    {
        $name  = trim((string) ($data['name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        if ($name === '' || $email === '') {
            return null;
        }

        $row   = ['name' => $name, 'email' => $email];
        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone !== '') {
            $row['phone'] = $phone;
        }

        return $row;

    }//end row()

    /**
     * An object's data as an array.
     *
     * @param mixed $object The object as OpenRegister returns it.
     *
     * @return array<string, mixed>
     */
    private function data(mixed $object): array
    {
        if (is_array($object) === true) {
            return $object;
        }

        if (is_object($object) === true && method_exists($object, 'getObject') === true) {
            return (array) $object->getObject();
        }

        if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
            return (array) $object->jsonSerialize();
        }

        return [];

    }//end data()
}//end class
