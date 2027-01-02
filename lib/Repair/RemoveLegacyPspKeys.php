<?php

/**
 * Pipelinq RemoveLegacyPspKeys repair step.
 *
 * Deletes the PSP `apiKey` / `apiSecret` values Pipelinq used to hold.
 *
 * They were encrypted at rest with ICrypto, which is worth having but is not custody:
 * Pipelinq could decrypt them, so Pipelinq was the trust boundary for a key that moves
 * money. The outbound call now goes through OpenRegister's credential broker, which holds
 * the key and injects it server-side, and nothing reads these config rows any more.
 *
 * Leaving them behind would be the worst of both worlds — dead config that is still live
 * secret material, sitting in `oc_appconfig` waiting for the next database dump. Deleting
 * them is the point of the migration, not a tidy-up afterwards.
 *
 * Idempotent, and a no-op on an install that never configured a provider. `webhookSecret`
 * is deliberately NOT touched: it verifies an HMAC on an inbound webhook — a local verify
 * operation, not an outbound request header — so the broker cannot carry it and Pipelinq
 * still needs it.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-4-delete-the-legacy-keys
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PosPaymentServiceInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Removes the retired, app-held PSP keys from app config.
 *
 * @spec openspec/specs/repair-steps/spec.md
 */
class RemoveLegacyPspKeys implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 * @spec openspec/specs/repair-steps/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Remove the legacy app-held PSP API keys (they live in the credential broker now)';
	}//end getName()

	/**
	 * Delete every retired PSP credential row.
	 *
	 * @param IOutput $output The output interface.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-4-delete-the-legacy-keys
	 */
	#[Override]
	public function run(IOutput $output): void {
		$removed = 0;
		foreach (PosPaymentServiceInterface::PROVIDERS as $provider) {
			foreach (PosPaymentServiceInterface::RETIRED_SECRET_FIELDS as $field) {
				if ($this->removedKey(output: $output, retired: new RetiredPspKey(provider: $provider, field: $field)) === true) {
					$removed++;
				}
			}
		}

		if ($removed === 0) {
			$output->info('No legacy PSP keys stored; nothing to remove.');
			return;
		}

		$output->info(
			'Removed ' . $removed . ' legacy PSP key(s). Select a credential from the broker in the POS '
			. 'payment settings to re-enable each provider.'
		);
	}//end run()

	/**
	 * Delete one retired key when it is stored; a failing delete is reported, never fatal.
	 *
	 * @param IOutput       $output  The output interface.
	 * @param RetiredPspKey $retired The provider and field.
	 *
	 * @return bool Whether a stored key was deleted.
	 */
	private function removedKey(IOutput $output, RetiredPspKey $retired): bool {
		$key = $retired->configKey();
		$stored = $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '');
		if ($stored === '') {
			return false;
		}

		try {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, $key);
			return true;
		} catch (Throwable $e) {
			// Never fatal: failing to delete leaves the row exactly as it was,
			// which is the pre-existing state, not a regression. But it IS a
			// secret we meant to remove, so say so at error level.
			$output->warning('Could not remove the legacy PSP key for ' . $retired->provider . ': ' . $e->getMessage());
			$this->logger->error(
				'Pipelinq: could not remove a legacy PSP key; it is still stored',
				[
					'provider' => $retired->provider,
					'field' => $retired->field,
				]
			);
			return false;
		}
	}//end removedKey()
}//end class
