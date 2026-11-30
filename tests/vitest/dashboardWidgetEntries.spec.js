// @vitest-environment jsdom
/**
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
		const { registerDashboardWidget } = await import('../../src/mountDashboardWidget.js')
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
		expect(seen).toEqual({ title: 'My leads', t: 'function', n: 'function', pinia: true })
		expect(document.querySelectorAll('link[data-pipelinq-library-css]')).toHaveLength(1)
	})

	it('links the library stylesheet once for two widgets', async () => {
		const { registerDashboardWidget } = await import('../../src/mountDashboardWidget.js')
		const Component = { render: () => h('p') }
		registerDashboardWidget('pipelinq_a_widget', () => Promise.resolve({ default: Component }))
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
		const source = readFileSync(resolve(ROOT, 'src/mountDashboardWidget.js'), 'utf8')
		expect(source).not.toMatch(/^import .* from '(vue|pinia|@nextcloud\/vue|@conduction\/nextcloud-vue)'/m)
		expect(source).not.toMatch(/^import .*'\.\/(pinia|dashboardWidgetApp)\.js'/m)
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

	it.each(ENTRIES)('%s registers %s under its PHP widget id', async (entry, component) => {
		const registerDashboardWidget = vi.fn()
		vi.doMock('../../src/mountDashboardWidget.js', () => ({ registerDashboardWidget }))
		const marker = { name: `${component}Marker` }
		vi.doMock(`../../src/views/widgets/${component}.vue`, () => ({ default: marker }))

		await import(`../../src/${entry}.js`)

		const php = readFileSync(resolve(ROOT, `lib/Dashboard/${component}.php`), 'utf8')
		const declared = php.match(/return '(pipelinq_[a-z_]+_widget)';/)[1]
		expect(registerDashboardWidget).toHaveBeenCalledTimes(1)
		const [id, load] = registerDashboardWidget.mock.calls[0]
		expect(id).toBe(declared)
		expect(typeof load).toBe('function')
		await expect(load()).resolves.toMatchObject({ default: marker })
		// The component is loaded on demand, never imported by the entry.
		const source = readFileSync(resolve(ROOT, `src/${entry}.js`), 'utf8')
		expect(source).not.toMatch(new RegExp(`^import .*${component}\\.vue`, 'm'))
		vi.doUnmock(`../../src/views/widgets/${component}.vue`)
	})
})
