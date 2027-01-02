<?php

/**
 * Pipelinq SchemaBackfillHost.
 *
 * What a repair step that backfills the rows of one schema shares: the register,
 * the schema reader, OpenRegister's ObjectService and the first admin.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair\Support;

use OCA\Pipelinq\Util\FirstAdminUser;
use OCA\Pipelinq\Util\ResolvesRegister;

/**
 * For a repair step with an IAppConfig `$appConfig`, a ContainerInterface `$container`,
 * an IGroupManager `$groupManager` and a LoggerInterface `$logger`.
 *
 * @spec exclude shared plumbing of the repair steps that use it, no spec surface of its own.
 */
trait SchemaBackfillHost {
	use ResolvesRegister;
	use ReadsSchemaRows;
	use ResolvesObjectService;
	use FirstAdminUser;

	/**
	 * Upper bound on rows fetched per schema.
	 *
	 * @var int
	 */
	private const BATCH_LIMIT = 10000;
}//end trait
