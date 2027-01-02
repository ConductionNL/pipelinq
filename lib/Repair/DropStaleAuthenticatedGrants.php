<?php

/**
 * Pipelinq DropStaleAuthenticatedGrants repair step.
 *
 * Takes the plain `authenticated` grants an older register version wrote out
 * of the installed schemas' read, update, delete and export rules, where the
 * shipped register no longer grants them, and then writes the configured CRM
 * groups again so a verb that received the shipped rules names them too.
 * Runs after InitializeSettings has imported the register; on an
 * installation without such grants it writes nothing.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\Contracts\RegisterAccessSyncInterface;
use OCA\Pipelinq\Service\Access\StaleAuthenticatedGrants;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Drops stale plain `authenticated` grants from pipelinq's schemas.
 *
 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
 */
class DropStaleAuthenticatedGrants implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param StaleAuthenticatedGrants    $grants The stale grant cleanup.
	 * @param RegisterAccessSyncInterface $access Writes the configured CRM groups.
	 */
	public function __construct(
		private readonly StaleAuthenticatedGrants $grants,
		private readonly RegisterAccessSyncInterface $access,
	) {
	}//end __construct()

	/**
	 * The repair step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
	 */
	#[Override]
	public function getName(): string {
		return 'Drop access grants an older register version left behind';
	}//end getName()

	/**
	 * Drop the stale grants, then write the CRM groups again when a schema changed.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-access/spec.md#requirement-pipelinqs-registers-are-closed-to-everybody-outside-the-staff
	 */
	#[Override]
	public function run(IOutput $output): void {
		$written = $this->grants->drop();
		if ($written <= 0) {
			return;
		}

		$this->access->sync(force: true);
		$output->info('Dropped stale access grants from '.$written.' schema(s).');
	}//end run()
}//end class
