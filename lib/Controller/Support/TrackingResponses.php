<?php

/**
 * Pipelinq TrackingResponses.
 *
 * The answers of the public email tracking endpoints: the open pixel, the
 * gone answer for a rejected token and the click redirect.
 *
 * @category Util
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;

/**
 * Builds the responses of the open and click tracking endpoints.
 *
 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#2.1
 */
final class TrackingResponses {

	/**
	 * A minimal 1x1 transparent GIF89a (43 bytes), the open pixel.
	 *
	 * @var string
	 */
	private const PIXEL_GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff\x21\xf9\x04\x01\x00"
		. "\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";

	/**
	 * The open pixel: a 200 with the 1x1 GIF and caching disabled.
	 *
	 * @return DataDisplayResponse The pixel.
	 *
	 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#2.1
	 */
	public function pixel(): DataDisplayResponse {
		return new DataDisplayResponse(
			self::PIXEL_GIF,
			Http::STATUS_OK,
			[
				'Content-Type'  => 'image/gif',
				'Cache-Control' => 'no-store, no-cache, must-revalidate',
				'Pragma'        => 'no-cache',
			]
		);
	}//end pixel()

	/**
	 * The 410 for a link that is expired, invalid or incomplete.
	 *
	 * @return JSONResponse The gone answer.
	 *
	 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#2.1
	 */
	public function expired(): JSONResponse {
		return new JSONResponse(['error' => 'Link expired or invalid'], Http::STATUS_GONE);
	}//end expired()

	/**
	 * The click redirect. A 302 (Found) per the requirement spec: a redirect
	 * response defaults to 303, which mail and link scanners are less likely
	 * to treat as a standard link-follow redirect.
	 *
	 * @param string $url The target the token carries.
	 *
	 * @return RedirectResponse The redirect.
	 *
	 * @spec openspec/changes/archive/2026-07-12-marketing-email-open-click-tracking/tasks.md#2.1
	 */
	public function redirect(string $url): RedirectResponse {
		return new RedirectResponse($url, Http::STATUS_FOUND);
	}//end redirect()
}//end class
