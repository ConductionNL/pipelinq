<?php

/**
 * Pipelinq RenameDutchColumns Repair Step
 *
 * Moves stored data from the Dutch columns to the English ones the shillinq
 * register now declares. Covers every vocabulary cluster migrated so far, not
 * only amounts — the class was renamed from RenameDutchAmountColumns when the
 * second cluster landed, because one register-scoped step must carry them all.
 *
 * WHY THIS IS NEEDED. OpenRegister does not store an object as a JSON blob
 * keyed by property name — each schema property is a real, snake_cased COLUMN
 * in the per-schema shard table `oc_openregister_table_{register}_{schema}`.
 * On schema sync MagicMapper ADDS a column when the snake_cased property name
 * Is absent, and it NEVER renames: there is not a single `RENAME COLUMN` in
 * openregister. So renaming `bedrag` to `amount` in the register, on its own,
 * leaves the money in `bedrag` while every read looks at `amount` and finds
 * null. No error, no data loss, and invisible to the test suite, which asserts
 * against fixtures rather than migrated rows.
 *
 * For this app that is money: bedrag columns carry invoice, subsidy, payroll
 * and tax amounts.
 *
 * ALL FIFTY OWNERS MOVE TOGETHER. The map below covers every property name in
 * the cluster, and each was checked to be free of a collision with its English
 * target before being added. A register-scoped step cannot rename a column for
 * one owner and not the rest — the others would silently read null.
 *
 * SAFETY. Non-destructive and idempotent:
 *   - a column is renamed only when the OLD one exists and the NEW one does not;
 *   - where MagicMapper has already added an empty NEW column, the data is
 *     copied across and the old column is LEFT IN PLACE, so this is reversible
 *     and a re-run is a no-op;
 *   - two sources targeting one destination in a table are REFUSED, not merged;
 *   - nothing is deleted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Rename shillinq's Dutch amount columns to their English equivalents.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
 */
class RenameDutchColumns implements IRepairStep {
	/**
	 * Slug prefix of the registers in scope.
	 *
	 * Pipelinq owns THREE registers — `pipelinq`, `pipelinq-portal` and `sla` —
	 * and the renamed properties are spread across all of them. A single
	 * `pipelinq%` match covers the first two and silently skips `sla`, whose
	 * 55-sla-engine.json carries five of them: their columns would keep the
	 * Dutch name for ever while every read looked at the English one.
	 *
	 * @var array<int, string>
	 */
	private const REGISTER_SLUG_PREFIXES = ['pipelinq', 'sla'];

	/**
	 * Old snake_case column name => new snake_case column name.
	 *
	 * Snake_case, not camelCase: MagicMapper stores `requestedAmount` as
	 * `requested_amount`, and a camelCase column is exactly what its
	 * de-duplication path then drops.
	 *
	 * @var array<string, string>
	 */
	private const COLUMN_MAP = [
		'aangemaakt' => 'created',
		'aangemaakt_op' => 'created_on',
		'aangevraagd_door' => 'requested_by',
		'aangevraagd_namens' => 'requested_on_behalf_of',
		'aantal' => 'count',
		'actie' => 'action',
		'actor_rol' => 'actor_role',
		'adellijke_titel' => 'nobiliary_title',
		'balans_na' => 'balance_after',
		'bedrag' => 'amount',
		'beloning_waarde' => 'remuneration_value',
		'beschrijving' => 'description',
		'betrokkenen_create_endpoint' => 'involved_parties_create_endpoint',
		'betrokkenen_list_endpoint' => 'involved_parties_list_endpoint',
		'bewaartot' => 'retain_until',
		'bron' => 'source',
		'brp_persoon_id' => 'brp_person_id',
		'btw_class' => 'vat_class',
		'cache_verloopt_op' => 'cache_expires_on',
		'conditie' => 'condition',
		'drempel_type' => 'threshold_type',
		'drempel_waarde' => 'threshold_value',
		'einddatum' => 'end_date',
		'geboortedatum' => 'date_of_birth',
		'geboorteland' => 'birth_country',
		'geboorteplaats' => 'birth_place',
		'gebruikt_op' => 'used_on',
		'geheimhouding' => 'secrecy',
		'geinitieerd_door' => 'initiated_by',
		'gekoppeld_verzoek' => 'linked_request',
		'geldig_tot' => 'valid_to',
		'geldig_van' => 'valid_from',
		'gemeente_code' => 'municipality_code',
		'geslachtsnaam' => 'surname',
		'grondslag' => 'basis',
		'indicatie_geheim' => 'indication_secret',
		'ingangsdatum' => 'effective_date',
		'initiated_op' => 'initiated_on',
		'is_formeel_geldig' => 'is_formal_valid',
		'kanaal' => 'channel',
		'klant_id' => 'customer_id',
		'klantcontacten_create_endpoint' => 'customer_contacts_create_endpoint',
		'klantcontacten_list_endpoint' => 'customer_contacts_list_endpoint',
		'klantcontacten_patch_endpoint' => 'customer_contacts_patch_endpoint',
		'klantcontacten_update_endpoint' => 'customer_contacts_update_endpoint',
		'kosten_in_punten' => 'cost_in_points',
		'laatst_ontvangen_op' => 'latest_received_on',
		'laatste_synchronisatie' => 'last_synchronisation',
		'lokaal_opgevoerd_door' => 'local_entered_by',
		'lookup_verzoek_id' => 'lookup_request_id',
		'maak_klantcontact_composite_rule' => 'create_customer_contact_composite_rule',
		'maak_klantcontact_endpoint' => 'create_customer_contact_endpoint',
		'max_per_klant_per_periode' => 'max_per_customer_per_period',
		'max_per_klant_periode' => 'max_per_customer_period',
		'merk' => 'brand',
		'met_at' => 'with_at',
		'naam' => 'name',
		'notitie' => 'note',
		'opgehaald_op' => 'fetched_on',
		'partijen_create_endpoint' => 'parties_create_endpoint',
		'partijen_list_endpoint' => 'parties_list_endpoint',
		'per_klant_limiet' => 'per_customer_limit',
		'pipelinq_entiteit' => 'pipelinq_entity',
		'prioriteit' => 'priority',
		'referentienummer_rule' => 'reference_number_rule',
		'regel_id' => 'rule_id',
		'response_bevat_geheimhouding' => 'response_contains_secrecy',
		'response_duur_ms' => 'response_duration_ms',
		'response_tijdstip' => 'response_moment',
		'retentie_tot' => 'retention_to',
		'startdatum' => 'start_date',
		'taal' => 'language',
		'tier_behaald_op' => 'tier_achieved_on',
		'tier_geldig_tot' => 'tier_valid_to',
		'tijdstip' => 'moment',
		'token_levensduur_seconden' => 'token_lifespan_seconds',
		'uitgegeven_aan' => 'issued_in',
		'uitgegeven_op' => 'issued_on',
		'validatie_tijdstip' => 'validation_moment',
		'valuta' => 'currency',
		'verblijfplaats' => 'residence',
		'vervalt_op' => 'expires_on',
		'verwerkt_door' => 'processed_by',
		'verzoek_id' => 'request_id',
		'verzoek_tijdstip' => 'request_moment',
		'voorletters' => 'initials',
		'voornamen' => 'given_names',
		'voorraad' => 'stock',
		'voorvoegsel' => 'name_prefix',
		'zaak_id' => 'case_id',
		'zaaktype' => 'case_type',
		'beloning_code' => 'reward_code',
		'beloning_type' => 'reward_type',
		'beperkt' => 'limited',
		'brondocument' => 'source_document',
		'bronsysteem' => 'source_system',
		'contactmoment_id' => 'interaction_id',
		'created_contactmoment_id' => 'created_interaction_id',
		'current_balans' => 'current_balance',
		'doelbinding' => 'purpose_binding',
		'downgrade_beleid' => 'downgrade_policy',
		'elfproef_score' => 'eleven_test_score',
		'formule' => 'formula',
		'geslacht' => 'gender',
		'ingevoerd_bsn' => 'entered_bsn',
		'initiale_balans' => 'initial_balance',
		'ip_adres' => 'ip_address',
		'kost_basis_eur' => 'cost_basis_eur',
		'secret_kluis_ref' => 'secret_vault_ref',
		'uitkomst' => 'outcome',
		'upgrade_beleid' => 'upgrade_policy',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[Override]
	public function getName(): string {
		return 'Move pipelinq data from the Dutch columns to the English ones';
	}//end getName()

	/**
	 * Run the column migration across every pipelinq shard table.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[Override]
	public function run(IOutput $output): void {
		$tables = $this->shardTables();
		if ($tables === []) {
			$output->info('RenameDutchColumns: no pipelinq shard tables on this install; nothing to do.');
			return;
		}

		$tally = ['renamed' => 0, 'copied' => 0, 'refused' => 0];
		foreach ($tables as $table) {
			foreach ($this->migrateTable(table: new ShardTable(name: $table, columns: $this->columnsOf(table: $table))) as $outcome) {
				$tally[$outcome]++;
			}
		}

		$output->info(
			'RenameDutchColumns: ' . $tally['renamed'] . ' renamed, ' . $tally['copied'] . ' back-filled, '
			. $tally['refused'] . ' refused, across ' . count($tables) . ' shard table(s).'
		);
	}//end run()

	/**
	 * Migrate every mapped Dutch column a shard table holds.
	 *
	 * @param ShardTable $table The table and its columns.
	 *
	 * @return array<int, string> One outcome (renamed / copied / refused) per column that changed or was refused.
	 */
	private function migrateTable(ShardTable $table): array {
		$outcomes = [];
		foreach (array_keys(self::COLUMN_MAP) as $old) {
			if (in_array($old, $table->columns, true) === false) {
				continue;
			}

			$outcome = $this->migrateColumn(table: $table, old: $old);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end migrateTable()

	/**
	 * Move one Dutch column to its English name: rename it, back-fill the English
	 * one when both exist, or refuse when two sources compete for it.
	 *
	 * @param ShardTable $table The table and its columns.
	 * @param string     $old   The Dutch column.
	 *
	 * @return string|null The outcome, or null when the statement failed.
	 */
	private function migrateColumn(ShardTable $table, string $old): ?string {
		$new = self::COLUMN_MAP[$old];
		if ($this->hasCollision(columns: $table->columns, target: $new) === true) {
			$this->logger->warning(
				'RenameDutchColumns: two sources target one destination; migrating neither.',
				['table' => $table->name, 'source' => $old, 'destination' => $new]
			);
			return 'refused';
		}

		if (in_array($new, $table->columns, true) === false) {
			return $this->outcomeOf(sql: $this->renameSql(table: $table, old: $old), outcome: 'renamed');
		}

		return $this->outcomeOf(sql: $this->backfillSql(table: $table, old: $old), outcome: 'copied');
	}//end migrateColumn()

	/**
	 * The statement renaming a Dutch column to its English name.
	 *
	 * @param ShardTable $table The table.
	 * @param string     $old   The Dutch column.
	 *
	 * @return string The SQL.
	 */
	private function renameSql(ShardTable $table, string $old): string {
		return 'ALTER TABLE ' . $this->quote(identifier: $table->name) . ' RENAME COLUMN '
			. $this->quote(identifier: $old) . ' TO ' . $this->quote(identifier: self::COLUMN_MAP[$old]);
	}//end renameSql()

	/**
	 * The statement copying a Dutch column into its empty English one.
	 *
	 * @param ShardTable $table The table.
	 * @param string     $old   The Dutch column.
	 *
	 * @return string The SQL.
	 */
	private function backfillSql(ShardTable $table, string $old): string {
		$qTable = $this->quote(identifier: $table->name);
		$qNew = $this->quote(identifier: self::COLUMN_MAP[$old]);
		$qOld = $this->quote(identifier: $old);
		return 'UPDATE ' . $qTable . ' SET ' . $qNew . ' = ' . $qOld
			. ' WHERE ' . $qNew . ' IS NULL AND ' . $qOld . ' IS NOT NULL';
	}//end backfillSql()

	/**
	 * Run a statement and name its outcome when it succeeds.
	 *
	 * @param string $sql     The statement.
	 * @param string $outcome The outcome on success.
	 *
	 * @return string|null The outcome, or null when the statement failed.
	 */
	private function outcomeOf(string $sql, string $outcome): ?string {
		if ($this->exec(sql: $sql) === true) {
			return $outcome;
		}

		return null;
	}//end outcomeOf()

	/**
	 * Whether another mapped source already targets the same destination here.
	 *
	 * @param array<int, string> $columns Column names present in the table.
	 * @param string $target The destination column name.
	 *
	 * @return bool True when two sources compete for one destination.
	 */
	private function hasCollision(array $columns, string $target): bool {
		$sources = 0;
		foreach (self::COLUMN_MAP as $old => $new) {
			if ($new === $target && in_array($old, $columns, true) === true) {
				$sources++;
			}
		}

		return $sources > 1;
	}//end hasCollision()

	/**
	 * Resolve the shard tables of every register whose slug starts with the prefix.
	 *
	 * Table discovery goes through information_schema, NOT IDBConnection:
	 * OCP\IDBConnection exposes neither getSchema() nor getPrefix(), and calling
	 * either is a runtime fatal that `php -l` and phpcs both report as clean.
	 * Matching anchors on the `openregister_table_` MARKER rather than a computed
	 * prefix, because getTableName('') yields the literal `*PREFIX*` placeholder
	 * which a raw information_schema string never resolves.
	 *
	 * @return array<int, string>
	 */
	private function shardTables(): array {
		$ids = $this->registerIds();
		if ($ids === []) {
			return [];
		}

		$names = $this->openRegisterTableNames();
		if ($names === []) {
			return [];
		}

		$markers = $this->shardMarkers(ids: $ids);
		$tables = [];
		foreach ($names as $name) {
			if ($this->isShardOfAny(name: $name, markers: $markers) === true) {
				$tables[] = $name;
			}
		}

		return array_values(array_unique($tables));
	}//end shardTables()

	/**
	 * The table-name marker of each register's shard tables.
	 *
	 * @param array<int, mixed> $ids The register ids.
	 *
	 * @return array<int, string> The markers.
	 */
	private function shardMarkers(array $ids): array {
		$markers = [];
		foreach ($ids as $id) {
			$markers[] = 'openregister_table_' . ((int)$id) . '_';
		}

		return $markers;
	}//end shardMarkers()

	/**
	 * Whether a table is a shard table of one of the registers: a marker followed by digits only.
	 *
	 * @param string             $name    The table name.
	 * @param array<int, string> $markers The registers' markers.
	 *
	 * @return bool True when it is one of their shard tables.
	 */
	private function isShardOfAny(string $name, array $markers): bool {
		foreach ($markers as $marker) {
			$offset = strpos($name, $marker);
			if ($offset !== false && ctype_digit(substr($name, ($offset + strlen($marker)))) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Ids of every register whose slug starts with the prefix.
	 *
	 * Split out of shardTables() only to keep that method under phpmd's
	 * cyclomatic-complexity limit; the behaviour is unchanged.
	 *
	 * @return array<int, mixed>
	 */
	private function registerIds(): array {
		try {
			$ids = [];
			foreach (self::REGISTER_SLUG_PREFIXES as $prefix) {
				$rows = $this->db->executeQuery(
					'SELECT id FROM `*PREFIX*openregister_registers` WHERE slug LIKE ?',
					[$prefix . '%']
				)->fetchAll(\PDO::FETCH_COLUMN);
				$ids = array_merge($ids, (array)$rows);
			}

			return array_values(array_unique($ids));
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not resolve the registers; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}
	}

	/**
	 * Every table name containing the openregister shard marker.
	 *
	 * @return array<int, string>
	 */
	private function openRegisterTableNames(): array {
		try {
			$stmt = $this->db->prepare(
				'SELECT table_name FROM information_schema.tables WHERE table_name LIKE :pattern'
			);
			$stmt->bindValue('pattern', '%openregister\_table\_%');
			$stmt->execute();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not list tables; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		$names = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row['table_name'] ?? '');
			if ($name !== '') {
				$names[] = $name;
			}
		}

		return $names;
	}//end openRegisterTableNames()

	/**
	 * List the column names of a table.
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 */
	private function columnsOf(string $table): array {
		try {
			$stmt = $this->db->prepare(
				'SELECT column_name FROM information_schema.columns WHERE table_name = :table'
			);
			$stmt->bindValue('table', $table);
			$stmt->execute();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not read columns; skipping table.',
				['table' => $table, 'exception' => $e->getMessage()]
			);
			return [];
		}

		$columns = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row['column_name'] ?? '');
			if ($name !== '') {
				$columns[] = $name;
			}
		}

		return $columns;
	}//end columnsOf()

	/**
	 * Execute one statement, logging and swallowing failure.
	 *
	 * @param string $sql The statement.
	 *
	 * @return bool Whether it succeeded.
	 */
	private function exec(string $sql): bool {
		try {
			$this->db->executeStatement($sql);
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchColumns: statement failed; leaving the column as it was.',
				['sql' => $sql, 'exception' => $e->getMessage()]
			);
			return false;
		}

	}//end exec()

	/**
	 * Quote an identifier for the active platform.
	 *
	 * @param string $identifier Table or column name.
	 *
	 * @return string
	 */
	private function quote(string $identifier): string {
		return $this->db->getDatabasePlatform()->quoteSingleIdentifier($identifier);
	}//end quote()
}//end class
