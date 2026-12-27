<?php

/**
 * Pipelinq register access sync
 *
 * The register fragments `register.d/99-zzz-register-access-registers.json`
 * and `register.d/99-zzz-register-access.json` close
 * pipelinq's registers to the built-in staff group `sales` (and the system
 * account). Two groups a deployment picks cannot be named in a file, so this
 * class writes them into OpenRegister:
 *
 * - the CRM group (`crm_group`, read by ObjectOwnerAccessPolicy) is granted
 *   wherever `sales` is granted: the registers' blocks and every schema that
 *   declares its own;
 * - the CRM read group (`crm_read_group`) is granted `read` and `export`, and
 *   nothing else, on the schemas other apps read as the signed-in user for the
 *   party panel and the contact moments (READ_SCHEMAS), so a case handler in
 *   dossiq reads a party without CRM write rights.
 *
 * Each group last written is kept in app config (`<key>_applied`), so a
 * group the setting no longer names is taken out whichever way the setting
 * changed: the settings screen, an example set writing app config directly,
 * or `occ config:app:set`. The sync runs after every import (the import
 * writes the file's blocks back), when the settings are saved, and from
 * SyncRegisterAccessJob, which does nothing while the settings match what
 * was applied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Access;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterAccessSyncInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Grant the configured CRM group and CRM read group in pipelinq's registers.
 *
 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
 */
class RegisterAccessSync implements RegisterAccessSyncInterface {

	/**
	 * The built-in staff group the register fragment grants.
	 */
	public const STAFF_GROUP = 'sales';

	/**
	 * The app config key of the read-only group.
	 */
	public const READ_GROUP_KEY = 'crm_read_group';

	/**
	 * The registers pipelinq ships.
	 */
	public const REGISTERS = ['pipelinq', 'pipelinq-portal', 'sla'];

	/**
	 * The schemas the read group reads.
	 *
	 * What dossiq reads as the signed-in case handler: the party (client and
	 * contact, PartyLeafProvider, CorrespondenceLanguageService), the contact
	 * moments (ticket, ContactMomentLeafProvider, ContactMomentFilingService)
	 * and the indicators held on a party (partyIndicatorValue,
	 * PartyIndicatorService). partyKind, partyFieldSet and partyIndicator are
	 * readable by every signed-in account already.
	 */
	public const READ_SCHEMAS = ['client', 'contact', 'ticket', 'partyIndicatorValue'];

	/**
	 * The verbs the read group is granted.
	 */
	public const READ_VERBS = ['read', 'export'];

	/**
	 * Groups this class never adds or removes, whatever the setting says.
	 */
	private const RESERVED = ['', 'admin', 'public', 'authenticated', self::STAFF_GROUP];

	/**
	 * The suffix of the app config key that holds the group last applied.
	 */
	private const APPLIED = '_applied';

	/**
	 * OpenRegister's register mapper, resolved lazily.
	 */
	public const REGISTER_MAPPER = 'OCA\\OpenRegister\\Db\\RegisterMapper';

	/**
	 * OpenRegister's schema mapper, resolved lazily.
	 */
	public const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The settings and the groups last applied.
	 * @param ContainerInterface $container Resolves OpenRegister's mappers.
	 * @param LoggerInterface    $logger    Records a sync that could not run.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the configured groups into the registers, taking out the groups last applied.
	 *
	 * @param bool $force Rewrite even when the settings match what was applied
	 *                    (after an import, which writes the file's blocks back).
	 *
	 * @return int The number of registers and schemas written, or -1 when OpenRegister is unavailable.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A plain re-apply toggle, like SettingsService::loadSettings.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
	 */
	public function sync(bool $force=false): int {
		$groups = $this->groupSettings();
		if ($force === false && $groups['crm'] === $groups['crmApplied'] && $groups['read'] === $groups['readApplied']) {
			return 0;
		}

		$mappers = $this->mappers();
		if ($mappers === []) {
			return -1;
		}

		$written = $this->syncRegisters(mappers: $mappers, groups: $groups);
		$this->markApplied(groups: $groups);

		return $written;
	}//end sync()

	/**
	 * The configured and the last applied CRM and read groups.
	 *
	 * @return array{read: string, readApplied: string, crm: string, crmApplied: string}
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	private function groupSettings(): array {
		$crm         = $this->setting(key: ObjectOwnerAccessPolicy::CRM_GROUP_KEY);
		$read        = $this->setting(key: self::READ_GROUP_KEY);
		$crmApplied  = $this->setting(key: ObjectOwnerAccessPolicy::CRM_GROUP_KEY.self::APPLIED);
		$readApplied = $this->setting(key: self::READ_GROUP_KEY.self::APPLIED);

		return ['read' => $read, 'readApplied' => $readApplied, 'crm' => $crm, 'crmApplied' => $crmApplied];
	}//end groupSettings()

	/**
	 * OpenRegister's register and schema mappers.
	 *
	 * @return array<int, mixed> The register mapper and the schema mapper, or an empty list when OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	private function mappers(): array {
		try {
			return [$this->container->get(self::REGISTER_MAPPER), $this->container->get(self::SCHEMA_MAPPER)];
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq: the CRM groups could not be written into the registers, OpenRegister is unavailable',
				['error' => $e->getMessage()]
			);
			return [];
		}
	}//end mappers()

	/**
	 * Write the groups into every pipelinq register that exists.
	 *
	 * The register never names the read group; a schema names it only when
	 * it is one of READ_SCHEMAS, and loses a previous one either way.
	 *
	 * @param array<int, mixed> $mappers OpenRegister's register mapper and schema mapper.
	 * @param array<string, string> $groups The configured and applied groups.
	 *
	 * @return int The number of registers and schemas written.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	private function syncRegisters(array $mappers, array $groups): int {
		$written = 0;
		foreach (self::REGISTERS as $slug) {
			$found = $this->findRegister(registers: $mappers[0], slug: $slug);
			if ($found === []) {
				continue;
			}

			$written += $this->rewrite(mapper: $mappers[0], entity: $found[0], groups: ['read' => '', 'readApplied' => ''] + $groups);
			$written += $this->syncSchemas(schemas: $mappers[1], register: $found[0], groups: $groups);
		}

		return $written;
	}//end syncRegisters()

	/**
	 * Find a register by slug.
	 *
	 * @param object $registers OpenRegister's register mapper.
	 * @param string $slug The register slug.
	 *
	 * @return array<int, mixed> The register as a one-element list, or an empty list when it does not exist.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	private function findRegister(object $registers, string $slug): array {
		try {
			return [$registers->find($slug, _rbac: false, _multitenancy: false)];
		} catch (Throwable $e) {
			return [];
		}
	}//end findRegister()

	/**
	 * Record the groups as applied.
	 *
	 * @param array<string, string> $groups The configured and applied groups.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	private function markApplied(array $groups): void {
		$this->appConfig->setValueString(AppIdentity::APP_ID, ObjectOwnerAccessPolicy::CRM_GROUP_KEY.self::APPLIED, $groups['crm']);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::READ_GROUP_KEY.self::APPLIED, $groups['read']);
	}//end markApplied()

	/**
	 * Rewrite the schemas of one register.
	 *
	 * @param object                $schemas  The schema mapper.
	 * @param object                $register The register.
	 * @param array<string, string> $groups   read, readApplied, crm and crmApplied.
	 *
	 * @return int The number of schemas written.
	 */
	private function syncSchemas(object $schemas, object $register, array $groups): int {
		$written = 0;
		foreach ((array)$register->getSchemas() as $schemaId) {
			$schema = $this->findSchema(schemas: $schemas, schemaId: $schemaId);
			if ($schema !== null) {
				$written += $this->rewrite(mapper: $schemas, entity: $schema, groups: self::schemaGroups(schema: $schema, groups: $groups));
			}
		}

		return $written;
	}//end syncSchemas()

	/**
	 * A schema by id, or null when it cannot be read.
	 *
	 * @param object $schemas  The schema mapper.
	 * @param mixed  $schemaId The schema id.
	 *
	 * @return object|null
	 */
	private function findSchema(object $schemas, mixed $schemaId): ?object {
		try {
			return $schemas->find($schemaId, [], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * The groups for one schema: it names the read group only when it is one of READ_SCHEMAS.
	 *
	 * @param object                $schema The schema.
	 * @param array<string, string> $groups read, readApplied, crm and crmApplied.
	 *
	 * @return array<string, string>
	 */
	private static function schemaGroups(object $schema, array $groups): array {
		$read = '';
		if (in_array((string)$schema->getSlug(), self::READ_SCHEMAS, true) === true) {
			$read = $groups['read'];
		}

		return ['read' => $read] + $groups;
	}//end schemaGroups()

	/**
	 * The block with the CRM group granted wherever the staff group is, and the group last applied gone.
	 *
	 * A verb that does not grant the staff group is left exactly as it is, so
	 * the service-account grants, the `public` create on a lead and the empty
	 * reads on the portal schemas never change.
	 *
	 * @param array<string, mixed> $authorization The block.
	 * @param string               $group         The configured CRM group, or ''.
	 * @param string               $previous      The group last applied, or ''.
	 *
	 * @return array<string, mixed> The rewritten block.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-the-configured-crm-group-is-granted-wherever-the-staff-group-is
	 */
	public static function grant(array $authorization, string $group, string $previous=''): array {
		return self::grantedBlock(authorization: $authorization, plan: self::plan(group: $group, previous: $previous));
	}//end grant()

	/**
	 * The block with the planned group granted wherever the staff group is, and the group last applied gone.
	 *
	 * @param array<string, mixed>                                                  $authorization The block.
	 * @param array{group: string, previous: string, addable: bool, removable: bool} $plan          The plan.
	 *
	 * @return array<string, mixed> The rewritten block.
	 */
	private static function grantedBlock(array $authorization, array $plan): array {
		$group = $plan['group'];
		foreach ($authorization as $verb => $rules) {
			if (is_array($rules) === false || in_array(self::STAFF_GROUP, $rules, true) === false) {
				continue;
			}

			$rules = self::withoutPrevious(rules: $rules, plan: $plan);
			if ($plan['addable'] === true && in_array($group, $rules, true) === false) {
				$rules[] = $group;
			}

			$authorization[$verb] = $rules;
		}

		return $authorization;
	}//end grantedBlock()

	/**
	 * Whether a group may be added and the group last applied may be taken out.
	 *
	 * @param string $group    The configured group, or ''.
	 * @param string $previous The group last applied, or ''.
	 *
	 * @return array{group: string, previous: string, addable: bool, removable: bool}
	 */
	private static function plan(string $group, string $previous): array {
		return [
			'group'     => $group,
			'previous'  => $previous,
			'addable'   => (in_array($group, self::RESERVED, true) === false),
			'removable' => (in_array($previous, self::RESERVED, true) === false && $previous !== $group),
		];
	}//end plan()

	/**
	 * The rules with the group last applied taken out, when it may be.
	 *
	 * @param array<int, mixed>                                                     $rules The verb's rules.
	 * @param array{group: string, previous: string, addable: bool, removable: bool} $plan  The plan.
	 *
	 * @return array<int, mixed>
	 */
	private static function withoutPrevious(array $rules, array $plan): array {
		if ($plan['removable'] === false) {
			return $rules;
		}

		$previous = $plan['previous'];
		return array_values(array_filter($rules, static fn ($rule): bool => $rule !== $previous));
	}//end withoutPrevious()

	/**
	 * The block with the read group granted `read` and `export`, and the group last applied gone.
	 *
	 * The group is never granted create, update or delete, and a verb that
	 * does not grant the staff group (a schema closed even to the staff) is
	 * never opened to it. The group last applied is taken out of every verb,
	 * so a group moved from the CRM setting to the read setting keeps no write.
	 *
	 * @param array<string, mixed> $authorization The block.
	 * @param string               $group         The configured read group, or '' on a schema it does not read.
	 * @param string               $previous      The read group last applied, or ''.
	 *
	 * @return array<string, mixed> The rewritten block.
	 *
	 * @spec openspec/changes/close-pipelinq-register-to-staff/specs/register-access/spec.md#requirement-a-configured-read-group-reads-the-parties-and-contact-moments-and-writes-nothing
	 */
	public static function grantRead(array $authorization, string $group, string $previous=''): array {
		return self::readBlock(authorization: $authorization, plan: self::plan(group: $group, previous: $previous));
	}//end grantRead()

	/**
	 * The block with the planned read group granted `read` and `export` where the staff group reads.
	 *
	 * @param array<string, mixed>                                                  $authorization The block.
	 * @param array{group: string, previous: string, addable: bool, removable: bool} $plan          The plan.
	 *
	 * @return array<string, mixed> The rewritten block.
	 */
	private static function readBlock(array $authorization, array $plan): array {
		$group = $plan['group'];
		foreach ($authorization as $verb => $rules) {
			if (is_array($rules) === false) {
				continue;
			}

			$rules = self::withoutPrevious(rules: $rules, plan: $plan);
			if (self::addsGroup(verb: $verb, rules: $rules, plan: $plan) === true) {
				$rules[] = $group;
			}

			$authorization[$verb] = $rules;
		}

		return $authorization;
	}//end readBlock()

	/**
	 * Whether the plan's group joins this verb's rules: the plan may add it, the verb is a read
	 * that staff have, and the group is not there yet.
	 *
	 * @param int|string           $verb  The authorization verb.
	 * @param array<int, mixed>    $rules The verb's rules, without the previous group.
	 * @param array<string, mixed> $plan  The access plan.
	 *
	 * @return bool True when the group is added.
	 */
	private static function addsGroup(int|string $verb, array $rules, array $plan): bool {
		return $plan['addable'] === true
			&& in_array($verb, self::READ_VERBS, true) === true
			&& in_array(self::STAFF_GROUP, $rules, true) === true
			&& in_array($plan['group'], $rules, true) === false;
	}//end addsGroup()

	/**
	 * A setting's trimmed value.
	 *
	 * @param string $key The app config key.
	 *
	 * @return string
	 */
	private function setting(string $key): string {
		return trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
	}//end setting()

	/**
	 * Rewrite one entity's block when it changes.
	 *
	 * The CRM read group is applied first, so a group named in both settings
	 * ends with the CRM group's grants.
	 *
	 * @param object                $mapper The entity's mapper.
	 * @param object                $entity The register or schema.
	 * @param array<string, string> $groups The read group for this entity (or ''), readApplied, crm and crmApplied.
	 *
	 * @return int 1 when written, else 0.
	 */
	private function rewrite(object $mapper, object $entity, array $groups): int {
		$next = self::nextBlock(entity: $entity, groups: $groups);
		if ($next === null) {
			return 0;
		}

		try {
			$entity->setAuthorization($next);
			$mapper->update($entity);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: the CRM groups could not be written', ['error' => $e->getMessage()]);
			return 0;
		}

		return 1;
	}//end rewrite()

	/**
	 * The entity's rewritten block, or null when it has none or nothing changes.
	 *
	 * @param object                $entity The register or schema.
	 * @param array<string, string> $groups The read group for this entity (or ''), readApplied, crm and crmApplied.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function nextBlock(object $entity, array $groups): ?array {
		$current = $entity->getAuthorization();
		if (is_array($current) === false || $current === []) {
			return null;
		}

		$next = self::grantRead(authorization: $current, group: $groups['read'], previous: $groups['readApplied']);
		$next = self::grant(authorization: $next, group: $groups['crm'], previous: $groups['crmApplied']);
		if ($next === $current) {
			return null;
		}

		return $next;
	}//end nextBlock()
}//end class
