<?php

/**
 * Pipelinq PortalContractService.
 *
 * Read facade exposing a customer's contracts in the portal. Contracts are read
 * from an optional `contract` schema in the main register (degrading to an empty
 * list on instances that do not model contracts), filtered server-side to own +
 * `view-contracts`-delegated data. Presents the safe contract summary fields
 * (number, dates, value, status) only (ADR-005, REQ-003).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalContractServiceInterface;
use Override;

/**
 * Per-customer contract read facade.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalContractService extends AbstractPortalReadFacade implements PortalContractServiceInterface {
	/**
	 * {@inheritDoc}
	 *
	 * @return string The schema key.
	 */
	#[Override]
	protected function schemaKey(): string {
		return 'salesContract';
	}//end schemaKey()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The scope.
	 */
	#[Override]
	protected function delegationScope(): string {
		return 'view-contracts';
	}//end delegationScope()

	/**
	 * {@inheritDoc}
	 *
	 * The sales contract names its parties in `contactRef` and `clientRef`;
	 * `contact` and `client` are read only when those are absent. Reading
	 * only the bare names, as before, matched no stored contract, so no
	 * client ever saw one in the portal.
	 *
	 * @param array<string, mixed> $object The raw contract.
	 *
	 * @return array{0: string|null, 1: string|null} The [contactId, clientId].
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-sees-their-own-invoices-contracts-orders-and-quotes
	 */
	#[Override]
	protected function ownerIds(array $object): array {
		return [
			$this->readId(value: ($object['contactRef'] ?? $object['contact'] ?? null)),
			$this->readId(value: ($object['clientRef'] ?? $object['client'] ?? null)),
		];
	}//end ownerIds()

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $object The raw contract.
	 * @param string|null $delegatedFrom The grantor id, or null.
	 *
	 * @return array<string, mixed> The contract row.
	 */
	#[Override]
	protected function present(array $object, ?string $delegatedFrom): array {
		return [
			'id' => $this->objectId(object: $object),
			'contractNumber' => ($object['contractNumber'] ?? $object['reference'] ?? null),
			'startDate' => ($object['startDate'] ?? null),
			'endDate' => ($object['endDate'] ?? null),
			'value' => ($object['value'] ?? null),
			'status' => ($object['status'] ?? null),
			'delegatedFrom' => $delegatedFrom,
		];
	}//end present()

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $object The raw contract.
	 *
	 * @return string The sort key.
	 */
	#[Override]
	protected function sortKey(array $object): string {
		return (string)($object['startDate'] ?? '');
	}//end sortKey()
}//end class
