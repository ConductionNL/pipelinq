<?php

/**
 * Pipelinq BulkScopeResolver.
 *
 * Reads the register and schema ids the Bulk changes page lists.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BulkJob;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;

/**
 * Builds the scope of the Bulk changes page from the app config.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
class BulkScopeResolver {
	use ResolvesRegister;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config holding the register and schema ids.
	 */
	public function __construct(
		private IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The client and contact jobs of the configured register, compared with the present moment.
	 *
	 * @return BulkScope The scope.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	public function current(): BulkScope {
		return new BulkScope(
			register: $this->resolvedRegisterId(),
			schemas: [
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', ''),
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', ''),
			],
			now: new DateTimeImmutable()
		);
	}//end current()
}//end class
