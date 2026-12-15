<?php

/**
 * Pipelinq TicketRelationsListener.
 *
 * Keeps what a ticket belongs to on the ticket, as client-safe words, so the
 * client portal can draw 'Hoort bij' without uuids of other apps' objects
 * leaving the server.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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
 * @spec openspec/changes/client-request-relations/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `relations` on every ticket save, in memory before the save (like
 * TicketFollowerNamesListener). Kind `environment` comes from the stackiq
 * environment in `environment`: the title is the app the ticket is about
 * (its `category`) with the installed version when the environment reports
 * that app, else the environment's name; the detail is its host. Only an
 * environment whose `client` is the ticket's own `client` counts. Kind
 * `agreement` comes from the shillinq contract in `contract`: its title over
 * its number, only a customer contract that is neither a draft nor terminated. No uuid is written.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-request-relations/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */
class TicketRelationsListener implements IEventListener {

	/**
	 * The ticket property that holds the relations.
	 *
	 * @var string
	 */
	public const FIELD = 'relations';

	/**
	 * Stackiq's register slug.
	 *
	 * @var string
	 */
	public const ENVIRONMENT_REGISTER = 'stackiq';

	/**
	 * Stackiq's environment schema slug.
	 *
	 * @var string
	 */
	public const ENVIRONMENT_SCHEMA = 'environment';

	/**
	 * Shillinq's register slug.
	 *
	 * @var string
	 */
	public const CONTRACT_REGISTER = 'shillinq';

	/**
	 * Shillinq's contract schema slug.
	 *
	 * @var string
	 */
	public const CONTRACT_SCHEMA = 'Contract';

	/**
	 * Pipelinq's own register slug.
	 *
	 * @var string
	 */
	public const CLIENT_REGISTER = 'pipelinq';

	/**
	 * Pipelinq's client schema slug.
	 *
	 * @var string
	 */
	public const CLIENT_SCHEMA = 'client';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the related objects.
	 * @param IAppConfig             $appConfig     The app configuration (the ticket schema id).
	 * @param LoggerInterface        $logger        Logs an object that could not be read.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a ticket that is about to be created or updated.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-request-relations/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->record(event: $event, entity: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->record(event: $event, entity: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Set `relations` when it differs from what the ticket holds.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param mixed                                   $entity The object entity being saved.
	 *
	 * @return void
	 */
	private function record(ObjectCreatingEvent|ObjectUpdatingEvent $event, $entity): void {
		$ticketSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		if ($ticketSchema === '' || (string)$entity->getSchema() !== $ticketSchema) {
			return;
		}

		$ticket    = array_merge((array)$entity->getObject(), (array)$event->getModifiedData());
		$relations = [];
		foreach ([$this->environmentRelation(ticket: $ticket), $this->agreementRelation(ticket: $ticket)] as $found) {
			if ($found !== null) {
				$relations[] = $found;
			}
		}

		$stored = $ticket[self::FIELD] ?? [];
		if (is_array($stored) === true && array_values($stored) === $relations) {
			return;
		}

		// Merge, never replace: another listener may already have modified the data.
		$event->setModifiedData(array_merge((array)$event->getModifiedData(), [self::FIELD => $relations]));
	}//end record()

	/**
	 * The environment relation, or null without an environment of the ticket's client.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array{kind: string, title: string, detail: string}|null The relation.
	 */
	private function environmentRelation(array $ticket): ?array {
		$client = $ticket['client'] ?? null;
		$id     = $ticket['environment'] ?? null;
		if (is_string($client) === false || trim($client) === '' || is_string($id) === false || trim($id) === '') {
			return null;
		}

		$environment = $this->read(id: trim($id), register: self::ENVIRONMENT_REGISTER, schema: self::ENVIRONMENT_SCHEMA);
		if ($environment === null || ($environment['client'] ?? null) !== trim($client)) {
			return null;
		}

		$title = $this->appTitle(environment: $environment, category: ($ticket['category'] ?? null));
		if ($title === '') {
			$title = $this->text(value: ($environment['name'] ?? null));
		}

		$host = $this->text(value: ($environment['host'] ?? null));
		if ($title === '' && $host === '') {
			return null;
		}

		return ['kind' => 'environment', 'title' => $title, 'detail' => $host];
	}//end environmentRelation()

	/**
	 * The agreement relation from the governing shillinq contract, or null.
	 *
	 * Shillinq's contract names its counterparty by an address book reference
	 * (a contacts UID, or a `contacts://.../<uid>` URI). The bound: the
	 * contract's counterparty is the ticket's own client (that reference ends
	 * in the client's `contactsUid`), the contract is one we are paid under
	 * (`direction` outbound, a customer contract, never a supplier's) and it is
	 * neither a draft nor terminated. A contract staff linked by mistake to
	 * another organisation's ticket is left out.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array{kind: string, title: string, detail: string}|null The relation.
	 */
	private function agreementRelation(array $ticket): ?array {
		$client = $this->text(value: ($ticket['client'] ?? null));
		$id     = $this->text(value: ($ticket['contract'] ?? null));
		if ($client === '' || $id === '') {
			return null;
		}

		$contract = $this->read(id: $id, register: self::CONTRACT_REGISTER, schema: self::CONTRACT_SCHEMA);
		if ($contract === null
			|| ($contract['direction'] ?? null) !== 'outbound'
			|| in_array(($contract['status'] ?? 'draft'), ['draft', 'terminated'], true) === true
			|| $this->isClientsCounterparty(client: $client, reference: ($contract['counterpartyReference'] ?? null)) === false
		) {
			return null;
		}

		$title = $this->text(value: ($contract['title'] ?? null));
		if ($title === '') {
			return null;
		}

		return ['kind' => 'agreement', 'title' => $title, 'detail' => $this->text(value: ($contract['contractNumber'] ?? null))];
	}//end agreementRelation()

	/**
	 * Whether an address book reference names the ticket's own client.
	 *
	 * @param string $client    The ticket's client uuid.
	 * @param mixed  $reference The contract's counterpartyReference.
	 *
	 * @return bool True when the reference is the client's contactsUid or ends in it.
	 */
	private function isClientsCounterparty(string $client, mixed $reference): bool {
		$reference = $this->text(value: $reference);
		if ($reference === '') {
			return false;
		}

		$found = $this->read(id: $client, register: self::CLIENT_REGISTER, schema: self::CLIENT_SCHEMA);
		$uid   = $this->text(value: ($found['contactsUid'] ?? null));
		if ($uid === '') {
			return false;
		}

		$last = basename(rtrim($reference, '/'));
		if (str_ends_with(mb_strtolower($last), '.vcf') === true) {
			$last = substr($last, 0, -4);
		}

		return $reference === $uid || $last === $uid;
	}//end isClientsCounterparty()

	/**
	 * One object of another app as data, read server-side, or null.
	 *
	 * @param string $id       The object's uuid.
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	private function read(string $id, string $register, string $schema): ?array {
		try {
			// Server-side derivation of words only, bounded by the caller; the
			// saver (a portal reply, a sweep) need not read the other app.
			$found = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketRelationsListener: a related object could not be read; it is left out',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if ($found === null) {
			return null;
		}

		return (array)$found->getObject();
	}//end read()

	/**
	 * The ticket's app with its installed version, when the environment reports it.
	 *
	 * @param array<string, mixed> $environment The environment.
	 * @param mixed                $category    The ticket's category (the app).
	 *
	 * @return string The title, or '' when the app is not found.
	 */
	private function appTitle(array $environment, mixed $category): string {
		$wanted = mb_strtolower($this->text(value: $category));
		$apps   = $environment['apps'] ?? [];
		if ($wanted === '' || is_array($apps) === false) {
			return '';
		}

		foreach ($apps as $app) {
			if (is_array($app) === false) {
				continue;
			}

			$name = $this->text(value: ($app['name'] ?? null));
			if ($wanted !== mb_strtolower($name) && $wanted !== mb_strtolower($this->text(value: ($app['appId'] ?? null)))) {
				continue;
			}

			if ($name === '') {
				$name = $this->text(value: $category);
			}

			return trim($name . ' ' . $this->text(value: ($app['installedVersion'] ?? null)));
		}

		return '';
	}//end appTitle()

	/**
	 * A trimmed string, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
