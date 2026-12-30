<?php

/**
 * Pipelinq PortalSubjectDirectory.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the portal subject of a person by the client they act for and their name.
 *
 * Portaliq owns the portal accounts; this reads them through OpenRegister and
 * answers only a single, unambiguous match, so a name shared by two people of
 * one client binds nobody.
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
class PortalSubjectDirectory {

	/**
	 * Portaliq's register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'portaliq';

	/**
	 * Portaliq's account schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA = 'portalAccount';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  For OpenRegister's ObjectService, resolved on use.
	 * @param IAppManager        $appManager Tells whether portaliq is installed.
	 * @param LoggerInterface    $logger     The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The subject reference of the one account of a client that carries a name.
	 *
	 * @param string $clientRef The client the person acts for.
	 * @param string $name      The person's name, compared without case or surrounding space.
	 *
	 * @return string The subject reference, or '' without exactly one such account.
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
	 */
	public function subjectOf(string $clientRef, string $name): string {
		$wanted = mb_strtolower(trim($name));
		if ($clientRef === '' || $wanted === '') {
			return '';
		}

		$subjects = [];
		foreach ($this->accountsOf(clientRef: $clientRef) as $account) {
			$subject = (string)($account['subjectRef'] ?? '');
			if ($subject !== '' && mb_strtolower(trim((string)($account['displayName'] ?? ''))) === $wanted) {
				$subjects[$subject] = true;
			}
		}

		if (count($subjects) !== 1) {
			return '';
		}

		return (string)array_key_first($subjects);
	}//end subjectOf()

	/**
	 * The portal accounts of a client, as arrays; none when portaliq is not there.
	 *
	 * @param string $clientRef The client.
	 *
	 * @return array<int, array<string, mixed>> The accounts.
	 */
	private function accountsOf(string $clientRef): array {
		try {
			if ($this->appManager->isInstalled('portaliq') === false) {
				return [];
			}

			$rows = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->findAll(
				config: ['filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'clientOrganisation' => $clientRef]],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal accounts could not be read', ['reason' => $e->getMessage()]);
			return [];
		}

		$accounts = [];
		foreach ((array)$rows as $row) {
			$account = (array)$row;
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$account = $row->jsonSerialize();
			}

			if ((string)($account['clientOrganisation'] ?? '') === $clientRef) {
				$accounts[] = $account;
			}
		}

		return $accounts;
	}//end accountsOf()
}//end class
