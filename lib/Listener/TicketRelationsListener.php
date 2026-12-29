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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Portal\PortalContributionProvider;
use OCA\Pipelinq\Portal\PortalRequestTypes;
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
 * Beside it, `appName` holds the app the ticket is about as the ticket card
 * names it (board conduction/PtTicket 'App'): the app with its installed
 * version from that same environment, else the category in the organisation's
 * words.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
 */
class TicketRelationsListener extends TicketSaveListener {

	/**
	 * The ticket property that holds the relations.
	 *
	 * @var string
	 */
	public const FIELD = 'relations';

	/**
	 * The ticket property that holds the app the ticket is about, with its version.
	 *
	 * @var string
	 */
	public const APP_FIELD = 'appName';

	/**
	 * Stackiq's register slug.
	 *
	 * @var string
	 */
	public const ENVIRONMENT_REGISTER = 'stackiq';

	/**
	 * Stackiq's client environment schema slug (stackiq register.d
	 * client-environment-installation.json); there is no schema 'environment'.
	 *
	 * @var string
	 */
	public const ENVIRONMENT_SCHEMA = 'clientEnvironment';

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
	 * Set `relations` when it differs from what the ticket holds.
	 *
	 * @param ObjectSave $save The ticket being saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
	 */
	#[Override]
	protected function record(ObjectSave $save): void {
		$ticket      = $save->object;
		$environment = $this->clientEnvironment(ticket: $ticket);
		$fields      = $this->changedRelations(ticket: $ticket, environment: $environment);

		$appName = $this->appName(ticket: $ticket, environment: $environment);
		if ($appName !== $this->text(value: ($ticket[self::APP_FIELD] ?? null))) {
			$fields[self::APP_FIELD] = $appName;
		}

		if ($fields !== []) {
			$save->merge(fields: $fields);
		}
	}//end record()

	/**
	 * The relations as a field to write, or nothing when the ticket already holds them.
	 *
	 * @param array<string, mixed>      $ticket      The ticket as it will be saved.
	 * @param array<string, mixed>|null $environment The ticket's environment, null without one of its client.
	 *
	 * @return array<string, list<array{kind: string, title: string, detail: string}>> The field, or [].
	 */
	private function changedRelations(array $ticket, ?array $environment): array {
		$relations = array_values(
			array_filter(
				[$this->environmentRelation(ticket: $ticket, environment: $environment), $this->agreementRelation(ticket: $ticket)],
				static fn (?array $found): bool => $found !== null
			)
		);

		$stored = $ticket[self::FIELD] ?? [];
		if (is_array($stored) === true && array_values($stored) === $relations) {
			return [];
		}

		return [self::FIELD => $relations];
	}//end changedRelations()

	/**
	 * The environment relation, or null without an environment of the ticket's client.
	 *
	 * @param array<string, mixed>      $ticket      The ticket as it will be saved.
	 * @param array<string, mixed>|null $environment The ticket's environment, null without one of its client.
	 *
	 * @return array{kind: string, title: string, detail: string}|null The relation.
	 */
	private function environmentRelation(array $ticket, ?array $environment): ?array {
		if ($environment === null) {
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
	 * The ticket's environment when it belongs to the ticket's own client; null otherwise.
	 *
	 * @param array<string, mixed> $ticket The ticket as it will be saved.
	 *
	 * @return array<string, mixed>|null The environment.
	 */
	private function clientEnvironment(array $ticket): ?array {
		$client = $this->text(value: ($ticket['client'] ?? null));
		$id     = $this->text(value: ($ticket['environment'] ?? null));
		if (in_array('', [$client, $id], true) === true) {
			return null;
		}

		// Anders and N.v.t. name no environment, so there is nothing to read.
		if (array_key_exists($id, PortalRequestTypes::ESCAPES) === true) {
			return null;
		}

		// A missing environment reads as one without a client, so it is left out too.
		$environment = $this->read(id: $id, register: self::ENVIRONMENT_REGISTER, schema: self::ENVIRONMENT_SCHEMA);
		if (($environment['client'] ?? null) !== $client) {
			return null;
		}

		return $environment;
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
		if ($contract === null || $this->bindsClient(contract: $contract, client: $client) === false) {
			return null;
		}

		$title = $this->text(value: ($contract['title'] ?? null));
		if ($title === '') {
			return null;
		}

		return ['kind' => 'agreement', 'title' => $title, 'detail' => $this->text(value: ($contract['contractNumber'] ?? null))];
	}//end agreementRelation()

	/**
	 * Whether a contract is a live customer contract (outbound, not draft or terminated) with this client.
	 *
	 * @param array<string, mixed> $contract The shillinq contract.
	 * @param string               $client   The ticket's client uuid.
	 *
	 * @return bool True when the contract governs the client's tickets.
	 */
	private function bindsClient(array $contract, string $client): bool {
		if (($contract['direction'] ?? null) !== 'outbound'
			|| in_array(($contract['status'] ?? 'draft'), ['draft', 'terminated'], true) === true
		) {
			return false;
		}

		return $this->isClientsCounterparty(client: $client, reference: ($contract['counterpartyReference'] ?? null));
	}//end bindsClient()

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
	 * The app the ticket is about, as its card names it: with the installed version when
	 * the ticket's environment reports that app, else the category in the organisation's words.
	 *
	 * @param array<string, mixed>      $ticket      The ticket as it will be saved.
	 * @param array<string, mixed>|null $environment The ticket's environment, null without one of its client.
	 *
	 * @return string The app, or '' without a category.
	 */
	private function appName(array $ticket, ?array $environment): string {
		$category = $this->text(value: ($ticket['category'] ?? null));
		if ($category === '') {
			return '';
		}

		if ($environment !== null) {
			$title = $this->appTitle(environment: $environment, category: $category);
			if ($title !== '') {
				return $title;
			}
		}

		return (PortalContributionProvider::CATEGORY_LABELS[mb_strtolower($category)] ?? $category);
	}//end appName()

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
		if (is_array($apps) === false) {
			return '';
		}

		foreach ($apps as $app) {
			if ($this->isWanted(app: $app, wanted: $wanted) === true) {
				return $this->titleOf(app: $app, category: $category);
			}
		}

		return '';
	}//end appTitle()

	/**
	 * Whether one app of the environment is the one asked for.
	 *
	 * @param mixed  $app    One app of the environment.
	 * @param string $wanted The lower-cased category asked for.
	 *
	 * @return bool True when the entry is an app and the wanted one.
	 */
	private function isWanted(mixed $app, string $wanted): bool {
		return is_array($app) === true
			&& $this->isApp(app: $app, name: $this->text(value: ($app['name'] ?? null)), wanted: $wanted) === true;
	}//end isWanted()

	/**
	 * The app's title: its name, or the category when it has none, followed by its installed version.
	 *
	 * @param array<string, mixed> $app      The app asked for.
	 * @param mixed                $category The category as given.
	 *
	 * @return string The title.
	 */
	private function titleOf(array $app, mixed $category): string {
		$name = $this->text(value: ($app['name'] ?? null));
		if ($name === '') {
			$name = $this->text(value: $category);
		}

		return trim($name . ' ' . $this->text(value: ($app['installedVersion'] ?? null)));
	}//end titleOf()

	/**
	 * Whether an app entry is the wanted one, by its name or its app id.
	 *
	 * @param array<mixed> $app    The app entry.
	 * @param string       $name   The entry's name.
	 * @param string       $wanted The lower-cased wanted name or id.
	 *
	 * @return bool True when the name or the app id matches; never for an empty wanted name.
	 */
	private function isApp(array $app, string $name, string $wanted): bool {
		$keys = array_diff([mb_strtolower($name), mb_strtolower($this->text(value: ($app['appId'] ?? null)))], ['']);
		return in_array(needle: $wanted, haystack: $keys, strict: true);
	}//end isApp()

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

	/**
	 * The app configuration that names the ticket schema.
	 *
	 * @return IAppConfig The app configuration.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-what-it-belongs-to-without-uuids
	 */
	#[Override]
	protected function config(): IAppConfig {
		return $this->appConfig;
	}//end config()
}//end class
