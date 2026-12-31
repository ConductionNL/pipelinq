// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Routing rules section mounted: what the administrator sees while it
 * loads, when the flow is missing or off, and as rules are edited, moved,
 * removed and checked before saving.
 *
 * @spec openspec/specs/inbound-ticket-intake/spec.md#requirement-an-administrator-routes-new-tickets-by-rules-req-itq-005
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) => String(vars[key] ?? match)),
}))
vi.mock('@nextcloud/vue', () => {
	const box = (name, tag) =>
		defineComponent({
			name,
			inheritAttrs: true,
			render() {
				return h(tag, { 'data-stub': name }, this.$slots.default?.())
			},
		})
	return {
		NcSettingsSection: box('NcSettingsSection', 'section'),
		NcLoadingIcon: box('NcLoadingIcon', 'span'),
		NcNoteCard: box('NcNoteCard', 'div'),
		NcSelect: box('NcSelect', 'div'),
		NcTextField: defineComponent({
			name: 'NcTextField',
			props: ['modelValue', 'label'],
			emits: ['update:modelValue'],
			render() {
				return h('input', {
					'aria-label': this.label,
					value: this.modelValue,
					onInput: (e) => this.$emit('update:modelValue', e.target.value),
				})
			},
		}),
		NcButton: defineComponent({
			name: 'NcButton',
			props: ['disabled'],
			emits: ['click'],
			render() {
				return h(
					'button',
					{ disabled: this.disabled, onClick: () => this.$emit('click') },
					this.$slots.default?.(),
				)
			},
		}),
	}
})

const { default: RoutingRulesSettings } =
	await import('../../src/views/settings/RoutingRulesSettings.vue')

/**
 * The shipped flow, with the given rules before its catch-all.
 *
 * @param {Array<object>} rules Rules as decision-table rows.
 * @param {boolean} enabled Whether the flow is on.
 * @return {object} The flow.
 */
function flow(rules = [], enabled = false) {
	return {
		id: 7,
		uuid: 'flow-uuid',
		name: 'Route incoming tickets',
		app: 'pipelinq',
		enabled,
		nodes: [
			{
				id: 'routing-rules',
				type: 'openregister.decision-table',
				config: {
					table: {
						rules: [
							...rules,
							{
								id: 'everything-else',
								inputEntries: ['-', '-', '-', '-', '-'],
								outputEntries: ['', 'normal'],
							},
						],
					},
				},
			},
		],
	}
}

/**
 * A rule that matches one sender domain.
 *
 * @param {string} id The rule id.
 * @param {string} domain The sender domain.
 * @param {string} category The category it sets.
 * @return {object} The decision-table row.
 */
function rule(id, domain, category) {
	return {
		id,
		inputEntries: ['-', '-', `"${domain}"`, '-', '-'],
		outputEntries: [category, 'high'],
	}
}

/**
 * Mount the section with the given flows on offer.
 *
 * @param {Array<object>} results The flows OpenRegister lists.
 * @return {Promise<object>} The wrapper.
 */
async function mounted(results) {
	axios.get.mockResolvedValue({ data: { results } })
	const wrapper = mount(RoutingRulesSettings)
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	axios.get.mockReset()
	axios.post.mockReset()
	axios.put.mockReset()
})

describe('RoutingRulesSettings mounted', () => {
	it('shows the loading icon until the flow is read', async () => {
		axios.get.mockReturnValue(new Promise(() => {}))
		const wrapper = mount(RoutingRulesSettings)
		expect(wrapper.find('[data-stub="NcLoadingIcon"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="routing-rule"]').exists()).toBe(false)
	})

	it('says so when the flow cannot be read or is not installed', async () => {
		axios.get.mockRejectedValue(new Error('offline'))
		const failed = mount(RoutingRulesSettings)
		await flushPromises()
		expect(failed.text()).toContain('Could not load the routing rules.')

		const missing = await mounted([])
		expect(missing.find('[data-testid="routing-rules-missing"]').exists()).toBe(
			true,
		)
		expect(missing.find('[data-testid="routing-rules-save"]').exists()).toBe(
			false,
		)
	})

	it('draws one fieldset per rule and the switch-on label while routing is off', async () => {
		const wrapper = await mounted([
			flow([
				rule('a', 'gemeente.nl', 'Billing'),
				rule('b', 'bank.nl', 'Fraud'),
			]),
		])

		expect(wrapper.find('[data-testid="routing-rules-off"]').exists()).toBe(true)
		const fieldsets = wrapper.findAll('[data-testid="routing-rule"]')
		expect(fieldsets).toHaveLength(2)
		expect(fieldsets[0].find('legend').text()).toBe('Rule 1')
		expect(fieldsets[1].find('legend').text()).toBe('Rule 2')
		expect(
			fieldsets[0].find('input[aria-label="Sender domain"]').element.value,
		).toBe('gemeente.nl')
		expect(
			fieldsets[1].find('input[aria-label="Sets category"]').element.value,
		).toBe('Fraud')
		expect(wrapper.find('[data-testid="routing-rules-save"]').text()).toBe(
			'Save rules and switch routing on',
		)
	})

	it('names the plain save and hides the off notice once routing is on', async () => {
		const wrapper = await mounted([
			flow([rule('a', 'gemeente.nl', 'Billing')], true),
		])

		expect(wrapper.find('[data-testid="routing-rules-off"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="routing-rules-save"]').text()).toBe(
			'Save routing rules',
		)
	})

	it('moves and removes rules with the buttons, and disables the ends', async () => {
		const wrapper = await mounted([
			flow([rule('a', 'one.nl', 'One'), rule('b', 'two.nl', 'Two')]),
		])
		const categories = () =>
			wrapper
				.findAll('input[aria-label="Sets category"]')
				.map((input) => input.element.value)
		const buttons = (index, label) =>
			wrapper
				.findAll('[data-testid="routing-rule"]')
				[index].findAll('button')
				.find((button) => button.text() === label)

		expect(buttons(0, 'Move up').element.disabled).toBe(true)
		expect(buttons(1, 'Move down').element.disabled).toBe(true)

		await buttons(0, 'Move down').trigger('click')
		expect(categories()).toEqual(['Two', 'One'])

		await buttons(0, 'Remove rule').trigger('click')
		expect(categories()).toEqual(['One'])
	})

	it('adds an empty rule that blocks the save until it has a condition and a category', async () => {
		const wrapper = await mounted([flow([], true)])
		const saveButton = () => wrapper.find('[data-testid="routing-rules-save"]')
		const addButton = wrapper
			.findAll('button')
			.find((button) => button.text() === 'Add rule')

		expect(wrapper.text()).toContain('There are no rules yet.')
		await addButton.trigger('click')

		expect(wrapper.findAll('[data-testid="routing-rule"]')).toHaveLength(1)
		expect(wrapper.text()).toContain(
			'Rule 1 has no condition, so it would match every ticket. Fill in at least one field.',
		)
		expect(saveButton().element.disabled).toBe(true)

		await wrapper
			.find('input[aria-label="Sender domain"]')
			.setValue('gemeente.nl')
		expect(wrapper.text()).toContain('Rule 1 sets no category.')
		expect(saveButton().element.disabled).toBe(true)

		await wrapper.find('input[aria-label="Sets category"]').setValue('Billing')
		expect(wrapper.text()).not.toContain('sets no category')
		expect(saveButton().element.disabled).toBe(false)
	})

	it('shows the refusal OpenRegister gives when saving fails', async () => {
		const wrapper = await mounted([
			flow([rule('a', 'gemeente.nl', 'Billing')], true),
		])
		axios.post.mockResolvedValue({ data: {} })
		axios.put.mockRejectedValue({ response: { data: { error: 'Not allowed' } } })

		await wrapper.find('[data-testid="routing-rules-save"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="routing-rules-refused"]').text()).toBe(
			'Not allowed',
		)
	})
})
