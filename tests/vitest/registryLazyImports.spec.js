/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The component registry loads its components lazily by relative path; a
 * component that moved or was deleted would only fail when its page opens.
 * This reads the registry source and checks that every lazy import points at a
 * file that exists and that no component is registered twice.
 *
 * @spec openspec/changes/pipelinq-manifest-v1/design.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = resolve(__dirname, '../../src')
const source = readFileSync(resolve(SRC, 'registry.js'), 'utf8')
const loaders = [
	...source.matchAll(/lazyComponent\(\s*\(\)\s*=>\s*import\('([^']+)'\)/g),
].map((match) => match[1])

describe("the registry's lazy imports", () => {
	it('finds the lazy loaders it checks', () => {
		expect(loaders.length).toBeGreaterThan(100)
		expect(source.match(/import\('/g).length).toBeGreaterThanOrEqual(
			loaders.length,
		)
	})

	it('points every lazy import at a file that exists', () => {
		const missing = loaders.filter(
			(path) =>
				!existsSync(resolve(dirname(resolve(SRC, 'registry.js')), path)),
		)

		expect(missing).toEqual([])
	})

	it('loads each component file once', () => {
		const repeated = loaders.filter(
			(path, index) => loaders.indexOf(path) !== index,
		)

		expect(repeated).toEqual([])
	})
})
