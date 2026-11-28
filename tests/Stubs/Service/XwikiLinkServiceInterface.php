<?php

/**
 * Test stand-in for OpenRegister's xWiki leaf contract.
 *
 * Declares only the method pipelinq calls (XWikiService search through
 * searchPages), with OpenRegister's signature. The real interface lives in
 * openregister `lib/Service/XwikiLinkServiceInterface.php`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/xwiki-proxy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The xWiki leaf.
 */
interface XwikiLinkServiceInterface {
	/**
	 * Search xWiki pages through the configured source.
	 *
	 * @param ListQuery $query The page and free text.
	 *
	 * @return array<string,mixed> `{ results, total, limit, offset }`, or `{ unavailable, cause }`.
	 */
	public function searchPages(ListQuery $query): array;
}//end interface
