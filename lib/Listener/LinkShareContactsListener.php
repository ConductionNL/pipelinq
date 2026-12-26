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

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\ObjectEntityData;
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

    use ObjectEntityData;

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
     * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly IAppConfig $appConfig,
        private readonly IUserSession $userSession,
        private readonly LoggerInterface $logger,
        private readonly RegisterResolverServiceInterface $registerResolver,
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
        // An instanceof check never autoloads, so it is safe while keepiq is absent, and static analysis learns the type.
        if (($event instanceof \OCA\Keepiq\Event\LinkShare\LinkShareContactsRequestedEvent) === false) {
            return;
        }

        $event->answer($this->contacts(search: $event->getSearch(), asker: $event->getRequestingUid()));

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
        if ($this->mayAsk(search: $search, asker: $asker) === false) {
            return [];
        }

        return $this->rowsOf(found: $this->find(search: $search));

    }//end contacts()

    /**
     * Whether the question can be answered: a search text, asked by the session user.
     *
     * @param string $search The search text.
     * @param string $asker  The uid keepiq asks for.
     *
     * @return bool True when the contacts may be read.
     */
    private function mayAsk(string $search, string $asker): bool
    {
        // OpenRegister applies the SESSION user's rights; a question for anyone else gets no rows.
        $user = $this->userSession->getUser();
        return $user !== null && $user->getUID() === $asker && trim($search) !== '';

    }//end mayAsk()

    /**
     * The contact persons OpenRegister finds for the search, with the session user's rights.
     *
     * @param string $search The search text.
     *
     * @return array<mixed> The found objects; none without a configured schema or when the read fails.
     */
    private function find(string $search): array
    {
        $filters = $this->contactSchema();
        if ($filters === null) {
            return [];
        }

        try {
            $config = ['filters' => $filters, 'search' => $search, 'limit' => self::LIMIT];
            $objects = $this->container->get('OCA\OpenRegister\Service\ObjectService');
            return (array) $objects->findAll(config: $config, _rbac: true, _multitenancy: true);
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not answer the link share contact search: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
            return [];
        }

    }//end find()

    /**
     * The register and contact schema filter, or null when either is not configured.
     *
     * @return array{register: string, schema: string}|null The filter.
     */
    private function contactSchema(): array|null
    {
        $register = $this->registerResolver->resolve();
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
        if ($register === '' || $schema === '') {
            return null;
        }

        return ['register' => $register, 'schema' => $schema];

    }//end contactSchema()

    /**
     * The found objects as answer rows, leaving out those without a name or e-mail address.
     *
     * @param array<mixed> $found The found objects.
     *
     * @return list<array<string, string>>
     */
    private function rowsOf(array $found): array
    {
        $rows = [];
        foreach ($found as $object) {
            $row = $this->row(data: self::data(object: $object));
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;

    }//end rowsOf()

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
}//end class
