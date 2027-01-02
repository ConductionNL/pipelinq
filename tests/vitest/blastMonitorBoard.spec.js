// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Board PqDeliveryMonitor: the blast name as a bold page title, "Verzending
 * annuleren" as an outlined button in the error ink, and the recent events
 * stamped to the minute ("10:02").
 *
 * @spec openspec/specs/marketing-ui/spec.md#requirement-live-send-monitor
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { fold } from './support/foldSource.js'

const at = new Date(2026, 9, 28, 10, 2, 41).toISOString()
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(async (url) =>
			url.includes('/deliveries')
				? {
						data: [
							{
								id: 'e1',
								deliveredAt: at,
								email: 'anna@ziggo.example',
								status: 'delivered',
							},
						],
					}
				: {
						data: {
							id: 'b1',
							name: 'Subsidieronde',
							status: 'sending',
							totals: { queued: 4, sent: 6 },
						},
					},
		),
		post: vi.fn(),
	},
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		props: ['variant'],
		template: '<button :data-variant="variant"><slot /></button>',
	},
	NcLoadingIcon: { template: '<i />' },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnBuildiqEditButton: { template: '<span />' },
	CnStatusBadge: {
		props: ['label'],
		template: '<span class="badge">{{ label }}</span>',
	},
}))

globalThis.t = (_app, text, vars) =>
	vars ? text.replace(/\{(\w+)\}/g, (m, k) => vars[k]) : text
globalThis.n = (_app, one, other, count, vars) =>
	globalThis.t(_app, count === 1 ? one : other, vars)
const { default: BlastMonitor } =
	await import('../../src/views/blasts/BlastMonitor.vue')
const source = readFileSync(
	path.resolve(__dirname, '../../src/views/blasts/BlastMonitor.vue'),
	'utf8',
)

/**
 * @return {Promise<object>} The mounted monitor.
 */
async function mountMonitor() {
	const wrapper = mount(BlastMonitor, {
		props: { id: 'b1' },
		global: {
			mocks: { t: globalThis.t, n: globalThis.n },
			stubs: { 'router-link': { template: '<a><slot /></a>' } },
		},
	})
	await flushPromises()
	return wrapper
}

describe('the send monitor as board PqDeliveryMonitor', () => {
	it('stamps a recent event to the minute', async () => {
		const wrapper = await mountMonitor()
		expect(wrapper.find('.blast-monitor__timeline time').text()).toBe('10:02')
		wrapper.unmount()
	})

	it('draws the cancel button outlined in the error ink, not filled', async () => {
		const wrapper = await mountMonitor()
		const cancel = wrapper.find('.blast-monitor__cancel')
		expect(cancel.exists()).toBe(true)
		expect(cancel.attributes('data-variant')).toBe('secondary')
		wrapper.unmount()
	})

	it("outranks the board look's neutral secondary with the error tag ink", () => {
		// look-board.css makes every secondary neutral at (0,3,0); the scoped
		// rule needs the page's class in front to win.
		const rule = source.match(
			/\.blast-monitor \.blast-monitor__cancel\.button-vue \{([^}]*)\}/,
		)
		expect(rule).not.toBeNull()
		expect(fold(rule[1])).toMatch(
			/border: 1px solid var\(--nldesign-component-status-badge-error-color, var\(--nl-color-red-text, var\(--color-error-text\)\)\)/,
		)
		expect(fold(rule[1])).toMatch(
			/color: var\(--nldesign-component-status-badge-error-color/,
		)
	})

	it('sets the page title bold at 28px on a 1.2 line', () => {
		expect(source).toMatch(
			/\.blast-monitor__header h1 \{[^}]*font-weight: 700;[^}]*line-height: 1\.2;/,
		)
	})

	it('draws the progress figure at 28px and the event rows at 14px', () => {
		expect(source).toMatch(/strong \{\s*font-size: 28px;\s*line-height: 1\.2;/)
		expect(source).toMatch(
			/\.blast-monitor__timeline li \{[^}]*font-size: 14px;/,
		)
	})
})

describe("the send monitor's recent events", () => {
	// Board PqDeliveryMonitor: eight events stamped the same minute, in the
	// order the deliveries come (a***@ziggo first, r***@sportcentrum last).
	it('keeps events of the same moment in the order they come', () => {
		const at = '2026-10-29T10:02:00Z'
		const emails = [
			'a@ziggo.example',
			'm@gmail.example',
			'j@hotmail.example',
			'i@verhoef-bv.example',
			'b@degraaf.example',
			's@outlook.example',
			'k@kpnmail.example',
			'r@sportcentrum.example',
		]
		const timeline = BlastMonitor.methods.buildTimeline(
			emails.map((email, i) => ({
				id: `d${i}`,
				email,
				status: 'delivered',
				sentAt: at,
			})),
		)
		expect(timeline.map((event) => event.email)).toEqual(emails)
	})

	it('puts the newest event first', () => {
		const timeline = BlastMonitor.methods.buildTimeline([
			{ id: 'old', sentAt: '2026-10-29T10:01:00Z' },
			{ id: 'new', sentAt: '2026-10-29T10:03:00Z' },
		])
		expect(timeline.map((event) => event.id)).toEqual(['new', 'old'])
	})
})

describe('the send monitor header as board PqDeliveryMonitor', () => {
	// The board draws "Terug naar blasts" as a 14px text link with a 16px
	// arrow, 20px above a header band padded 4px over and 8px under, with the
	// status line 6px under the title in 14px text: the title sits at y 133.
	const ruleOf = (selector) => {
		const match = source.match(
			new RegExp(
				`\\n${selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} \\{([^}]*)\\}`,
			),
		)
		return match ? match[1] : ''
	}

	it('draws the back link as a text link, not a button', async () => {
		const wrapper = await mountMonitor()
		const back = wrapper.find('.blast-monitor__back')
		expect(back.element.tagName).toBe('A')
		expect(back.text()).toBe('Back to blasts')
		wrapper.unmount()
	})

	it('sets the back link at 14px semibold with a 16px arrow', () => {
		expect(ruleOf('.blast-monitor__back')).toMatch(
			/font-size: 14px;[\s\S]*font-weight: 600;/,
		)
		expect(source).toMatch(/<ArrowLeft :size="16" \/>/)
	})

	it('spaces the page 20px and pads the header band 4px over, 8px under', () => {
		expect(ruleOf('.blast-monitor')).toContain('gap: 20px;')
		expect(ruleOf('.blast-monitor__header')).toContain('padding: 4px 0 8px;')
	})

	it('puts the status line 6px under the title in 14px text', () => {
		expect(ruleOf('.blast-monitor__heading')).toMatch(
			/flex-direction: column;[\s\S]*gap: 6px;/,
		)
		expect(ruleOf('.blast-monitor__header h1')).toContain('margin: 0;')
		expect(ruleOf('.blast-monitor__meta')).toMatch(
			/font-size: 14px;[\s\S]*line-height: normal;/,
		)
	})
})
