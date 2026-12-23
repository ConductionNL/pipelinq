<?php

/**
 * Pipelinq ContractSlaScope.
 *
 * A signed hosting quote carries an SLA, and signing activates that SLA for
 * the client (Ruben, 23 Dec 2026). The SLA engine picks a policy for a ticket
 * by its customerScope: a policy whose scope lists contract ids applies only to
 * those contracts. So when a quote becomes a contract, the contract id joins
 * the contractIds of the policy the quote names.
 *
 * Only a contract-scoped policy is changed. A policy without a scope already
 * applies to every client of its tier, and one scoped to organisations only
 * would stop applying to that organisation's other contracts if a first
 * contract id were added, so both are left as they are.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\StoredObjectData;
use OCA\Pipelinq\Util\StoredReference;
use OCP\IAppConfig;

/**
 * Puts a new contract in the scope of the SLA policy its quote names.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */
class ContractSlaScope {
	use StoredObjectData;
	use StoredReference;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objects   OpenRegister's object service.
	 * @param IAppConfig             $appConfig App config, source of the SLA register and schema ids.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The policy with the contract in its contractIds, or null when nothing changes.
	 *
	 * Null for a policy without a scope or without contract ids (it applies to
	 * the contract already, or adding one would narrow it), and for a policy
	 * that lists the contract already.
	 *
	 * @param array<string, mixed> $policy     The SLA policy.
	 * @param string               $contractId The new contract's id.
	 *
	 * @return array<string, mixed>|null The policy to store.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public static function scopedTo(array $policy, string $contractId): ?array {
		$scope = $policy['customerScope'] ?? null;
		if ($contractId === '' || is_array($scope) === false) {
			return null;
		}

		$contracts = array_values(array_map('strval', (array) ($scope['contractIds'] ?? [])));
		if ($contracts === [] || in_array($contractId, $contracts, true) === true) {
			return null;
		}

		$contracts[] = $contractId;
		$policy['customerScope']['contractIds'] = $contracts;
		$policy['justification'] = 'Contract '.$contractId.' signed from a quote that names this policy.';
		return $policy;
	}//end scopedTo()

	/**
	 * Add the contract to the scope of the policy the quote names; false when nothing was stored.
	 *
	 * @param array<string, mixed> $quote      The accepted quote.
	 * @param string               $contractId The new contract's id.
	 *
	 * @return bool True when the policy was stored with the contract.
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function activate(array $quote, string $contractId): bool {
		$policyId = self::reference(value: $quote['slaPolicy'] ?? '');
		$target   = $this->policyTarget();
		if ($policyId === '' || $target === null) {
			return false;
		}

		$stored = $this->storedPolicy(policyId: $policyId, target: $target);
		$policy = self::scopedTo(policy: $stored ?? [], contractId: $contractId);
		if ($policy === null) {
			return false;
		}

		$options = new ObjectSaveOptions(target: $target, uuid: $policyId);
		$this->objects->saveObject(object: $policy, options: $options, _rbac: false, _multitenancy: false);
		return true;
	}//end activate()

	/**
	 * Where SLA policies are stored, or null when the SLA register is not set up.
	 *
	 * @return ObjectFindTarget|null The policy register and schema.
	 */
	private function policyTarget(): ?ObjectFindTarget {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_register', '');
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sla_policy_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		return new ObjectFindTarget(register: $register, schema: $schema);
	}//end policyTarget()

	/**
	 * The stored policy's data without its metadata, or null when it is not found.
	 *
	 * The signer is a client, who may not read or edit SLA policies; the change
	 * itself is decided here, not by the signer's rights.
	 *
	 * @param string           $policyId The policy the quote names.
	 * @param ObjectFindTarget $target   The policy register and schema.
	 *
	 * @return array<string, mixed>|null The policy's data.
	 */
	private function storedPolicy(string $policyId, ObjectFindTarget $target): ?array {
		$found = $this->objects->find(
			id: $policyId,
			options: new ObjectFindOptions(register: $target->register, schema: $target->schema),
			_rbac: false,
			_multitenancy: false
		);
		if ($found === null) {
			return null;
		}

		$policy = self::dataOf(row: $found);
		unset($policy['@self'], $policy['_self']);
		return $policy;
	}//end storedPolicy()
}//end class
