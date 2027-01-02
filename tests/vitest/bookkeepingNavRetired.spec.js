/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The bookkeeping menu entries left with the move to shillinq; the Z-report pages stayed.
 *
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#scenario-bookkeeping-nav-entries-are-gone-but-the-z-report-list-deep-link-works
 * @spec openspec/specs/pipelinq-bookkeeping-to-shillinq/spec.md#scenario-the-gl-mapping-admin-page-is-removed
 */

import { readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const src = resolve(__dirname, '../../src')
const read = (file) => JSON.parse(readFileSync(file, 'utf8'))
const fragments = readdirSync(join(src, 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.map((name) => read(join(src, 'manifest.d', name)))
const manifests = [read(join(src, 'manifest.json')), ...fragments]
const layouts = ['menu-layout.json', 'menu-layout.simple.json'].map((name) =>
	read(join(src, name)),
)

/**
 * Every menu entry (and its children) of a manifest or menu layout.
 *
 * @param {Array} entries The entries.
 * @return {Array} The entries, flattened.
 */
function flatten(entries) {
	return (entries || []).flatMap((entry) => [entry, ...flatten(entry.children)])
}

const menuEntries = [...manifests, ...layouts].flatMap((file) => flatten(file.menu))

describe('bookkeeping navigation after the move to shillinq', () => {
	it('has no bookkeeping menu entry in the manifest, its fragments or the menu layouts', () => {
		expect(menuEntries.length).toBeGreaterThan(20)
		const labels = menuEntries.map((entry) => String(entry.label).toLowerCase())
		expect(labels).not.toContain('boekhoudkundige afhandeling')
		expect(labels).not.toContain('pos bookkeeping')
	})

	it('names neither entry as a value anywhere in those files', () => {
		const values = []
		const collect = (node) => {
			if (typeof node === 'string') {
				values.push(node.toLowerCase())
			} else if (node && typeof node === 'object') {
				Object.values(node).forEach(collect)
			}
		}
		;[...manifests, ...layouts].forEach(collect)

		expect(values.length).toBeGreaterThan(1000)
		expect(values).not.toContain('boekhoudkundige afhandeling')
		expect(values).not.toContain('pos bookkeeping')
	})

	it('declares no page on the retired GL-mapping admin route', () => {
		const routes = manifests.flatMap((file) =>
			(file.pages || []).map((page) => page.route),
		)

		expect(routes.length).toBeGreaterThan(50)
		expect(
			routes.filter((route) =>
				String(route).startsWith('/admin/pos-bookkeeping'),
			),
		).toEqual([])
	})

	it('still declares the Z-report list and detail pages on their direct routes', () => {
		const pages = manifests.flatMap((file) => file.pages || [])
		const byRoute = Object.fromEntries(pages.map((page) => [page.route, page]))

		expect(byRoute['/pos/z-reports']).toMatchObject({
			id: 'ZReports',
			type: 'index',
		})
		expect(byRoute['/pos/z-reports/:id']).toMatchObject({
			id: 'ZReportDetail',
			type: 'detail',
		})
	})
})
