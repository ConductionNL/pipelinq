<?php

/**
 * ExampleSetLoaderInterface: the example sets this app ships, loadable from the setup wizard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\Pipelinq\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.app
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Lists and loads OpenRegister example sets (lib/Settings/example-sets) for the setup wizard.
 *
 * Today the loader calls OpenRegister's example-set services in-process, as
 * `occ openregister:example-set:install` does. When OpenRegister offers its
 * own example-set service interface, only the implementation changes.
 */
interface ExampleSetLoaderInterface {

	/**
	 * The example sets this app ships a fragment of, as wizard choices.
	 *
	 * @return array<int, array{id: string, label: string, description: string, objectCount: int, icon: string}> The sets.
	 *
	 * @spec openspec/changes/archive/2026-12-26-example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	public function listChoices(): array;

	/**
	 * Whether an id names a set this app ships.
	 *
	 * @param string $set The set id.
	 *
	 * @return bool True when the set can be loaded.
	 *
	 * @spec openspec/changes/archive/2026-12-26-example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	public function isKnown(string $set): bool;

	/**
	 * Load one example set through OpenRegister.
	 *
	 * @param string $set The set id.
	 *
	 * @return array{success: bool, message: string, passwords: array<string, string>, refusals: array<int, string>}
	 *         `passwords` holds the uid and password of every account this run made, to show once.
	 *
	 * @spec openspec/changes/archive/2026-12-26-example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	public function load(string $set): array;
}//end interface
