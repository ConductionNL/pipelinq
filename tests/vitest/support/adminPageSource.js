/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page's markup as one piece: `src/views/settings/Settings.vue`
 * with every tab component tag (`<GeneralTab … />`, `<PosTab … />`, …)
 * replaced by that component's own template. The page draws one component
 * per tab, so the sources the specs read for the sections, their order and
 * their tab live in several files; expanded in place they read as the page
 * renders.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-tab-components/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const DIR = resolve(__dirname, '../../../src/views/settings')

/** The tab components the root page mounts, by tag. */
export const TAB_COMPONENTS = {
	GeneralTab: 'tabs/GeneralTab.vue',
	ConnectionsTab: 'tabs/ConnectionsTab.vue',
	IntegrationsTab: 'tabs/IntegrationsTab.vue',
	PosTab: 'tabs/PosTab.vue',
	MarketingTab: 'tabs/MarketingTab.vue',
}

/**
 * One file's source.
 *
 * @param {string} file A path under src/views/settings.
 * @return {string} Its source.
 */
export function settingsFile(file) {
	return readFileSync(resolve(DIR, file), 'utf8')
}

/**
 * The template of a single-file component, without its outer `<template>`.
 *
 * @param {string} source The component source.
 * @return {string} The markup inside the outer template.
 */
export function templateOf(source) {
	const open = source.indexOf('<template>')
	const close = source.lastIndexOf('</template>', source.indexOf('<script>'))
	return source.slice(open + '<template>'.length, close)
}

/**
 * The root page's source with each tab component tag replaced by that tab's
 * template, so a spec reads the page as it renders.
 *
 * @return {string} The expanded source (template, then the root's script).
 */
export function adminPageSource() {
	let source = settingsFile('Settings.vue')
	for (const [tag, file] of Object.entries(TAB_COMPONENTS)) {
		const pattern = new RegExp(`<${tag}\\b[^>]*?/>`)
		source = source.replace(pattern, () => templateOf(settingsFile(file)))
	}
	return source
}

/**
 * Every script the admin page runs: the root's and each tab component's.
 *
 * @return {string} The scripts, root first.
 */
export function adminPageScripts() {
	return ['Settings.vue', ...Object.values(TAB_COMPONENTS)]
		.map((file) => {
			const source = settingsFile(file)
			return source.slice(source.indexOf('<script>'))
		})
		.join('\n')
}
