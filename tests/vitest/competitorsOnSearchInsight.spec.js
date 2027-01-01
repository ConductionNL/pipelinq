/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The competitor watches are a section of Search insight (declarative-pages-g1):
 * the hand-written Competitors page is no longer a routed custom page, nothing
 * in the menu points at it, the section on Search insight still mounts it with
 * its events list, and an old /marketing/competitors link lands on Search insight.
 */

import { readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const src = resolve(__dirname, '../../src')
const read = (path) => readFileSync(resolve(src, path), 'utf8')
const fragments = readdirSync(resolve(src, 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.map((name) => JSON.parse(read(`manifest.d/${name}`)))
const manifests = [JSON.parse(read('manifest.json')), ...fragments]

/**
 * Every object anywhere in a JSON tree.
 *
 * @param {*} node The tree.
 * @return {object[]} The objects.
 */
function objects(node) {
	if (Array.isArray(node)) {
		return node.flatMap(objects)
	}
	if (node && typeof node === 'object') {
		return [node, ...Object.values(node).flatMap(objects)]
	}
	return []
}

describe('competitor watches on Search insight', () => {
	it('declares no CompetitorWatches page in the manifest or its fragments', () => {
		const pages = manifests.flatMap((manifest) => manifest.pages ?? [])
		expect(pages.map((page) => page.id)).not.toContain('CompetitorWatches')
		expect(pages.map((page) => page.component)).not.toContain(
			'CompetitorWatchesView',
		)
		expect(pages.map((page) => page.route)).not.toContain('/marketing/competitors')
	})

	it('leaves no menu entry or module link pointing at the old page', () => {
		const routes = manifests.flatMap(objects).map((node) => node.route)
		expect(routes).not.toContain('CompetitorWatches')
		expect(read('menu-layout.simple.json')).not.toContain('"CompetitorWatches"')
	})

	it('no longer registers the view as a page', () => {
		expect(read('registry.js')).not.toMatch(/CompetitorWatchesView/)
	})

	it('keeps the watches and their events as the Competitors section of Search insight', () => {
		const view = read('views/marketing/SearchQueries.vue')
		expect(view).toContain('data-testid="search-insight-competitors"')
		expect(view).toMatch(/<CompetitorWatches embedded \/>/)
		const watches = read('views/marketing/CompetitorWatches.vue')
		expect(watches).toContain('data-testid="competitors-events"')
		expect(watches).not.toMatch(/<section\s+v-else\s+class="competitors__section"\s+data-testid="competitors-events"/)
	})

	it('sends an old /marketing/competitors link to Search insight', () => {
		expect(read('main.js')).toContain(
			"routes.push({ path: '/marketing/competitors', redirect: '/marketing/search-queries' })",
		)
	})
})
