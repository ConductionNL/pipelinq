/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Marketplace menu entry carries the Tier A store glyph, sits in the
 * footer between Documentation and Reports, and the glyph is registered in
 * the app's icon map so the menu can resolve it.
 *
 * @spec openspec/specs/pipelinq-store-surface/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const byLabel = (label) => manifest.menu.find((entry) => entry.label === label)

describe('the Marketplace menu entry', () => {
	it('declares the StoreOutline glyph in the footer, between Documentation and Reports', () => {
		const store = byLabel('Marketplace')
		expect(store.icon).toBe('StoreOutline')
		expect(store.section).toBe('footer')
		expect(store.order).toBeGreaterThan(byLabel('Documentation').order)
		expect(store.order).toBeLessThan(byLabel('Reports').order)
	})

	it('resolves the glyph from src/icons.js', () => {
		const source = fs.readFileSync(path.join(ROOT, 'src', 'icons.js'), 'utf8')
		expect(source).toMatch(
			/import StoreOutline from 'vue-material-design-icons\/StoreOutline\.vue'/,
		)
		const exported = source.slice(source.lastIndexOf('export'))
		expect(exported).toMatch(/\bStoreOutline,/)
	})
})
