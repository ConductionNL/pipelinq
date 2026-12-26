<?php

/**
 * ClientOrganisationsListener: answers keepiq's question which client
 * organisations a staff member may hand credentials over to.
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
 * @spec openspec/changes/keepiq-client-organisations/specs/keepiq-client-organisations/spec.md#requirement-pipelinq-answers-keepiq-s-client-list-as-the-staff-member
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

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
 * Clients as `{id, name}` rows, `id` the OpenRegister uuid of the client object,
 * read through OpenRegister with RBAC and multitenancy ON as the signed-in user, so
 * the staff member is offered no client they could not open in pipelinq. Keepiq's
 * event class is named by string: with keepiq absent it is never dispatched.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/keepiq-client-organisations/specs/keepiq-client-organisations/spec.md#requirement-pipelinq-answers-keepiq-s-client-list-as-the-staff-member
 */
class ClientOrganisationsListener implements IEventListener
{

    use ObjectEntityData;

    /**
     * The keepiq event this listener answers.
     */
    public const EVENT = 'OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent';

    /**
     * At most this many clients per answer.
     */
    private const LIMIT = 500;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container   OpenRegister's ObjectService.
     * @param IAppConfig         $appConfig   The register and client schema.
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
     * Answer the client list, or answer no rows when the staff member is not the signed-in user or the read fails.
     *
     * @param Event $event The keepiq event.
     *
     * @return void
     *
     * @spec openspec/changes/keepiq-client-organisations/specs/keepiq-client-organisations/spec.md#requirement-pipelinq-answers-keepiq-s-client-list-as-the-staff-member
     */
    #[Override]
    public function handle(Event $event): void
    {
        // An instanceof check never autoloads, so it is safe while keepiq is absent, and static analysis learns the type.
        if (($event instanceof \OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent) === false) {
            return;
        }

        $event->answer($this->clients(staffUid: $event->getStaffUid()));

    }//end handle()

    /**
     * The clients the staff member may open, or [] when they cannot be read as them.
     *
     * @param string $staffUid The uid keepiq asks for.
     *
     * @return list<array{id: string, name: string}>
     */
    private function clients(string $staffUid): array
    {
        // OpenRegister applies the SESSION user's rights; a question for anyone else gets no rows.
        $user = $this->userSession->getUser();
        if ($user === null || $user->getUID() !== $staffUid) {
            return [];
        }

        return self::rowsOf(found: $this->find());

    }//end clients()

    /**
     * The client objects OpenRegister finds, with the session user's rights.
     *
     * @return array<mixed> The found objects; none without a configured schema or when the read fails.
     */
    private function find(): array
    {
        $register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
        if ($register === '' || $schema === '') {
            return [];
        }

        try {
            $config  = ['filters' => ['register' => $register, 'schema' => $schema], 'limit' => self::LIMIT];
            $objects = $this->container->get('OCA\OpenRegister\Service\ObjectService');
            return (array) $objects->findAll(config: $config, _rbac: true, _multitenancy: true);
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not answer the keepiq client list: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
            return [];
        }

    }//end find()

    /**
     * The found objects as answer rows, sorted by name, leaving out those without an id or a name. Pure.
     *
     * @param array<mixed> $found The found objects.
     *
     * @return list<array{id: string, name: string}>
     *
     * @spec openspec/changes/keepiq-client-organisations/specs/keepiq-client-organisations/spec.md#requirement-pipelinq-answers-keepiq-s-client-list-as-the-staff-member
     */
    public static function rowsOf(array $found): array
    {
        $rows = [];
        foreach ($found as $object) {
            $data = self::data(object: $object);
            $id   = self::idOf(object: $object, data: $data);
            $name = trim((string) ($data['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }

            $rows[$id] = ['id' => $id, 'name' => $name];
        }

        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $rows;

    }//end rowsOf()

    /**
     * The uuid of a client object: the entity's own, else `id`, else `@self.id`.
     *
     * @param mixed                $object The object as found.
     * @param array<string, mixed> $data   Its data.
     *
     * @return string The uuid, or '' when it has none.
     */
    private static function idOf(mixed $object, array $data): string
    {
        $candidates = [($data['id'] ?? null), ($data['@self']['id'] ?? null)];
        if (is_object($object) === true && method_exists($object, 'getUuid') === true) {
            array_unshift($candidates, $object->getUuid());
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) === true && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return '';

    }//end idOf()
}//end class
