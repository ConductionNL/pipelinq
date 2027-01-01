<?php

/**
 * Pipelinq ScreenPopRecord.
 *
 * Remembers in app config what the telephony configuration says about the
 * screen pop, so the app page can tell the incoming-call card without
 * reading the configuration object from OpenRegister.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Cti;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\Calls\MirroredCallReader;
use OCP\IAppConfig;

/**
 * What the last read of the telephony configuration said about the screen pop.
 *
 * The finder writes it each time it reads the configuration; saving the
 * configuration forgets it, so the next read writes it again. Nothing
 * recorded means "not known", and the card then asks the server as before.
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
class ScreenPopRecord {

	/**
	 * The app-config key holding the record.
	 *
	 * @var string
	 */
	public const KEY = 'cti_screen_pop_reach';

	/**
	 * The screen pop is switched off.
	 *
	 * @var string
	 */
	public const OFF = 'off';

	/**
	 * A telephony platform is configured and the screen pop is on.
	 *
	 * @var string
	 */
	public const PLATFORM = 'platform';

	/**
	 * No platform: only the call mirror can bring a call.
	 *
	 * @var string
	 */
	public const MIRROR_ONLY = 'mirror-only';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config.
	 * @param MirroredCallReader $mirror    The call mirror, asked only for a mirror-only record.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private MirroredCallReader $mirror,
	) {
	}//end __construct()

	/**
	 * Record what a telephony configuration says, writing only when it changed.
	 *
	 * @param array<string, mixed> $config The telephony configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function remember(array $config): void {
		$reach = self::MIRROR_ONLY;
		if (($config['screen_pop_enabled'] ?? true) === false) {
			$reach = self::OFF;
		} else if ((string)($config['platform'] ?? '') !== '') {
			$reach = self::PLATFORM;
		}

		if ($this->recorded() !== $reach) {
			$this->appConfig->setValueString(Application::APP_ID, self::KEY, $reach);
		}
	}//end remember()

	/**
	 * Forget the record, after the configuration changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function forget(): void {
		$this->appConfig->deleteKey(Application::APP_ID, self::KEY);
	}//end forget()

	/**
	 * Whether the screen pop can be on for any agent, as far as the record tells.
	 *
	 * @return bool|null False when it cannot, true when it can, null when nothing is recorded.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	public function possible(): ?bool {
		return match ($this->recorded()) {
			self::OFF => false,
			self::PLATFORM => true,
			self::MIRROR_ONLY => $this->mirror->isActive(),
			default => null,
		};
	}//end possible()

	/**
	 * The recorded value, or '' when there is none.
	 *
	 * @return string The record.
	 */
	private function recorded(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::KEY, '');
	}//end recorded()
}//end class
