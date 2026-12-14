/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * nextcloud-vue's stylesheet is a linked file (css/nextcloud-vue.css, copied
 * by the library's LibraryStylesheetCopy in webpack.config.js), not CSS text
 * inside the bundles. So every page that
 * loads the -shared-nc-vue chunk must link it, or its library components
 * render unstyled.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-crm-dashboard-layout
 */

import { readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const read = (file) => readFileSync(join(root, file), 'utf8')

const loaders = [
	'templates/index.php',
	'templates/portal.php',
	'templates/settings/admin.php',
]

describe('nextcloud-vue stylesheet', () => {
	it('is linked by every page that loads the shared nextcloud-vue chunk', () => {
		for (const file of loaders) {
			expect(read(file), file).toContain("'-shared-nc-vue'")
			expect(read(file), file).toMatch(/addStyle\([^)]*'nextcloud-vue'\)/)
		}
	})

	it('is linked by the dashboard widgets only when one is drawn (dashboard-widgets-on-demand)', () => {
		const widget = read('lib/Dashboard/AbstractPipelinqWidget.php')
		expect(widget).not.toContain("'-shared-nc-vue'")
		expect(widget).not.toMatch(/addStyle\([^)]*'nextcloud-vue'\)/)
		expect(read('src/dashboardWidgetApp.js')).toMatch(
			/generateFilePath\('pipelinq', 'css', 'nextcloud-vue\.css'\)/,
		)
	})

	it('is no longer inserted from the bundles', () => {
		for (const file of ['src/main.js', 'src/settings.js']) {
			expect(read(file), file).not.toMatch(
				/import\s+'@conduction\/nextcloud-vue\/css\/index\.css'/,
			)
		}
	})

	it('is copied to css/ by the build', () => {
		const config = read('webpack.config.js')
		expect(config).toMatch(
			/\{[^}]*\bLibraryStylesheetCopy\b[^}]*\}\s*=\s*require\('@conduction\/nextcloud-vue\/webpack'\)/,
		)
		// No `to` option: the plugin writes its default, css/nextcloud-vue.css.
		expect(config).toContain('new LibraryStylesheetCopy()')
	})
})
