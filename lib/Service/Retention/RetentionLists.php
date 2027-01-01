<?php

/**
 * Pipelinq RetentionLists.
 *
 * The destruction lists that hold clients or contact persons, as page rows.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Retention;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCP\IAppConfig;
use Throwable;

/**
 * Reads OpenRegister's destruction lists and keeps the entries about clients and contact persons.
 *
 * It writes nothing: approving and rejecting a list are OpenRegister's archival routes.
 *
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */
class RetentionLists {
	/**
	 * Statuses a records officer can still approve or reject.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_STATUSES = ['in_review', 'awaiting_second_approval'];

	/**
	 * The most tickets or leads counted for one client.
	 *
	 * @var int
	 */
	private const REFERENCE_LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param DestructionListRepositoryInterface $lists   OpenRegister's destruction lists.
	 * @param DestructionReviewServiceInterface  $reviews Reads a list's entries.
	 * @param ObjectServiceInterface             $objects OpenRegister's object service, for the ticket and lead counts.
	 * @param IAppConfig                         $config   The app config holding the client, contact, ticket and lead schema ids.
	 * @param RegisterResolverServiceInterface   $register Finds the app's register, which the ticket and lead counts read.
	 */
	public function __construct(
		private DestructionListRepositoryInterface $lists,
		private DestructionReviewServiceInterface $reviews,
		private ObjectServiceInterface $objects,
		private IAppConfig $config,
		private RegisterResolverServiceInterface $register,
	) {
	}//end __construct()

	/**
	 * Whether OpenRegister has a register for destruction lists.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
	 */
	public function isConfigured(): bool {
		return $this->lists->isConfigured();
	}//end isConfigured()

	/**
	 * One row per destruction list that holds a client or a contact person, newest first.
	 *
	 * @return array<int, array<string, mixed>> The rows: id, created, status, clients, contacts, tickets, leads, canDecide.
	 *
	 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
	 */
	public function rows(): array {
		$rows = [];
		foreach ($this->lists->findLists(statuses: null) as $list) {
			$data   = $list->getObject();
			$counts = $this->countsOf(entries: $this->reviews->entries(listData: $data));
			if ($counts['clients'] + $counts['contacts'] === 0) {
				continue;
			}

			$status = (string) ($data['status'] ?? '');
			$rows[] = [
				'id'        => $list->getUuid(),
				'created'   => $data['createdAt'] ?? null,
				'status'    => $status,
				'clients'   => $counts['clients'],
				'contacts'  => $counts['contacts'],
				'tickets'   => $counts['tickets'],
				'leads'     => $counts['leads'],
				'canDecide' => in_array($status, self::OPEN_STATUSES, true),
			];
		}

		usort($rows, static fn (array $a, array $b): int => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));

		return $rows;
	}//end rows()

	/**
	 * How many clients and contact persons a list holds, and the tickets and leads that still point at its clients.
	 *
	 * @param array<int, mixed> $entries The list's entries.
	 *
	 * @return array{clients: int, contacts: int, tickets: int, leads: int} The counts.
	 */
	private function countsOf(array $entries): array {
		$counts  = ['clients' => 0, 'contacts' => 0, 'tickets' => 0, 'leads' => 0];
		$clients = $this->identifiers(key: 'client_schema', slug: 'client');
		$contact = $this->identifiers(key: 'contact_schema', slug: 'contact');
		foreach ($entries as $entry) {
			$schema = (string) ($entry['schema'] ?? '');
			if (in_array($schema, $contact, true) === true) {
				$counts['contacts']++;
				continue;
			}

			if (in_array($schema, $clients, true) === true) {
				$counts['clients']++;
				$counts['tickets'] += $this->referencesTo(schemaKey: 'ticket_schema', clientId: (string) ($entry['uuid'] ?? ''));
				$counts['leads']   += $this->referencesTo(schemaKey: 'lead_schema', clientId: (string) ($entry['uuid'] ?? ''));
			}
		}

		return $counts;
	}//end countsOf()

	/**
	 * The identifiers a schema goes by: its slug and the id the app config holds.
	 *
	 * @param string $key  The app config key.
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, string> The identifiers.
	 */
	private function identifiers(string $key, string $slug): array {
		$configured = $this->config->getValueString(AppIdentity::APP_ID, $key, '');
		if ($configured === '') {
			return [$slug];
		}

		return [$slug, $configured];
	}//end identifiers()

	/**
	 * How many objects of a schema point at a client; a failed read, or an unset register or schema, counts as 0.
	 *
	 * OpenRegister answers a listing without a register with nothing, so the read names the app's register and
	 * the configured schema id.
	 *
	 * @param string $schemaKey The app config key of the schema (ticket_schema or lead_schema).
	 * @param string $clientId  The client's uuid.
	 *
	 * @return int The number of objects.
	 */
	private function referencesTo(string $schemaKey, string $clientId): int {
		$register = $this->register->resolve();
		$schema   = $this->config->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($clientId === '' || $register === '' || $schema === '') {
			return 0;
		}

		try {
			$filters = ['register' => $register, 'schema' => $schema, 'client' => $clientId];
			return count($this->objects->findAll(config: ['filters' => $filters, 'limit' => self::REFERENCE_LIMIT]));
		} catch (Throwable) {
			return 0;
		}
	}//end referencesTo()
}//end class
