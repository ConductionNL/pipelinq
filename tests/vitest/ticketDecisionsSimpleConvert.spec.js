// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Convert to case shows once on the simple structure's ticket page: that page
 * offers it in its own Case section, so the Decisions tab's head leaves it
 * out. Tested as the simple overlay builds the page and as the registry maps
 * the head widget's content onto the component.
 *
 * @spec openspec/specs/ticket-decisions/spec.md#requirement-the-ticket-page-has-a-decisions-tab-req-tdt-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import manifest from '../../src/manifest.json'
import simpleLayout from '../../src/menu-layout.simple.json'
import { applyPageOverlay } from '../../src/utils/structureProfile.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (app, text) => text,
}))
vi.mock('../../src/views/requests/RequestConversionSection.vue', () => ({
	default: {
		name: 'RequestConversionSection',
		props: ['requestId'],
		render() {
			return h('div', { 'data-stub': 'convert', 'data-request': this.requestId })
		},
	},
}))

let registry

beforeAll(async () => {
	globalThis.t = (_app, text) => text
	globalThis.n = (_app, one, many, count) => (count === 1 ? one : many)
	registry = (await import('../../src/registry.js')).default
}, 60000)

const fullPage = manifest.pages.find((entry) => entry.id === 'TicketDetail')
const overlay = simpleLayout.pages.find((entry) => entry.id === 'TicketDetail')
const simplePage = applyPageOverlay(fullPage, overlay)
const widgetOf = (page, id) => page.config.widgets.find((widget) => widget.id === id)

async function mountHead(content) {
	const wrapper = mount(registry.TicketDecisionRoutesWidget.component, {
		props: { objectId: 't-1', objectData: { id: 't-1' }, content: { ...content, card: false } },
		global: { mocks: { t: (app, text) => text } },
	})
	// The registry loads the head component lazily; wait until it has rendered,
	// since a cold import can take longer than a fixed number of ticks.
	await vi.waitFor(async () => {
		await flushPromises()
		if (wrapper.text().includes('decidiq') === false) {
			throw new Error('the head component has not rendered yet')
		}
	}, { timeout: 15000, interval: 20 })
	return wrapper
}

describe('Convert to case shows once in the simple structure', () => {
	it('the simple ticket page has its own Case section with Convert to case', () => {
		const caseSection = widgetOf(simplePage, 'ticket-case')
		expect(caseSection.type).toBe('RequestConversionWidget')
		expect(registry.RequestConversionWidget.kind).toBe('widget')
	})

	it('the simple page sets the Decisions head to leave Convert to case out; the full page does not', () => {
		expect(widgetOf(simplePage, 'ticket-decision-routes').content.convert).toBe(false)
		expect(widgetOf(fullPage, 'ticket-decision-routes').content.convert).toBeUndefined()
	})

	it('the Decisions head of the simple page names the two routes and has no second Convert to case', async () => {
		const wrapper = await mountHead(widgetOf(simplePage, 'ticket-decision-routes').content)
		expect(wrapper.find('[data-stub="convert"]').exists()).toBe(false)
		expect(wrapper.text()).toContain('made and signed in decidiq')
	})

	it('the Decisions head of the full page keeps Convert to case for this ticket', async () => {
		const wrapper = await mountHead(widgetOf(fullPage, 'ticket-decision-routes').content)
		expect(wrapper.find('[data-stub="convert"]').attributes('data-request')).toBe('t-1')
	})
})
