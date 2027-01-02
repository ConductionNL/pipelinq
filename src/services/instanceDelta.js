// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { mergeManifestDelta } from '@conduction/nextcloud-vue'

/**
 * Merge the install's own manifest delta over the built manifest.
 *
 * The page carries the app setting `manifest_delta` (DashboardController) as
 * initial state: a keyed structural delta in the format Buildiq writes, so an
 * install (a demo story, a customer) renames and removes menu items and
 * retitles pages without Buildiq. It is merged before Buildiq's own override,
 * which therefore still wins. Anything that is not a non-empty plain object
 * leaves the manifest as it is, and a merge that throws is logged and
 * ignored, so the setting can never stop the app from booting.
 *
 * @param {object} manifest The built manifest.
 * @param {unknown} delta The `manifest_delta` initial state.
 * @return {object} The manifest with the delta merged, or the manifest itself.
 * @spec openspec/specs/navigation-ia/spec.md
 */
export function applyInstanceDelta(manifest, delta) {
	if (
		delta === null
		|| typeof delta !== 'object'
		|| Array.isArray(delta)
		|| Object.keys(delta).length === 0
	) {
		return manifest
	}
	try {
		const { manifest: merged, orphanedDeltaPaths } = mergeManifestDelta(
			manifest,
			delta,
		)
		if (orphanedDeltaPaths.length > 0) {
			console.warn(
				'[pipelinq] The manifest_delta setting names entries this build does not have:',
				orphanedDeltaPaths,
			)
		}
		return merged
	} catch (error) {
		console.warn(
			'[pipelinq] The manifest_delta setting could not be merged and is ignored:',
			error,
		)
		return manifest
	}
}
