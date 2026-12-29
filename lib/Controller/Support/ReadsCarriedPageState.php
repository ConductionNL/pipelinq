<?php

/**
 * Pipelinq ReadsCarriedPageState.
 *
 * The signed-in user's preferences and settings, read for the dashboard page; a failed read is null.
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

/**
 * Reads the preferences and settings controllers for a page that carries their
 * answers. The host class provides the nullable `$preferences` and `$settings`
 * properties.
 *
 * @spec exclude shared plumbing of the class that uses it, no spec surface of its own.
 */
trait ReadsCarriedPageState {

	/**
	 * The reader's stored preferences in the shape nextcloud-vue reads from the page, or null.
	 *
	 * `values` is always a JSON object (an empty map too), because the library
	 * only answers from a carried object; null means it asks the endpoint.
	 *
	 * @return array{values: object}|null The carried preferences, or null.
	 *
	 * @spec openspec/specs/pipelinq-walkthrough/spec.md
	 */
	private function userPreferences(): ?array {
		if ($this->preferences === null) {
			return null;
		}

		try {
			$values = $this->preferences->storedPreferences();
		} catch (\Throwable $failure) {
			return null;
		}

		if ($values === null) {
			return null;
		}

		return ['values' => (object) $values];
	}//end userPreferences()

	/**
	 * The answer `GET /api/settings` gives the signed-in user, without `screenPopPossible`, or null.
	 *
	 * The endpoint's own read, so the config map, `openRegisters` and
	 * `isAdmin` are exactly what the settings store would have fetched.
	 * It reads no OpenRegister object, so a slow or absent OpenRegister
	 * cannot hold up the page. Null means the store asks the endpoint.
	 *
	 * @return array<string, mixed>|null The settings answer, or null.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function settingsAnswer(): ?array {
		if ($this->settings === null) {
			return null;
		}

		try {
			return $this->settings->pageAnswer();
		} catch (\Throwable $failure) {
			return null;
		}
	}//end settingsAnswer()
}//end trait
