/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The keyword proposals are a section of Search insight (declarative-pages-g1):
 * the hand-written Keywords page is no longer a routed custom page, nothing in
 * the menu points at it, the section on Search insight still mounts it, and an
 * old /marketing/keywords link lands on Search insight.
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

describe('keyword proposals on Search insight', () => {
	it('declares no KeywordIntelligence page in the manifest or its fragments', () => {
		const pages = manifests.flatMap((manifest) => manifest.pages ?? [])
		expect(pages.map((page) => page.id)).not.toContain('KeywordIntelligence')
		expect(pages.map((page) => page.component)).not.toContain(
			'KeywordIntelligenceView',
		)
		expect(pages.map((page) => page.route)).not.toContain('/marketing/keywords')
	})

	it('leaves no menu entry or module link pointing at the old page', () => {
		const routes = manifests.flatMap(objects).map((node) => node.route)
		expect(routes).not.toContain('KeywordIntelligence')
		expect(read('menu-layout.simple.json')).not.toContain(
			'"KeywordIntelligence"',
		)
	})

	it('no longer registers the view as a page, only as the Keywords tab widget', () => {
		const registry = read('registry.js')
		expect(registry).not.toMatch(/KeywordIntelligenceView: \{/)
		expect(registry).toMatch(/SearchKeywordsWidget: \{\s*kind: 'widget'/)
	})

	it('keeps the proposals as the Keywords tab of Search insight', () => {
		const searchInsight = manifests
			.flatMap((manifest) => manifest.pages ?? [])
			.find((page) => page.id === 'SearchQueries')
		expect(searchInsight.route).toBe('/marketing/search-queries')
		const tabs = searchInsight.config.widgets.find((widget) => widget.type === 'tabs')
		const keywordsTab = tabs.content.tabs.find((tab) => tab.label === 'Keywords')
		const keywordsWidget = searchInsight.config.widgets.find((widget) => widget.id === keywordsTab.widgetId)
		expect(keywordsWidget.type).toBe('SearchKeywordsWidget')
	})

	it('sends an old /marketing/keywords link to Search insight', () => {
		expect(read('main.js')).toContain(
			"routes.push({ path: '/marketing/keywords', redirect: '/marketing/search-queries' })",
		)
	})
})
