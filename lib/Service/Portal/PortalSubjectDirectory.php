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

		return self::single(subjects: $this->subjectsNamed(accounts: $this->accountsOf(clientRef: $clientRef), wanted: $wanted));
	}//end subjectOf()

	/**
	 * The distinct subject references of the accounts that bear a name.
	 *
	 * @param array<int, array<string, mixed>> $accounts The client's accounts.
	 * @param string                           $wanted   The lower-case name.
	 *
	 * @return array<string, true> The subjects, as keys.
	 */
	private function subjectsNamed(array $accounts, string $wanted): array {
		$subjects = [];
		foreach ($accounts as $account) {
			$subject = (string)($account['subjectRef'] ?? '');
			if ($subject !== '' && mb_strtolower(trim((string)($account['displayName'] ?? ''))) === $wanted) {
				$subjects[$subject] = true;
			}
		}

		return $subjects;
	}//end subjectsNamed()

	/**
	 * The one subject of a set, or '' when it holds none or several.
	 *
	 * @param array<string, true> $subjects The subjects, as keys.
	 *
	 * @return string The subject.
	 */
	private static function single(array $subjects): string {
		if (count($subjects) !== 1) {
			return '';
		}

		return (string)array_key_first($subjects);
	}//end single()

	/**
	 * The portal accounts of a client, as arrays; none when portaliq is not there.
	 *
	 * @param string $clientRef The client.
	 *
	 * @return array<int, array<string, mixed>> The accounts.
	 */
	private function accountsOf(string $clientRef): array {
		$accounts = [];
		foreach ($this->rowsOf(clientRef: $clientRef) as $row) {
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

	/**
	 * The raw rows of a client's portal accounts; none when portaliq is not there or the read fails.
	 *
	 * @param string $clientRef The client.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function rowsOf(string $clientRef): array {
		try {
			if ($this->appManager->isInstalled('portaliq') === false) {
				return [];
			}

			$objects = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');

			return (array)$this->query(objects: $objects, clientRef: $clientRef);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal accounts could not be read', ['reason' => $e->getMessage()]);
			return [];
		}
	}//end rowsOf()

	/**
	 * Ask OpenRegister for the accounts of a client, with an explicit page size.
	 *
	 * @param object $objects   OpenRegister's object service.
	 * @param string $clientRef The client.
	 *
	 * @return mixed The rows.
	 */
	private function query(object $objects, string $clientRef): mixed {
		return $objects->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'clientOrganisation' => $clientRef], 'limit' => 1000],
			_rbac: false,
			_multitenancy: false
		);
	}//end query()
}//end class
