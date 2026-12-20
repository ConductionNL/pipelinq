// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The SLA-beleid section on the admin page's Algemeen tab (board PqAdmin):
 * the policies in words, Bewerken with the named change and the required
 * reason, and the history.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-sla-policies-on-the-admin-page
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.n = (app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count))
})

const http = vi.hoisted(() => ({ get: null, put: null }))
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => http.get(...args),
		put: (...args) => http.put(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: defineComponent({
		name: 'CnSettingsSection',
		props: {
			name: { type: String, default: '' },
			description: { type: String, default: '' },
		},
		setup(props, { slots }) {
			return () =>
				h('section', [
					h('h2', props.name),
					h('p', { class: 'desc' }, props.description),
					slots.default?.(),
				])
		},
	}),
}))

vi.mock('@nextcloud/vue', () => {
	const button = defineComponent({
		name: 'NcButton',
		props: { disabled: { type: Boolean, default: false } },
		emits: ['click'],
		setup(props, { slots, emit, attrs }) {
			return () =>
				h(
					'button',
					{
						type: 'button',
						disabled: props.disabled,
						'data-testid': attrs['data-testid'],
						onClick: () => emit('click'),
					},
					slots.default?.(),
				)
		},
	})
	const plain = (name, tag) =>
		defineComponent({
			name,
			setup(props, { slots }) {
				return () => h(tag, { class: name }, slots.default?.())
			},
		})
	const select = defineComponent({
		name: 'NcSelect',
		props: { modelValue: { default: null } },
		emits: ['update:modelValue'],
		setup(props) {
			return () =>
				h('div', { class: 'select-stub', 'data-value': props.modelValue })
		},
	})
	const field = defineComponent({
		name: 'NcTextField',
		props: {
			modelValue: { type: [String, Number], default: '' },
			helperText: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit, attrs }) {
			return () =>
				h('label', [
					h('input', {
						'data-testid': attrs['data-testid'],
						value: props.modelValue,
						onInput: (e) => emit('update:modelValue', e.target.value),
					}),
					h('span', { class: 'helper' }, props.helperText),
				])
		},
	})
	return {
		NcButton: button,
		NcLoadingIcon: plain('NcLoadingIcon', 'span'),
		NcNoteCard: plain('NcNoteCard', 'div'),
		NcSelect: select,
		NcTextField: field,
	}
})

const { default: SlaPolicySettings } =
	await import('../../src/views/settings/SlaPolicySettings.vue')

const STANDAARD = {
	'@self': { id: 'p-std' },
	name: 'Standaard',
	priority: 100,
	targets: [
		{ kind: 'firstResponse', duration: 'PT4H', calendar: 'business-hours' },
		{ kind: 'resolution', duration: 'PT40H', calendar: 'business-hours' },
	],
	escalationChain: [{ triggerAt: 0.8, notify: 'team-lead', channel: 'email' }],
	history: [
		{
			at: '2026-06-03T10:00:00Z',
			actor: 'anouk',
			actorName: 'Anouk Bakker',
			justification: 'Nieuwe servicenormen van de raad.',
			changes: [{ field: 'firstResponse', from: 'PT8H', to: 'PT4H' }],
		},
	],
}
const URGENT = {
	id: 'p-urg',
	name: 'Urgent',
	priority: 10,
	targets: [
		{ kind: 'firstResponse', duration: 'PT1H', calendar: 'business-hours' },
		{ kind: 'resolution', duration: 'PT8H', calendar: 'business-hours' },
	],
	escalationChain: [
		{ triggerAt: 0.5, notify: 'team-lead', channel: 'email' },
		{ triggerAt: 0.8, notify: 'manager', channel: 'email' },
	],
}
const OLD = { id: 'p-old', name: 'Oud', active: false, targets: [] }

/**
 * Mount the section with a configured SLA register.
 *
 * @param {object} config The app config.
 * @return {Promise<object>} The wrapper, after the policies loaded.
 */
async function section(
	config = { sla_register: 'sla', sla_policy_schema: 'policy' },
) {
	const wrapper = mount(SlaPolicySettings, {
		props: { config },
		global: { mocks: { t: globalThis.t } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	http.get = vi.fn(async () => ({ data: { results: [STANDAARD, URGENT, OLD] } }))
	http.put = vi.fn(async () => ({ data: {} }))
})

describe('the SLA-beleid section', () => {
	it('lists the active policies in words, by priority', async () => {
		const wrapper = await section()
		expect(http.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/sla/policy',
			{ params: { _limit: 100 } },
		)
		expect(wrapper.find('h2').text()).toBe('SLA policy')
		const rows = wrapper.findAll('[data-testid="sla-policy-row"]')
		expect(
			rows.map((row) =>
				row
					.findAll('td')
					.slice(0, 4)
					.map((td) => td.text()),
			),
		).toEqual([
			[
				'Urgent',
				'1 working hour',
				'8 working hours',
				'team lead at 50%, manager at 80%',
			],
			['Standaard', '4 working hours', '40 working hours', 'team lead at 80%'],
		])
	})

	it('shows the history of the policies', async () => {
		const wrapper = await section()
		const lines = wrapper
			.findAll('[data-testid="sla-policy-history"] li')
			.map((li) => li.text())
		expect(lines).toHaveLength(1)
		expect(lines[0]).toContain(
			'Anouk Bakker · Standaard: reaction from 8 to 4 working hours. Reason: "Nieuwe servicenormen van de raad."',
		)
	})

	it('names the change and refuses to save without a reason', async () => {
		const wrapper = await section()
		await wrapper.findAll('[data-testid="sla-policy-edit"]')[1].trigger('click')
		const resolution = wrapper.find('input[data-testid="sla-policy-resolution"]')
		expect(resolution.element.value).toBe('40')
		await resolution.setValue('32')
		expect(wrapper.find('[data-testid="sla-policy-change"]').text()).toBe(
			'You are changing Standaard: resolution from 40 to 32 working hours.',
		)

		await wrapper.find('button[data-testid="sla-policy-save"]').trigger('click')
		await flushPromises()
		expect(http.put).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain(
			'A reason is required to change the SLA policy',
		)
	})

	it('saves the change with its reason and reloads', async () => {
		const wrapper = await section()
		await wrapper.findAll('[data-testid="sla-policy-edit"]')[1].trigger('click')
		await wrapper
			.find('input[data-testid="sla-policy-resolution"]')
			.setValue('32')
		await wrapper
			.find('input[data-testid="sla-policy-justification"]')
			.setValue(' Afspraak met de directie ')
		await wrapper.find('button[data-testid="sla-policy-save"]').trigger('click')
		await flushPromises()

		expect(http.put).toHaveBeenCalledTimes(1)
		const [url, body] = http.put.mock.calls[0]
		expect(url).toBe('/apps/pipelinq/api/sla/policies/p-std')
		expect(body.justification).toBe('Afspraak met de directie')
		expect(body.targets[1]).toEqual({
			kind: 'resolution',
			duration: 'PT32H',
			calendar: 'business-hours',
		})
		expect(body).not.toHaveProperty('history')
		expect(body).not.toHaveProperty('@self')
		expect(body).not.toHaveProperty('id')
		expect(http.get).toHaveBeenCalledTimes(2)
		expect(wrapper.find('[data-testid="sla-policy-form"]').exists()).toBe(false)
	})

	it('keeps Save off until something changes, and Cancel closes the form', async () => {
		const wrapper = await section()
		await wrapper.findAll('[data-testid="sla-policy-edit"]')[0].trigger('click')
		expect(wrapper.find('[data-testid="sla-policy-change"]').text()).toBe(
			'Nothing changed yet.',
		)
		expect(
			wrapper
				.find('button[data-testid="sla-policy-save"]')
				.attributes('disabled'),
		).toBeDefined()
		await wrapper.find('input[data-testid="sla-policy-reaction"]').setValue('0')
		expect(wrapper.find('[data-testid="sla-policy-change"]').text()).toBe(
			'Nothing changed yet.',
		)
		await wrapper
			.findAll('[data-testid="sla-policy-form"] button')[0]
			.trigger('click')
		expect(wrapper.find('[data-testid="sla-policy-form"]').exists()).toBe(false)
	})

	it('says when saving or loading fails', async () => {
		http.put = vi.fn(async () => {
			throw new Error('500')
		})
		const wrapper = await section()
		await wrapper.findAll('[data-testid="sla-policy-edit"]')[0].trigger('click')
		await wrapper.find('input[data-testid="sla-policy-reaction"]').setValue('2')
		await wrapper
			.find('input[data-testid="sla-policy-justification"]')
			.setValue('reden')
		await wrapper.find('button[data-testid="sla-policy-save"]').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('The SLA policy could not be saved.')

		http.get = vi.fn(async () => {
			throw new Error('500')
		})
		const failing = await section()
		expect(failing.text()).toContain('The SLA policies could not be loaded.')
	})

	it('reads nothing while the SLA register is not configured, and says when there are no policies', async () => {
		const wrapper = await section({})
		expect(http.get).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('The SLA register is not configured yet.')

		http.get = vi.fn(async () => ({ data: {} }))
		const empty = await section()
		expect(empty.text()).toContain('No SLA policies yet.')
	})
})
