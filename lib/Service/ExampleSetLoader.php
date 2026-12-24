<?php

/**
 * ExampleSetLoader: loads the example sets this app ships through OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.app
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCP\App\IAppManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists the sets in lib/Settings/example-sets and installs one with OpenRegister's own installer.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 *
 * The same write path as `occ openregister:example-set:install <set>`: the
 * catalogue gathers the set from every enabled app, the installer checks the
 * whole set first and writes nothing when one value is refused.
 */
class ExampleSetLoader implements ExampleSetLoaderInterface {

	/**
	 * Where the app's example-set fragments live, relative to the app root.
	 *
	 * @var string
	 */
	private const SET_DIR = '/lib/Settings/example-sets';

	/**
	 * Lock key that serialises installs: two at once erase each other's record.
	 *
	 * @var string
	 */
	private const LOCK_KEY = 'pipelinq/setup/example-set';

	/**
	 * OpenRegister's catalogue, installer and install input, by class name: OpenRegister is optional at load time.
	 *
	 * @var string
	 */
	private const CATALOGUE = 'OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface';

	/**
	 * @var string
	 */
	private const INSTALLER = 'OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface';

	/**
	 * @var string
	 */
	private const INSTALL_INPUT = 'OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager App paths and installed apps.
	 * @param ContainerInterface $container  Resolves OpenRegister's services.
	 * @param ILockingProvider   $locking    Serialises installs.
	 * @param LoggerInterface    $logger     Logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly ILockingProvider $locking,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The example sets this app ships a fragment of, as wizard choices.
	 *
	 * Read from disk: the fragments are the source of truth, so a set that
	 * ships is a set the wizard offers.
	 *
	 * @return array<int, array{id: string, label: string, description: string, objectCount: int, icon: string}> The sets.
	 *
	 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function listChoices(): array {
		$choices = [];
		foreach ($this->fragments() as $set => $fragment) {
			$count     = $this->countObjects(objects: ($fragment['objects'] ?? []));
			$choices[] = [
				'id'          => $set,
				// The set's own name: a proper name, the same in every language.
				'label'       => ucfirst($set),
				// 🔴 NO INTERPOLATION. The wizard looks a card's description up
				// in the app's translations literally; the count travels as
				// `objectCount`, which the card renders as a stat.
				'description' => 'An example set loaded through OpenRegister, with what other enabled apps ship for it. '
					. 'Nothing is written when one value is refused.',
				'objectCount' => $count,
				'icon'        => 'DatabaseOutline',
			];
		}

		return $choices;

	}//end listChoices()

	/**
	 * Whether an id names a set this app ships.
	 *
	 * @param string $set The set id.
	 *
	 * @return bool True when the set can be loaded.
	 *
	 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function isKnown(string $set): bool {
		return array_key_exists($set, $this->fragments());

	}//end isKnown()

	/**
	 * Load one example set through OpenRegister.
	 *
	 * @param string $set The set id.
	 *
	 * @return array{success: bool, message: string, passwords: array<string, string>, refusals: array<int, string>} The result.
	 *
	 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	#[Override]
	public function load(string $set): array {
		if ($this->isKnown(set: $set) === false) {
			return $this->failure(message: 'No example set is called "' . $set . '".');
		}

		try {
			$this->locking->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException $e) {
			return $this->failure(message: 'Another example set is loading. Try again when it is done.');
		}

		try {
			if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false
				|| class_exists(self::INSTALL_INPUT) === false
			) {
				return $this->failure(message: 'Example sets need OpenRegister with example-set support, which is not installed.');
			}

			return $this->install(set: $set);
		} catch (\Throwable $e) {
			$this->logger->error('[ExampleSetLoader] example set "' . $set . '" failed: ' . $e->getMessage(), ['app' => AppIdentity::APP_ID]);
			return $this->failure(message: 'Loading the example set failed: ' . $e->getMessage());
		} finally {
			$this->locking->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		}

	}//end load()

	/**
	 * Gather and install the set.
	 *
	 * @param string $set The set id.
	 *
	 * @return array{success: bool, message: string, passwords: array<string, string>, refusals: array<int, string>} The result.
	 *
	 * @psalm-suppress UndefinedClass OpenRegister's install input is provided at runtime when OpenRegister is installed.
	 */
	private function install(string $set): array {
		$plan = $this->container->get(self::CATALOGUE)->gather($set);
		$report = $this->container->get(self::INSTALLER)->install(new (self::INSTALL_INPUT)(plan: $plan));

		$refusals = array_map('strval', (array) ($report['refusals'] ?? []));
		if ($refusals !== []) {
			return $this->refused(refusals: array_values($refusals));
		}

		$this->logger->info('[ExampleSetLoader] loaded example set "' . $set . '".', ['app' => AppIdentity::APP_ID]);

		return [
			'success'   => (($report['ok'] ?? true) !== false),
			'message'   => $this->loadedMessage(set: $set, report: $report),
			'passwords' => $this->passwordsOf(report: $report),
			'refusals'  => [],
		];

	}//end install()

	/**
	 * The result of a set the installer refused.
	 *
	 * @param array<int, string> $refusals What the installer refused.
	 *
	 * @return array{success: bool, message: string, passwords: array<string, string>, refusals: array<int, string>} The result.
	 */
	private function refused(array $refusals): array {
		return [
			'success'   => false,
			'message'   => 'The example set was refused, so nothing was written: ' . implode('; ', $refusals),
			'passwords' => [],
			'refusals'  => $refusals,
		];
	}//end refused()

	/**
	 * The generated passwords of a report, by user id.
	 *
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return array<string, string> The passwords by user id.
	 */
	private function passwordsOf(array $report): array {
		$passwords = [];
		foreach ((array) ($report['passwords'] ?? []) as $uid => $password) {
			$passwords[(string) $uid] = (string) $password;
		}

		return $passwords;
	}//end passwordsOf()

	/**
	 * The message for a set that was loaded, with a pointer to the check when not everything arrived.
	 *
	 * @param string               $set    The set id.
	 * @param array<string, mixed> $report The installer's report.
	 *
	 * @return string The message.
	 */
	private function loadedMessage(string $set, array $report): string {
		if (($report['ok'] ?? true) === false) {
			return 'Example set "' . $set . '" loaded, but not everything arrived. '
				. 'Run occ openregister:example-set:install ' . $set . ' --check for the details.';
		}

		return 'Example set "' . $set . '" loaded.';
	}//end loadedMessage()

	/**
	 * The app's top-level fragments, by set id.
	 *
	 * @return array<string, array<string, mixed>> Fragment content by set id, sorted by id.
	 */
	private function fragments(): array {
		$dir = $this->appManager->getAppPath(AppIdentity::APP_ID) . self::SET_DIR;
		$sets = [];
		$files = glob($dir . '/*.json');
		if ($files === false) {
			$files = [];
		}

		foreach ($files as $file) {
			$data = json_decode((string) file_get_contents($file), true);
			if (is_array($data) === false || is_string($data['set'] ?? null) === false || $data['set'] === '') {
				continue;
			}

			$sets[$data['set']] = $data;
		}

		ksort($sets);
		return $sets;

	}//end fragments()

	/**
	 * Count the objects of one fragment.
	 *
	 * @param mixed $objects The fragment's `objects`: a list, or lists by schema.
	 *
	 * @return int The number of objects.
	 */
	private function countObjects(mixed $objects): int {
		if (is_array($objects) === false) {
			return 0;
		}

		if (array_is_list($objects) === true) {
			return count($objects);
		}

		$count = 0;
		foreach ($objects as $forSchema) {
			$count += 1;
			if (is_array($forSchema) === true) {
				$count += (count($forSchema) - 1);
			}
		}

		return $count;

	}//end countObjects()

	/**
	 * A failed load.
	 *
	 * @param string $message Why.
	 *
	 * @return array{success: bool, message: string, passwords: array<string, string>, refusals: array<int, string>} The result.
	 */
	private function failure(string $message): array {
		return ['success' => false, 'message' => $message, 'passwords' => [], 'refusals' => []];

	}//end failure()
}//end class
