<?php

/**
 * Pipelinq PosRoleService.
 *
 * Manages POS role definitions (permission matrix) used by the staff PIN
 * authentication flow. Roles are stored as posRole objects in OpenRegister and
 * referenced by posStaff records.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\Pipelinq\Kernel\Contracts\PosRoleServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use OCA\Pipelinq\Util\InjectedObjectService;
use OCA\Pipelinq\Service\Support\PosObjectUpsert;
use OCA\Pipelinq\Service\Support\PosRegisterSchemaIds;
use OCA\Pipelinq\Service\Support\RandomUuid;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Service for POS role business operations.
 *
 * Hosts the create/read/update/delete logic for the posRole schema plus the
 * "in-use" guard that prevents deleting a role still referenced by an active
 * posStaff record. All persistence flows through OpenRegister's ObjectService
 * (real API: find / findAll / saveObject / deleteObject).
 *
 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2
 */
class PosRoleService implements PosRoleServiceInterface {
	use CastingPayloadToArray;
	use RandomUuid;
	use PosRegisterSchemaIds;
	use InjectedObjectService;
	use PosObjectUpsert;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 * @param ObjectServiceInterface $objectService OpenRegister's published object service.
	 * @param IL10N                  $l10n          Translates the refusals.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly IL10N $l10n,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * List all posRole objects.
	 *
	 * @return array<int, array<string, mixed>> The role objects.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2.1
	 */
	#[Override]
	public function listRoles(): array {
		[$register, $schema] = $this->config(schemaKey: 'posRole_schema');

		$results = $this->getObjectService()->findAll(
			config: [
				'filters' => [
					'register' => $register,
					'schema' => $schema,
				],
				'limit' => 1000,
			]
		);

		$out = [];
		foreach ($results as $result) {
			$out[] = $this->toArray(object: $result);
		}

		return $out;
	}//end listRoles()

	/**
	 * Fetch a single role by id.
	 *
	 * @param string $id The role UUID.
	 *
	 * @return array<string, mixed> The role object.
	 *
	 * @throws OCSNotFoundException If the role is not found.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2.1
	 */
	#[Override]
	public function getRole(string $id): array {
		[$register, $schema] = $this->config(schemaKey: 'posRole_schema');

		try {
			$object = $this->getObjectService()->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\Throwable $e) {
			$object = null;
		}

		if ($object === null) {
			throw new OCSNotFoundException($this->l10n->t('POS role not found.'));
		}

		return $this->toArray(object: $object);
	}//end getRole()

	/**
	 * Create or update a posRole.
	 *
	 * Validates maxDiscountPercent is bounded to [0, 100] (REQ-PSP-001) before
	 * persisting via ObjectService::saveObject. When id is empty a new UUID is
	 * generated.
	 *
	 * @param array<string, mixed> $data The role data.
	 * @param string $id Optional UUID for updates.
	 *
	 * @return array<string, mixed> The saved role.
	 *
	 * @throws OCSBadRequestException If maxDiscountPercent is out of bounds or name is empty.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2.1
	 */
	#[Override]
	public function saveRole(array $data, string $id = ''): array {
		$name = trim((string)($data['name'] ?? ''));
		if ($name === '') {
			throw new OCSBadRequestException($this->l10n->t('A role name is required.'));
		}

		$max = (int)($data['maxDiscountPercent'] ?? 0);
		if ($max < 0 || $max > 100) {
			throw new OCSBadRequestException($this->l10n->t('The maximum discount must be between 0 and 100.'));
		}

		$payload = [
			'name' => $name,
			'description' => (string)($data['description'] ?? ''),
			'canVoid' => (bool)($data['canVoid'] ?? false),
			'maxDiscountPercent' => $max,
			'canRefund' => (bool)($data['canRefund'] ?? false),
			'canNoSale' => (bool)($data['canNoSale'] ?? false),
		];

		return $this->upsertObject(schemaKey: 'posRole_schema', id: $id, payload: $payload);
	}//end saveRole()

	/**
	 * Delete a posRole.
	 *
	 * Refuses the deletion when the role is still referenced by any active
	 * posStaff record (REQ-PSP-001 scenario "Cannot delete a role assigned to
	 * active staff"). The check runs over the posStaff schema and counts
	 * non-soft-deleted entries with the matching posRole UUID.
	 *
	 * @param string $id The role UUID.
	 *
	 * @return void
	 *
	 * @throws OCSNotFoundException If the role is not found.
	 * @throws OCSForbiddenException If the role is still assigned to active staff.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2.1
	 */
	#[Override]
	public function deleteRole(string $id): void {
		// Ensure the role exists first (throws OCSNotFoundException).
		$this->getRole(id: $id);

		$assignedCount = $this->countActiveStaffForRole(roleId: $id);
		if ($assignedCount > 0) {
			throw new OCSForbiddenException(
				'Deze rol is nog toegewezen aan ' . $assignedCount . ' actieve medewerker(s). '
				. 'Wijs ze eerst een andere rol toe.'
			);
		}

		[$register, $schema] = $this->config(schemaKey: 'posRole_schema');

		try {
			$this->getObjectService()->deleteObject(
				new ObjectDeletion(uuid: $id, target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Pipelinq: failed to delete posRole', ['exception' => $e->getMessage()]);
			throw new OCSNotFoundException($this->l10n->t('The POS role could not be deleted.'));
		}
	}//end deleteRole()

	/**
	 * Count active posStaff records that reference the given role.
	 *
	 * @param string $roleId The posRole UUID.
	 *
	 * @return int Number of active staff assigned to the role.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pos-staff-pin-permissions/tasks.md#2.1
	 */
	public function countActiveStaffForRole(string $roleId): int {
		$count = 0;
		foreach ($this->staffOfRole(roleId: $roleId) as $result) {
			$staff = $this->toArray(object: $result);
			if ((bool)($staff['isActive'] ?? true) === true) {
				$count++;
			}
		}

		return $count;
	}//end countActiveStaffForRole()

	/**
	 * The posStaff records that reference a role, none when the store cannot answer.
	 *
	 * The role match is pushed down into OpenRegister instead of fetching up to
	 * 2000 posStaff records and filtering in PHP. The `isActive` predicate stays
	 * with the caller because a *missing* isActive field counts as active, which
	 * a server-side `isActive == true` equality filter would wrongly exclude.
	 *
	 * @param string $roleId The posRole UUID.
	 *
	 * @return iterable<mixed> The staff records.
	 */
	private function staffOfRole(string $roleId): iterable {
		try {
			[$register, $staffSchema] = $this->config(schemaKey: 'posStaff_schema');
			return $this->getObjectService()->findAll(
				config: ['filters' => ['register' => $register, 'schema' => $staffSchema, 'posRole' => $roleId]]
			);
		} catch (\Throwable $e) {
			return [];
		}
	}//end staffOfRole()
}//end class
