<?php

/**
 * Test stand-in for OpenRegister's ListQuery value.
 *
 * Only the constructor and the fields pipelinq passes, with OpenRegister's
 * names, so the unit suite runs without the OpenRegister app. The real one
 * lives in openregister `lib/Kernel/Contracts/ListQuery.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/xwiki-proxy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * One page of a list: limit, offset, filters, sort and free text.
 */
final class ListQuery {
	/**
	 * The limit of a listing without a page size.
	 *
	 * @var int
	 */
	public const UNBOUNDED = PHP_INT_MAX;

	/**
	 * Constructor.
	 *
	 * @param int                 $limit   The page size.
	 * @param int|null            $offset  The offset.
	 * @param array<string,mixed> $filters Filters.
	 * @param array<string,mixed> $sort    Sort.
	 * @param string|null         $search  Free text.
	 */
	public function __construct(
		public readonly int $limit = 20,
		public readonly ?int $offset = null,
		public readonly array $filters = [],
		public readonly array $sort = [],
		public readonly ?string $search = null,
	) {
	}//end __construct()
}//end class
