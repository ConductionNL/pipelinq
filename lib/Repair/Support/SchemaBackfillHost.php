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
use OCP\Migration\IOutput;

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

	/**
	 * Open a backfill run: the configured register id and OpenRegister's ObjectService.
	 *
	 * @param IOutput $output      Output.
	 * @param string  $skipMessage What to report when the step is not configured.
	 * @param bool    $configured  False when a schema the step needs is not configured.
	 *
	 * @return array{register: string, objectService: object}|null Null when the run must stop, already reported.
	 */
	private function openBackfill(IOutput $output, string $skipMessage, bool $configured = true): ?array {
		$register = $this->resolvedRegisterId();
		if ($register === '' || $configured === false) {
			$output->info($skipMessage);
			return null;
		}

		$objectService = $this->objectServiceFor(output: $output);
		if ($objectService === null) {
			return null;
		}

		return ['register' => $register, 'objectService' => $objectService];
	}//end openBackfill()
}//end trait
