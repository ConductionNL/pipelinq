/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bundles' component styles are extracted to stylesheets that the pages
 * link, instead of style-loader inserting them as <style> tags on every load.
 * A page that loads an entry must link that entry's sheet (and the shared
 * library chunk's sheet when it loads that chunk), or its components render
 * unstyled.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const ROOT = path.resolve(__dirname, '../..')
const webpackConfig = fs.readFileSync(path.join(ROOT, 'webpack.config.js'), 'utf8')
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8')

describe('component styles are linked sheets', () => {
	it('swaps style-loader for the extract loader and writes the initial sheets to css/', () => {
		expect(webpackConfig).toContain('MiniCssExtractPlugin.loader')
		expect(webpackConfig).toContain("'../css/'")
	})

	it('fails the build when a linked sheet is not emitted', () => {
		expect(fold(webpackConfig)).toMatch(
			/LINKED_STYLES = \['main', 'adminSettings', 'portal', 'mailAddIn', 'shared-nc-vue'\]/,
		)
	})

	it.each([
		['templates/index.php', 'main'],
		['templates/portal.php', 'portal'],
		['templates/settings/admin.php', 'adminSettings'],
	])(
		'%s links the shared chunk sheet and the %s sheet after nextcloud-vue',
		(template, entry) => {
			const source = read(template)
			const library = source.indexOf("addStyle($appId, 'nextcloud-vue')")
			const shared = source.indexOf(
				"addStyle($appId, $appId . '-shared-nc-vue')",
			)
			const own = source.indexOf(`addStyle($appId, $appId . '-${entry}')`)
			expect(library).toBeGreaterThan(-1)
			expect(shared).toBeGreaterThan(library)
			expect(own).toBeGreaterThan(shared)
		},
	)

	it('the Outlook add-in page links its own sheet', () => {
		expect(read('templates/mail-add-in.php')).toContain(
			"addStyle($appId, $appId . '-mailAddIn')",
		)
	})
})
