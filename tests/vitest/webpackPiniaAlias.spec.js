// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

/**
 * pinia 4 ships only an exports map (no `main`), so a directory alias makes
 * webpack fall back to `main` and every `import … from 'pinia'` fails. The
 * singleton alias points at the entry file the exports map names.
 */
import { existsSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)

/**
 * Load webpack.config.js as the production build does.
 *
 * @return {object} The config.
 */
function productionConfig() {
	const before = { ...process.env }
	process.env.NODE_ENV = 'production'
	process.env.npm_package_name = process.env.npm_package_name || 'pipelinq'
	process.env.npm_package_version = process.env.npm_package_version || '0.0.0'
	try {
		const path = require.resolve('../../webpack.config.js')
		delete require.cache[path]
		return require(path)
	} finally {
		process.env = before
	}
}

describe('webpack pinia alias', () => {
	it('points at the entry file of the pinia exports map', () => {
		const alias = productionConfig().resolve.alias.pinia$
		const pkgPath = require.resolve('pinia/package.json')
		const pkg = JSON.parse(readFileSync(pkgPath, 'utf8'))
		const entry =
			typeof pkg.exports['.'] === 'string'
				? pkg.exports['.']
				: pkg.exports['.'].default || pkg.exports['.'].import

		expect(existsSync(alias)).toBe(true)
		expect(alias).toBe(resolve(dirname(pkgPath), entry))
	})
})
