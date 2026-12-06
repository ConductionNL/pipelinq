<?php

/**
 * Pipelinq CompanyRegistryLeaf.
 *
 * OpenRegister's KvK and OpenCorporates leaves, called in process. The clients
 * used to reach them over a loopback HTTP call to
 * `/apps/openregister/api/integrations/{kvk,opencorporates}/...`, which carries
 * no session: OpenRegister answered 401 and every lookup came back empty (found
 * live with specify-capability-rows 7.1, the same fault brp-monitor-moves-to-integriq
 * 4.2 found for the BRP leaf). OpenRegister's own controllers are thin wrappers
 * around these interfaces.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactoryInterface;
use OCA\OpenRegister\Service\Integration\Providers\KvkLookupInterface;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesSearchInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Company register lookups through OpenRegister's leaves, in process.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */
class CompanyRegistryLeaf {
	/**
	 * Constructor.
	 *
	 * @param KvkLookupInterface            $kvk            OpenRegister's KvK leaf.
	 * @param OpenCorporatesSearchInterface $openCorporates OpenRegister's OpenCorporates leaf.
	 * @param CompanySearchFactoryInterface $searches       Builds the leaves' search value.
	 * @param LoggerInterface               $logger         Logger.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	public function __construct(
		private KvkLookupInterface $kvk,
		private OpenCorporatesSearchInterface $openCorporates,
		private CompanySearchFactoryInterface $searches,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Search the KvK.
	 *
	 * @param string              $query    The free text.
	 * @param int                 $limit    The page size.
	 * @param int                 $page     The 1-based page.
	 * @param array<string,mixed> $criteria What narrows the search (plaats, type, sbiHoofdActiviteit).
	 *
	 * @return array<int,array<string,mixed>>|null The result rows, or null when the source is not usable.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	public function kvkSearch(string $query, int $limit, int $page, array $criteria = []): ?array {
		return $this->rows(
			label: 'KVK',
			lookup: fn (): array => $this->kvk->searchCompanies(
				$this->searches->search(query: $query, limit: $limit, page: $page)->narrowedBy(criteria: $criteria)
			)
		);
	}//end kvkSearch()

	/**
	 * Look up one company by its KvK number.
	 *
	 * @param string $kvkNumber The 8-digit KvK number.
	 *
	 * @return array<int,array<string,mixed>>|null The result rows, or null when the source is not usable.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	public function kvkCompany(string $kvkNumber): ?array {
		return $this->rows(label: 'KVK', lookup: fn (): array => $this->kvk->lookupByKvkNumber($kvkNumber));
	}//end kvkCompany()

	/**
	 * Search OpenCorporates.
	 *
	 * @param string      $query        The free text.
	 * @param string|null $jurisdiction The jurisdiction code (nl, de, ...), or null for any.
	 * @param int         $limit        The page size.
	 * @param int         $page         The 1-based page.
	 *
	 * @return array<int,array<string,mixed>>|null The raw company rows, or null when the source is not usable.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
	 */
	public function openCorporatesSearch(string $query, ?string $jurisdiction, int $limit, int $page): ?array {
		return $this->rows(
			label: 'OpenCorporates',
			lookup: fn (): array => $this->openCorporates->searchCompanies(
				$this->searches->search(query: $query, limit: $limit, page: $page)->narrowedBy(criteria: ['jurisdiction' => $jurisdiction])
			)
		);
	}//end openCorporatesSearch()

	/**
	 * The rows of a leaf answer, or null when the leaf throws or reports its source unusable.
	 *
	 * @param string   $label  The register, for the log.
	 * @param callable $lookup The leaf call.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	private function rows(string $label, callable $lookup): ?array {
		try {
			$result = $lookup();
		} catch (Throwable $e) {
			$this->logger->debug($label . ' leaf unavailable', ['exception' => $e]);
			return null;
		}

		if (($result['unavailable'] ?? false) === true || is_array($result['results'] ?? null) === false) {
			return null;
		}

		return array_values(array_filter($result['results'], static fn ($row): bool => is_array($row) === true));
	}//end rows()
}//end class
