<?php

/**
 * Pipelinq TicketFollowerNamesListener.
 *
 * Keeps the names of the client's contacts who follow a ticket on the ticket,
 * so the client portal can list them without contact UUIDs leaving the server.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `followerNames` on every ticket save, in memory before the save (like
 * TicketHandlerNameListener): the full names of the reporting `contact` and of
 * the `followers`, reporter first, each name once; and `reporterName`, the
 * reporting contact's full name alone (client-request-reporter). Only a contact whose
 * `client` is the ticket's own `client` counts, so a ticket never names
 * someone of another organisation. A ticket without a client names nobody.
 * A ticket without a reporting contact keeps the `reporterName` it was given
 * (a team or a submitter not on file), and says so in `reporterKind` ("team"),
 * so a portal can word its line as "vraag van Team Communicatie".
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
 */
class TicketFollowerNamesListener extends TicketSaveListener {
	use ResolvesRegister;

	/**
	 * The ticket property that holds the followers' names.
	 *
	 * @var string
	 */
	public const FIELD = 'followerNames';

	/**
	 * The ticket property that holds the reporting contact's full name
	 * (client-request-reporter, board conduction/PtTicket 'Gemeld door').
	 *
	 * @var string
	 */
	public const REPORTER_FIELD = 'reporterName';

	/**
	 * The ticket property that says the reporter is not a contact on file:
	 * "team" when the ticket has no reporting contact but was given a
	 * `reporterName`, else empty (board commonground/PtStart 'vraag van
	 * Team Communicatie').
	 *
	 * @var string
	 */
	public const REPORTER_KIND_FIELD = 'reporterKind';

	/**
	 * The `reporterKind` of a reporter that is not a contact on file.
	 *
	 * @var string
	 */
	public const REPORTER_KIND_TEAM = 'team';

	/**
	 * At most this many contacts are read for one ticket.
	 *
	 * @var integer
	 */
	public const MAX_FOLLOWERS = 20;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads the followed contacts.
	 * @param IAppConfig             $appConfig     The app configuration (register, schemas).
	 * @param LoggerInterface        $logger        Logs a contact that could not be read.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Set `followerNames` when it differs from what the ticket holds.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket  = $save->object;
		$changes = $this->changes(ticket: $ticket);
		if ($changes === []) {
			return;
		}

		$save->merge(fields: $changes);
	}//end record()

	/**
	 * The name fields that differ from what the ticket holds.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array<string, mixed> The fields to write, empty when both hold.
	 */
	private function changes(array $ticket): array {
		$changes = [];
		$names   = $this->names(ticket: $ticket);
		$stored  = $ticket[self::FIELD] ?? [];
		if (is_array($stored) === false || array_values($stored) !== $names) {
			$changes[self::FIELD] = $names;
		}

		$changes = array_merge($changes, $this->reporterChange(ticket: $ticket));

		return array_merge($changes, $this->reporterKindChange(ticket: array_merge($ticket, $changes)));
	}//end changes()

	/**
	 * The `reporterKind` to write, empty when it holds: "team" for a ticket
	 * without a reporting contact that was given a `reporterName`, else ''.
	 * An empty kind on a ticket that holds none (or null) writes nothing.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved, with its new names.
	 *
	 * @return array<string, string> The field to write, or nothing.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
	 */
	private function reporterKindChange(array $ticket): array {
		$kind     = '';
		$reporter = $ticket[self::REPORTER_FIELD] ?? '';
		if ($this->hasContact(ticket: $ticket) === false && is_string($reporter) === true && trim($reporter) !== '') {
			$kind = self::REPORTER_KIND_TEAM;
		}

		if (($ticket[self::REPORTER_KIND_FIELD] ?? '') === $kind) {
			return [];
		}

		return [self::REPORTER_KIND_FIELD => $kind];
	}//end reporterKindChange()

	/**
	 * The `reporterName` to write, empty when it holds. A ticket without a
	 * reporting contact keeps the reporter it was given (a team or a submitter
	 * not on file, as an example set or a web form writes it); only a contact's
	 * name is derived.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array<string, string> The field to write, or nothing.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
	 */
	private function reporterChange(array $ticket): array {
		if ($this->hasContact(ticket: $ticket) === false) {
			return [];
		}

		$reporter = $this->reporterName(ticket: $ticket);
		if (($ticket[self::REPORTER_FIELD] ?? '') === $reporter) {
			return [];
		}

		return [self::REPORTER_FIELD => $reporter];
	}//end reporterChange()

	/**
	 * Whether the ticket names a reporting contact.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return bool True when `contact` is a non-empty id.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-reported-its-request
	 */
	private function hasContact(array $ticket): bool {
		$contact = $ticket['contact'] ?? null;
		return is_string($contact) === true && trim($contact) !== '';
	}//end hasContact()

	/**
	 * The reporting contact's full name when it belongs to the ticket's client, else ''.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return string The name.
	 */
	private function reporterName(array $ticket): string {
		$client = $ticket['client'] ?? null;
		if (is_string($client) === false || trim($client) === '') {
			return '';
		}

		$contact = (string)$ticket['contact'];

		return $this->nameOf(id: trim($contact), client: trim($client));
	}//end reporterName()

	/**
	 * The names of the reporter and the followers of the ticket's own client.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return list<string> The names, reporter first, each once.
	 */
	private function names(array $ticket): array {
		$client = $ticket['client'] ?? null;
		if (is_string($client) === false || trim($client) === '') {
			return [];
		}

		$names = [];
		foreach (array_slice($this->contactIds(ticket: $ticket), 0, self::MAX_FOLLOWERS) as $id) {
			$name = $this->nameOf(id: $id, client: trim($client));
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}

		return $names;
	}//end names()

	/**
	 * The reporting contact's id, then the followers' ids, each once.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return list<string> The contact ids.
	 */
	private function contactIds(array $ticket): array {
		$ids       = [];
		$followers = $ticket['followers'] ?? [];
		if (is_array($followers) === false) {
			$followers = [];
		}

		foreach ([($ticket['contact'] ?? null), ...array_values($followers)] as $id) {
			if (is_string($id) === true && trim($id) !== '' && in_array(trim($id), $ids, true) === false) {
				$ids[] = trim($id);
			}
		}

		return $ids;
	}//end contactIds()

	/**
	 * A contact's full name when it belongs to the given client, else ''.
	 *
	 * @param string $id     The contact UUID.
	 * @param string $client The ticket's client UUID.
	 *
	 * @return string The name.
	 */
	private function nameOf(string $id, string $client): string {
		$data = $this->contactData(id: $id);
		if (($data['client'] ?? null) !== $client || is_string($data['name'] ?? null) === false) {
			return '';
		}

		return trim($data['name']);
	}//end nameOf()

	/**
	 * A contact's stored data, read without the saver's rights.
	 *
	 * @param string $id The contact UUID.
	 *
	 * @return array<string, mixed> The data, or [] when the register is not set up or the contact cannot be read.
	 */
	private function contactData(string $id): array {
		$options = $this->contactOptions();
		if ($options === null) {
			return [];
		}

		$contact = $this->readContact(id: $id, options: $options);
		if ($contact === null) {
			return [];
		}

		return (array)$contact->getObject();
	}//end contactData()

	/**
	 * Where contacts are stored, or null when the register is not set up.
	 *
	 * @return ObjectFindOptions|null The register and contact schema.
	 */
	private function contactOptions(): ?ObjectFindOptions {
		$register = $this->resolvedRegisterId();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return new ObjectFindOptions(register: $register, schema: $schema);
	}//end contactOptions()

	/**
	 * One contact, read without the saver's rights, or null when it cannot be read.
	 *
	 * @param string            $id      The contact UUID.
	 * @param ObjectFindOptions $options The register and contact schema.
	 *
	 * @return ObjectEntityInterface|null The contact entity.
	 */
	private function readContact(string $id, ObjectFindOptions $options): ?ObjectEntityInterface {
		try {
			// Server-side derivation of names only, bounded to the ticket's own
			// client by the caller; the saver (a portal reply, a sweep) need not read contacts.
			return $this->objectService->find(id: $id, options: $options, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketFollowerNamesListener: a followed contact could not be read; it is left out',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end readContact()

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-who-follows-its-request
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()
}//end class
