/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * Pipelinq has no knowledge base pages of its own: no menu entry and no route
 * names it, and the knowledge widget on the operational dashboard is the only
 * way in.
 *
 * @spec openspec/specs/kennisbank/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import bundledManifest from '../../src/manifest.json'

const modules = import.meta.glob('../../src/manifest.d/*.json', {
	eager: true,
	import: 'default',
})
const sources = [bundledManifest, ...Object.values(modules)]
const pages = sources.flatMap((source) => source.pages ?? [])
const menu = sources.flatMap((source) => source.menu ?? [])

const KNOWLEDGE_BASE = /kennisbank|knowledge[-\s]?base|kennisartikel/i

describe('the knowledge base has no menu entry or route', () => {
	it('has no menu entry that names it', () => {
		expect(menu.length).toBeGreaterThan(0)
		const found = menu
			.filter((entry) =>
				[entry.id, entry.label, entry.route, entry.href].some((value) =>
					KNOWLEDGE_BASE.test(String(value ?? '')),
				),
			)
			.map((entry) => entry.id)
		expect(found).toEqual([])
	})

	it('has no page or route that names it', () => {
		expect(pages.length).toBeGreaterThan(0)
		const found = pages
			.filter((page) =>
				[page.id, page.route, page.component].some((value) =>
					KNOWLEDGE_BASE.test(String(value ?? '')),
				),
			)
			.map((page) => page.id)
		expect(found).toEqual([])
	})

	it('registers no server route for it', () => {
		const routes = readFileSync(
			new URL('../../appinfo/routes.php', import.meta.url),
			'utf8',
		)
		expect(routes).toContain("'name' => 'settings#index'")
		expect(routes).not.toMatch(/'name'\s*=>\s*'(public)?kennis/i)
	})

	it('keeps the knowledge widget as the way in, mounted as a dashboard widget', () => {
		const dashboards = pages.filter((page) => page.type === 'dashboard')
		const mounted = dashboards.filter((page) =>
			JSON.stringify(page.config ?? {}).includes('"xwiki-knowledge"'),
		)
		expect(mounted.length).toBeGreaterThan(0)
	})

	it('matches the names it guards against', () => {
		expect(KNOWLEDGE_BASE.test('KennisbankList')).toBe(true)
		expect(KNOWLEDGE_BASE.test('/kennisbank/12')).toBe(true)
		expect(KNOWLEDGE_BASE.test('Knowledge base')).toBe(true)
		expect(KNOWLEDGE_BASE.test('Contacts')).toBe(false)
	})
})
