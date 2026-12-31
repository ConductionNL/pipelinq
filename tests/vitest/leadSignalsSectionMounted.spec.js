// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lead page's Signals card mounted: it draws nothing without a line, draws
 * the lead's own lines with their tone, adds the lines derived from the quote
 * and the client's question, and survives a failed read.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-the-lead-page-shows-signals-before-the-next-contact-req-lead-signals-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const sources = vi.hoisted(() => ({ fetchSignalSources: vi.fn() }))

vi.mock('@nextcloud/l10n', () => ({ getCanonicalLocale: () => 'en' }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDetailCard: defineComponent({
		name: 'CnDetailCard',
		props: ['title'],
		render() {
			return h(
				'section',
				{ 'data-title': this.title },
				this.$slots.default?.(),
			)
		},
	}),
}))
vi.mock('../../src/services/leadSignals.js', async (importOriginal) => ({
	...(await importOriginal()),
	fetchSignalSources: sources.fetchSignalSources,
}))

globalThis.t = (app, text, vars = {}) =>
	text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))

const translate = { mixins: [{ methods: { t: globalThis.t } }] }

const { default: LeadSignalsSection } =
	await import('../../src/components/LeadSignalsSection.vue')

beforeEach(() => {
	sources.fetchSignalSources.mockReset()
	sources.fetchSignalSources.mockResolvedValue({ quote: null, question: null })
})

/**
 * @param {object} props The props of the card.
 * @return {Promise<object>} The mounted card, after its read.
 */
async function card(props = {}) {
	const wrapper = mount(LeadSignalsSection, { props, global: translate })
	await flushPromises()
	return wrapper
}

const lines = (wrapper) => wrapper.findAll('[data-testid="lead-signal"]')

describe('LeadSignalsSection', () => {
	it('draws no card without a line', async () => {
		const wrapper = await card({ leadId: 'l-1' })

		expect(wrapper.find('[data-testid="lead-signals"]').exists()).toBe(false)
		expect(wrapper.html()).not.toContain('Signals')
	})

	it("draws the lead's own lines, trimmed, with their tone, an unknown tone as info, blanks left out", async () => {
		const wrapper = await card({
			signals: [
				'  Call back soon ',
				{ text: 'Contract ends', tone: 'warning' },
				{ text: 'Paid', tone: 'success' },
				{ text: 'Odd', tone: 'shiny' },
				'   ',
				{ text: '' },
			],
		})

		expect(wrapper.find('section').attributes('data-title')).toBe('Signals')
		expect(lines(wrapper).map((line) => line.text())).toEqual([
			'Call back soon',
			'Contract ends',
			'Paid',
			'Odd',
		])
		const tones = lines(wrapper).map((line) =>
			line
				.find('.lead-signals__dot')
				.classes()
				.find((c) => c.startsWith('lead-signals__dot--')),
		)
		expect(tones).toEqual([
			'lead-signals__dot--info',
			'lead-signals__dot--warning',
			'lead-signals__dot--success',
			'lead-signals__dot--info',
		])
	})

	it('reads the quote and the question of the lead and puts their lines before its own', async () => {
		sources.fetchSignalSources.mockResolvedValue({
			quote: { number: 'Q-7', openedAt: '2026-11-27T10:00:00' },
			question: { occurredAt: '2026-11-20T09:00:00' },
		})
		const wrapper = await card({ leadId: 'l-1', signals: ['Own line'] })

		expect(sources.fetchSignalSources).toHaveBeenCalledWith('l-1')
		expect(lines(wrapper).map((line) => line.text())).toEqual([
			'Quote opened by the client on November 27, not accepted yet',
			'A question from the client has been open since November 20',
			'Own line',
		])
	})

	it('names the customer portal in the quote line when it has a name', async () => {
		sources.fetchSignalSources.mockResolvedValue({
			quote: { openedAt: '2026-11-27T10:00:00' },
			question: null,
		})
		const wrapper = await card({ leadId: 'l-1', portalName: 'Mijn Zuidwaard' })

		expect(lines(wrapper)[0].text()).toBe(
			'Quote opened in Mijn Zuidwaard on November 27, not accepted yet',
		)
	})

	it('reads nothing without a lead id', async () => {
		await card({ signals: ['Own line'] })

		expect(sources.fetchSignalSources).not.toHaveBeenCalled()
	})

	it('keeps its own lines and drops the derived ones when the read fails', async () => {
		sources.fetchSignalSources.mockResolvedValueOnce({
			quote: { openedAt: '2026-11-27T10:00:00' },
			question: null,
		})
		const wrapper = await card({ leadId: 'l-1', signals: ['Own line'] })
		expect(lines(wrapper)).toHaveLength(2)

		sources.fetchSignalSources.mockRejectedValueOnce(new Error('offline'))
		await wrapper.setProps({ leadId: 'l-2' })
		await flushPromises()

		expect(lines(wrapper).map((line) => line.text())).toEqual(['Own line'])
	})
})
