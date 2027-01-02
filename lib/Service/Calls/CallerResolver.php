<?php

/**
 * Pipelinq CallerResolver.
 *
 * Finds who a phone number belongs to in pipelinq, and what is open for them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Calls
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-04-kcc-agent-panel/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Calls;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a caller's number to pipelinq clients and contacts, with their open tickets.
 *
 * The comparison is EXACT over full E.164 numbers. Not a suffix, not the last
 * nine digits: +31612345678 and +49612345678 are different people, and an
 * agent says the name on screen out loud before anybody can check it.
 *
 * The mirror reads in system context, because a call arrives from a telephony
 * platform and no user is signed in while it is resolved. What it returns is
 * stored on the mirrored call, which only the server reads. The agent panel
 * looks the number up again as the signed-in agent, with access checks on.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
class CallerResolver {

	use ResolvesRegister;

	/**
	 * How many clients or contacts are read per schema. An install with more
	 * rows than this misses matches beyond it: the same bound the screen pop has.
	 */
	private const SCAN_LIMIT = 500;

	/**
	 * How many open tickets are stored per match.
	 */
	private const TICKET_LIMIT = 10;

	/**
	 * The mirror's reads: system context, no user is signed in while a call arrives.
	 */
	private const SYSTEM = ['rbac' => false, 'multitenancy' => false];

	/**
	 * The agent panel's reads: as the signed-in user, access checks and organisation scoping on.
	 */
	private const SIGNED_IN_USER = ['rbac' => true, 'multitenancy' => true];

	/**
	 * Ticket statuses that mean the matter is over.
	 */
	private const CLOSED_STATUSES = ['resolved', 'completed', 'rejected', 'converted', 'closed'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Reads which register and schemas pipelinq uses.
	 * @param ContainerInterface $container Finds OpenRegister's object service at run time.
	 * @param PhoneNormaliser $phoneNormaliser Brings a stored number to E.164.
	 * @param LoggerInterface $logger Logger. A caller's number MUST NOT be written here.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private PhoneNormaliser $phoneNormaliser,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The clients and contacts that have this number, each with their open tickets.
	 *
	 * @param string $e164 The caller's number in E.164. Empty means withheld: nobody matches.
	 *
	 * @return array<int, array{type: string, id: string, name: string, openTickets: array<int, array{id: string, title: string, status: string}>}>
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	public function inPipelinq(string $e164): array {
		return $this->matches(e164: $e164, access: self::SYSTEM);
	}//end inPipelinq()

	/**
	 * The clients and contacts that have this number, read as the signed-in user with access checks on.
	 *
	 * The agent panel asks this: what the mirror resolved in system context is
	 * never shown to an agent, so the number is looked up again as the agent.
	 *
	 * @param string $e164 The caller's number in E.164. Empty means withheld: nobody matches.
	 *
	 * @return array<int, array{type: string, id: string, name: string, openTickets: array<int, array{id: string, title: string, status: string}>}>
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	public function inPipelinqForSignedInUser(string $e164): array {
		return $this->matches(e164: $e164, access: self::SIGNED_IN_USER);
	}//end inPipelinqForSignedInUser()

	/**
	 * The clients and contacts that have this number, read with these access flags.
	 *
	 * @param string $e164 The caller's number in E.164.
	 * @param array{rbac: bool, multitenancy: bool} $access OpenRegister's access flags for every read.
	 *
	 * @return array<int, array{type: string, id: string, name: string, openTickets: array<int, array{id: string, title: string, status: string}>}>
	 */
	private function matches(string $e164, array $access): array {
		$register = $this->resolvedRegisterId();
		if ($e164 === '' || $register === '') {
			return [];
		}

		$matches = [];
		foreach (['client', 'contact'] as $type) {
			$schema = $this->appConfig->getValueString(Application::APP_ID, $type . '_schema', '');
			if ($schema === '') {
				continue;
			}

			$matches = array_merge(
				$matches,
				$this->matchesOfType(e164: $e164, read: ['register' => $register, 'schema' => $schema, 'type' => $type], access: $access)
			);
		}

		return $matches;
	}//end matches()

	/**
	 * The rows of one schema (clients or contacts) that have this number, each with its open tickets.
	 *
	 * @param string                                          $e164   The caller's number in E.164.
	 * @param array{register: string, schema: string, type: string} $read   The register, the schema and its type.
	 * @param array{rbac: bool, multitenancy: bool}           $access OpenRegister's access flags for every read.
	 *
	 * @return array<int, array{type: string, id: string, name: string, openTickets: array<int, array{id: string, title: string, status: string}>}>
	 */
	private function matchesOfType(string $e164, array $read, array $access): array {
		$matches = [];
		foreach ($this->read(
			query: ['register' => $read['register'], 'schema' => $read['schema'], 'filters' => [], 'limit' => self::SCAN_LIMIT],
			access: $access
		) as $row) {
			$id = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			if ($id === '' || $this->hasNumber(row: $row, e164: $e164) === false) {
				continue;
			}

			$matches[] = [
				'type' => $read['type'],
				'id' => $id,
				'name' => (string)($row['name'] ?? ''),
				'openTickets' => $this->openTickets(register: $read['register'], type: $read['type'], id: $id, access: $access),
			];
		}

		return $matches;
	}//end matchesOfType()

	/**
	 * The rows of other apps that carry the caller's phone number or one of their BSN/KVK numbers.
	 *
	 * Only where each row lives and its name: see {@see ElsewhereResolver}.
	 *
	 * @param string $e164 The caller's number in E.164, or '' when withheld.
	 * @param array<int, array{kind: string, value: string}> $identifiers The caller's BSN/KVK numbers.
	 *
	 * @return array<int, array{app: string, register: string, schema: string, id: string, name: string}>
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	public function elsewhere(string $e164, array $identifiers): array {
		return (new ElsewhereResolver(container: $this->container, logger: $this->logger))->elsewhere(e164: $e164, identifiers: $identifiers);
	}//end elsewhere()

	/**
	 * Whether a client or contact carries exactly this number.
	 *
	 * @param array<string, mixed> $row The client or contact.
	 * @param string $e164 The caller's number.
	 *
	 * @return bool True on an exact E.164 match.
	 */
	private function hasNumber(array $row, string $e164): bool {
		foreach (['phone', 'phoneNumber', 'mobile', 'telephone'] as $field) {
			$stored = ($row[$field] ?? '');
			if (is_string($stored) === false || trim($stored) === '') {
				continue;
			}

			if ($this->phoneNormaliser->normaliseForOrg($stored)['e164'] === $e164) {
				return true;
			}
		}

		return false;
	}//end hasNumber()

	/**
	 * The tickets of one client or contact that are not closed.
	 *
	 * @param string $register The register.
	 * @param string $type Either client or contact: also the ticket field that points at them.
	 * @param string $id Their id.
	 * @param array{rbac: bool, multitenancy: bool} $access OpenRegister's access flags.
	 *
	 * @return array<int, array{id: string, title: string, status: string}>
	 */
	private function openTickets(string $register, string $type, string $id, array $access): array {
		$schema = $this->appConfig->getValueString(Application::APP_ID, 'ticket_schema', '');
		if ($schema === '') {
			return [];
		}

		$open = [];
		foreach ($this->read(
			query: ['register' => $register, 'schema' => $schema, 'filters' => [$type => $id], 'limit' => 100],
			access: $access
		) as $ticket) {
			$status = (string)($ticket['status'] ?? 'new');
			// Checked again here: a store that ignored the filter must not put
			// somebody else's ticket beside this caller.
			if (($ticket[$type] ?? '') !== $id || in_array($status, self::CLOSED_STATUSES, true) === true) {
				continue;
			}

			$open[] = [
				'id' => (string)($ticket['id'] ?? ($ticket['uuid'] ?? '')),
				'title' => (string)($ticket['title'] ?? ''),
				'status' => $status,
			];
			if (count($open) === self::TICKET_LIMIT) {
				break;
			}
		}

		return $open;
	}//end openTickets()

	/**
	 * Read rows of one schema, in system context or as the signed-in user, as plain arrays.
	 *
	 * @param array{register: string, schema: string, filters: array<string, mixed>, limit: int} $query The register, schema, filters, limit.
	 * @param array{rbac: bool, multitenancy: bool} $access OpenRegister's access flags.
	 *
	 * @return array<int, array<string, mixed>> The rows; empty when the read failed.
	 */
	private function read(array $query, array $access): array {
		try {
			$rows = $this->findRows(query: $query, access: $access);
		} catch (Throwable $e) {
			$this->logger->warning('CallerResolver: a read failed', ['schema' => $query['schema'], 'exception' => $e->getMessage()]);
			return [];
		}

		return $this->asArrays(rows: $rows);
	}//end read()

	/**
	 * Ask OpenRegister's object service for the rows of one schema.
	 *
	 * @param array{register: string, schema: string, filters: array<string, mixed>, limit: int} $query The register, schema, filters, limit.
	 * @param array{rbac: bool, multitenancy: bool} $access OpenRegister's access flags.
	 *
	 * @return iterable<mixed> The rows as the object service answers them.
	 */
	private function findRows(array $query, array $access): iterable {
		$filters = array_merge(['register' => $query['register'], 'schema' => $query['schema']], $query['filters']);

		return (array)$this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->findAll(
			config: ['filters' => $filters, 'limit' => $query['limit']],
			_rbac: $access['rbac'],
			_multitenancy: $access['multitenancy'],
		);
	}//end findRows()

	/**
	 * The rows that are arrays or serialise to one, as plain arrays.
	 *
	 * @param iterable<mixed> $rows The rows as the object service answers them.
	 *
	 * @return array<int, array<string, mixed>> The rows as plain arrays.
	 */
	private function asArrays(iterable $rows): array {
		$out = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$out[] = $row;
			}
		}

		return $out;
	}//end asArrays()
}//end class
