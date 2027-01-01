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
use OCA\Pipelinq\Util\ResolvesRegister;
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
    use ResolvesRegister;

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
     * @param IUserSession       $userSession Whose rights the read applies.
     * @param IAppConfig         $appConfig   Where the register and client schema are configured.
     * @param ContainerInterface $container   Hands out OpenRegister's ObjectService.
     * @param LoggerInterface    $logger      Records a read that failed.
     */
    public function __construct(
        private readonly IUserSession $userSession,
        private readonly IAppConfig $appConfig,
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()

    /**
     * Give keepiq the clients the staff member may open; no rows when they cannot be read as that member.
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
        // An instanceof check never autoloads the class, so this is safe without keepiq.
        if ($event instanceof \OCA\Keepiq\Event\Handover\ClientOrganisationsRequestedEvent) {
            $event->answer($this->clientsFor(uid: $event->getStaffUid()));
        }

    }//end handle()

    /**
     * The clients the uid may open, or none when it is not the signed-in user.
     *
     * @param string $uid The uid keepiq asks for.
     *
     * @return list<array{id: string, name: string}>
     */
    private function clientsFor(string $uid): array
    {
        if ($this->isSignedIn(uid: $uid) === false) {
            return [];
        }

        return self::rowsOf(found: $this->find());

    }//end clientsFor()

    /**
     * Whether the uid keepiq asks for is the signed-in user, whose rights OpenRegister applies.
     *
     * @param string $uid The uid keepiq asks for.
     *
     * @return bool
     */
    private function isSignedIn(string $uid): bool
    {
        $user = $this->userSession->getUser();
        return $user !== null && $user->getUID() === $uid;

    }//end isSignedIn()

    /**
     * The client objects OpenRegister finds with the session user's rights.
     *
     * @return array<mixed> The found objects; none without a configured schema or when the read fails.
     */
    private function find(): array
    {
        $filters = $this->clientFilters();
        if ($filters === null) {
            return [];
        }

        try {
            $objects = $this->container->get('OCA\OpenRegister\Service\ObjectService');
            return (array) $objects->findAll(config: ['filters' => $filters, 'limit' => self::LIMIT], _rbac: true, _multitenancy: true);
        } catch (Throwable $e) {
            $this->logger->warning('Pipelinq could not answer the keepiq client list: '.$e->getMessage(), ['app' => AppIdentity::APP_ID]);
            return [];
        }

    }//end find()

    /**
     * The register and client schema to read, or null when either is not configured.
     *
     * @return array{register: string, schema: string}|null
     */
    private function clientFilters(): ?array
    {
        $register = $this->resolvedRegisterId();
        $schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
        if ($register === '' || $schema === '') {
            return null;
        }

        return ['register' => $register, 'schema' => $schema];

    }//end clientFilters()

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
            $row = self::row(object: $object);
            if ($row !== null) {
                $rows[$row['id']] = $row;
            }
        }

        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $rows;

    }//end rowsOf()

    /**
     * One client as an answer row, or null without an id or a name.
     *
     * @param mixed $object The object as found.
     *
     * @return array{id: string, name: string}|null
     */
    private static function row(mixed $object): ?array
    {
        $data = self::data(object: $object);
        $id   = self::idOf(object: $object, data: $data);
        $name = trim((string) ($data['name'] ?? ''));
        if ($id === '' || $name === '') {
            return null;
        }

        return ['id' => $id, 'name' => $name];

    }//end row()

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

        $texts = array_values(array_filter(array_map(self::text(...), $candidates), static fn (string $text): bool => $text !== ''));
        return ($texts[0] ?? '');

    }//end idOf()

    /**
     * A value as trimmed text, or '' when it is not a string.
     *
     * @param mixed $value The value.
     *
     * @return string
     */
    private static function text(mixed $value): string
    {
        if (is_string($value) === false) {
            return '';
        }

        return trim($value);

    }//end text()
}//end class
