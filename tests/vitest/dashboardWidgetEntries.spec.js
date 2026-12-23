// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * The Nextcloud dashboard widget entries.
 *
 * Covers:
 *  - registerDashboardWidget registers the id with OCA.Dashboard and, when
 *    the dashboard calls back, loads the component and mounts it into the
 *    given element with the widget's title, t/n and the shared Pinia store,
 *    linking nextcloud-vue's stylesheet once.
 *  - each widget entry registers a loader for its own component under the id
 *    its PHP widget class (lib/Dashboard) declares, and imports no component,
 *    Vue, pinia or library code itself (dashboard-widgets-on-demand).
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { getActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const ROOT = resolve(__dirname, '../..')

describe('registerDashboardWidget', () => {
	let register

	beforeEach(() => {
		register = vi.fn()
		globalThis.OCA = { Dashboard: { register } }
	})

	afterEach(() => {
		delete globalThis.OCA
		document.body.innerHTML = ''
	})

	it('registers the widget id and mounts the component on callback', async () => {
		const { registerDashboardWidget } =
			await import('../../src/mountDashboardWidget.js')
		const seen = {}
		const Component = {
			props: { title: { type: String, default: '' } },
			render() {
				seen.title = this.title
				seen.t = typeof this.t
				seen.n = typeof this.n
				seen.pinia = getActivePinia() !== undefined
				return h('p', { class: 'mounted' }, this.title)
			},
		}

		const load = vi.fn(() => Promise.resolve({ default: Component }))
		registerDashboardWidget('pipelinq_test_widget', load)
		expect(register).toHaveBeenCalledTimes(1)
		const [id, callback] = register.mock.calls[0]
		expect(id).toBe('pipelinq_test_widget')
		expect(load).not.toHaveBeenCalled()

		const el = document.createElement('div')
		document.body.appendChild(el)
		await callback(el, { widget: { title: 'My leads' } })

		expect(load).toHaveBeenCalledTimes(1)
		expect(el.querySelector('.mounted').textContent).toBe('My leads')
		expect(seen).toEqual({
			title: 'My leads',
			t: 'function',
			n: 'function',
			pinia: true,
		})
		expect(
			document.querySelectorAll('link[data-pipelinq-library-css]'),
		).toHaveLength(1)
	})

	it('links the library stylesheet once for two widgets', async () => {
		const { registerDashboardWidget } =
			await import('../../src/mountDashboardWidget.js')
		const Component = { render: () => h('p') }
		registerDashboardWidget('pipelinq_a_widget', () =>
			Promise.resolve({ default: Component }),
		)
		registerDashboardWidget('pipelinq_b_widget', Component)
		for (const [, callback] of register.mock.calls) {
			const el = document.createElement('div')
			document.body.appendChild(el)
			await callback(el, { widget: { title: 'x' } })
		}
		const links = document.querySelectorAll('link[rel="stylesheet"]')
		expect(links).toHaveLength(1)
		expect(links[0].getAttribute('href')).toMatch(/\/css\/nextcloud-vue\.css$/)
		document.head.innerHTML = ''
	})

	it('imports nothing heavy itself, so a Dashboard that does not show the widget loads none of it', () => {
		const source = readFileSync(
			resolve(ROOT, 'src/mountDashboardWidget.js'),
			'utf8',
		)
		expect(source).not.toMatch(
			/^import .* from '(vue|pinia|@nextcloud\/vue|@conduction\/nextcloud-vue)'/m,
		)
		expect(source).not.toMatch(/^import .*'\.\/(pinia|dashboardWidgetApp)\.js'/m)
	})
})

describe('registerDashboardWidget: the catalogue', () => {
	let register
	let mod

	beforeEach(async () => {
		vi.resetModules()
		register = vi.fn()
		globalThis.OCA = { Dashboard: { register } }
		delete window._oc_l10n_registry_translations
		document.head.innerHTML = ''
		document.documentElement.setAttribute('lang', 'nl')
		const own = document.createElement('script')
		own.src =
			'http://localhost/custom_apps/pipelinq/js/pipelinq-myLeadsWidget-l10nOnDemand.js?v=abc123'
		own.nonce = 'n0nce'
		Object.defineProperty(document, 'currentScript', {
			value: own,
			configurable: true,
		})
		mod = await import('../../src/mountDashboardWidget.js')
		Object.defineProperty(document, 'currentScript', {
			value: null,
			configurable: true,
		})
	})

	afterEach(() => {
		delete globalThis.OCA
		delete window._oc_l10n_registry_translations
		document.documentElement.removeAttribute('lang')
		document.head.innerHTML = ''
		document.body.innerHTML = ''
	})

	const catalogueTags = () =>
		[...document.head.querySelectorAll('script')].filter((tag) =>
			tag.src.includes('/l10n/'),
		)
	const Component = { render: () => h('p', { class: 'mounted' }) }

	it('reads the catalogue next to the entry, in the page language, with its cache key', () => {
		const own = {
			src: 'http://localhost/custom_apps/pipelinq/js/pipelinq-myLeadsWidget-l10nOnDemand.js?v=abc123',
		}
		expect(mod.catalogueUrl(own, 'nl')).toBe(
			'http://localhost/custom_apps/pipelinq/l10n/nl.js?v=abc123',
		)
		expect(mod.catalogueUrl(own, 'de-DE')).toBe(
			'http://localhost/custom_apps/pipelinq/l10n/de_DE.js?v=abc123',
		)
		expect(mod.catalogueUrl(own, '')).toBeNull()
		expect(mod.catalogueUrl(null, 'nl')).toBeNull()
	})

	it('asks no catalogue until a widget is drawn, then once, before it mounts', async () => {
		mod.registerDashboardWidget('pipelinq_a_widget', Component)
		mod.registerDashboardWidget('pipelinq_b_widget', Component)
		expect(catalogueTags()).toHaveLength(0)
		const els = [document.createElement('div'), document.createElement('div')]
		els.forEach((el) => document.body.appendChild(el))
		const drawn = register.mock.calls.map(([, callback], i) =>
			callback(els[i], { widget: { title: 'x' } }),
		)
		await vi.waitFor(() => expect(catalogueTags()).toHaveLength(1))
		const tag = catalogueTags()[0]
		expect(tag.src).toBe(
			'http://localhost/custom_apps/pipelinq/l10n/nl.js?v=abc123',
		)
		expect(tag.nonce).toBe('n0nce')
		await new Promise((resolve) => setTimeout(resolve, 20))
		expect(document.querySelectorAll('.mounted')).toHaveLength(0)
		tag.onload()
		await Promise.all(drawn)
		expect(document.querySelectorAll('.mounted')).toHaveLength(2)
	})

	it('mounts in English when the catalogue does not load', async () => {
		mod.registerDashboardWidget('pipelinq_a_widget', Component)
		const el = document.createElement('div')
		document.body.appendChild(el)
		const drawn = register.mock.calls[0][1](el, { widget: { title: 'x' } })
		await vi.waitFor(() => expect(catalogueTags()).toHaveLength(1))
		catalogueTags()[0].onerror()
		await drawn
		expect(el.querySelector('.mounted')).not.toBeNull()
	})

	it('asks no catalogue the page already holds', async () => {
		window._oc_l10n_registry_translations = { pipelinq: { Leads: 'Leads' } }
		mod.registerDashboardWidget('pipelinq_a_widget', Component)
		const el = document.createElement('div')
		document.body.appendChild(el)
		await register.mock.calls[0][1](el, { widget: { title: 'x' } })
		expect(el.querySelector('.mounted')).not.toBeNull()
		expect(catalogueTags()).toHaveLength(0)
	})
})

const ENTRIES = [
	['createLeadWidget', 'CreateLeadWidget'],
	['dealsOverviewWidget', 'DealsOverviewWidget'],
	['findClientWidget', 'FindClientWidget'],
	['myLeadsWidget', 'MyLeadsWidget'],
	['recentActivitiesWidget', 'RecentActivitiesWidget'],
	['startRequestWidget', 'StartRequestWidget'],
]

describe('dashboard widget entries', () => {
	afterEach(() => {
		vi.resetModules()
		vi.doUnmock('../../src/mountDashboardWidget.js')
	})

	it.each(ENTRIES)(
		'%s registers %s under its PHP widget id',
		async (entry, component) => {
			const registerDashboardWidget = vi.fn()
			vi.doMock('../../src/mountDashboardWidget.js', () => ({
				registerDashboardWidget,
			}))
			const marker = { name: `${component}Marker` }
			vi.doMock(`../../src/views/widgets/${component}.vue`, () => ({
				default: marker,
			}))

			await import(`../../src/${entry}.js`)

			const php = readFileSync(
				resolve(ROOT, `lib/Dashboard/${component}.php`),
				'utf8',
			)
			const declared = php.match(/return '(pipelinq_[a-z_]+_widget)';/)[1]
			expect(registerDashboardWidget).toHaveBeenCalledTimes(1)
			const [id, load] = registerDashboardWidget.mock.calls[0]
			expect(id).toBe(declared)
			expect(typeof load).toBe('function')
			await expect(load()).resolves.toMatchObject({ default: marker })
			// The component is loaded on demand, never imported by the entry.
			const source = readFileSync(resolve(ROOT, `src/${entry}.js`), 'utf8')
			expect(source).not.toMatch(
				new RegExp(`^import .*${component}\\.vue`, 'm'),
			)
			vi.doUnmock(`../../src/views/widgets/${component}.vue`)
		},
	)
})
