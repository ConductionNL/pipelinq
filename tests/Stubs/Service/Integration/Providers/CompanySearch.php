<?php

/**
 * Test stand-in for OpenRegister's CompanySearch.
 *
 * Declares only what pipelinq's CompanyRegistryLeaf calls, with OpenRegister's
 * signature, so the unit suite runs without the OpenRegister app. The real one
 * lives in openregister `lib/Service/Integration/Providers/CompanySearch.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/specify-capability-rows/tasks.md#task-7.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * A company search: free text, page and criteria.
 */
final class CompanySearch {
	/**
	 * Criteria that narrow the search.
	 *
	 * @var array<string,mixed>
	 */
	public array $criteria = [];

	/**
	 * Constructor.
	 *
	 * @param string $query The free text.
	 * @param int    $limit The page size.
	 * @param int    $page  The 1-based page.
	 */
	public function __construct(
		public readonly string $query,
		public readonly int $limit,
		public readonly int $page,
	) {
	}//end __construct()

	/**
	 * The same search with criteria.
	 *
	 * @param array<string,mixed> $criteria What narrows the search.
	 *
	 * @return self
	 */
	public function narrowedBy(array $criteria): self {
		$narrowed = new self(query: $this->query, limit: $this->limit, page: $this->page);
		$narrowed->criteria = array_merge($this->criteria, $criteria);
		return $narrowed;
	}//end narrowedBy()
}//end class
