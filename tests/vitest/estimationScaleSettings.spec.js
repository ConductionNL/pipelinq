// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Schattingsschalen section on the admin page's Algemeen tab (board
 * PqAdmin): the sets with scope, values and status, adding a set, and the
 * refusal of a second active set in one scope.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
})

const http = vi.hoisted(() => ({ get: null, post: null, put: null }))
vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (...args) => http.get(...args),
		post: (...args) => http.post(...args),
		put: (...args) => http.put(...args),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/\{(\w+)\}/g, (m, k) => params[k] ?? m),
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
					slots.actions?.(),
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
		setup(props, { slots, emit }) {
			return () =>
				h(
					'button',
					{ disabled: props.disabled, onClick: () => emit('click') },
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
	const field = defineComponent({
		name: 'NcTextField',
		props: {
			modelValue: { type: String, default: '' },
			label: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h('input', {
					'data-label': props.label,
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				})
		},
	})
	return {
		NcButton: button,
		NcLoadingIcon: plain('NcLoadingIcon', 'span'),
		NcNoteCard: plain('NcNoteCard', 'div'),
		NcTextField: field,
	}
})

const { default: EstimationScaleSettings } =
	await import('../../src/views/settings/EstimationScaleSettings.vue')

const BOARD_SETS = [
	{
		id: 'fib',
		name: 'Fibonacci',
		scope: 'Projecten',
		points: [1, 2, 3, 5, 8, 13].map((n) => ({ label: String(n), weight: n })),
		active: true,
	},
	{
		id: 'tsh',
		name: 'T-shirt',
		scope: 'Projecten',
		points: ['S', 'M', 'L', 'XL'].map((l, i) => ({ label: l, weight: i + 1 })),
		active: false,
	},
	{
		id: 'hrs',
		name: 'Uren',
		scope: 'Taken',
		points: Array.from({ length: 40 }, (_, i) => ({
			label: String(i + 1),
			weight: i + 1,
		})),
		active: true,
	},
]

function buttonNamed(wrapper, text) {
	return wrapper.findAll('button').find((b) => b.text() === text)
}

describe('EstimationScaleSettings', () => {
	beforeEach(() => {
		http.get = vi.fn().mockResolvedValue({ data: { scales: BOARD_SETS } })
		http.post = vi.fn().mockResolvedValue({ status: 201, data: {} })
		http.put = vi.fn().mockResolvedValue({ status: 200, data: {} })
	})

	it('lists every set with scope, values and status, as the board', async () => {
		const wrapper = mount(EstimationScaleSettings, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()

		expect(http.get).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/estimation-scales',
		)
		const rows = wrapper
			.findAll('tbody tr')
			.map((r) => r.findAll('td').map((c) => c.text()))
		expect(rows).toEqual([
			['Projecten', 'Fibonacci', '1, 2, 3, 5, 8, 13', 'Active', 'Turn off'],
			['Projecten', 'T-shirt', 'S, M, L, XL', 'Not active', 'Activate'],
			['Taken', 'Uren', '1 to 40', 'Active', 'Turn off'],
		])
	})

	it('says which set to turn off first when the server refuses a second active set', async () => {
		http.put = vi.fn().mockRejectedValue({
			response: { status: 409, data: { blocking: 'Fibonacci' } },
		})
		const wrapper = mount(EstimationScaleSettings, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()

		await buttonNamed(wrapper, 'Activate').trigger('click')
		await flushPromises()

		expect(http.put).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/estimation-scales/tsh/active',
			{ active: true },
		)
		expect(wrapper.find('.NcNoteCard').text()).toBe(
			'One set is active per scope. Turn Fibonacci off first to activate T-shirt for Projecten.',
		)
	})

	it('turns a set off and reads the list again', async () => {
		const wrapper = mount(EstimationScaleSettings, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()

		await buttonNamed(wrapper, 'Turn off').trigger('click')
		await flushPromises()

		expect(http.put).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/estimation-scales/fib/active',
			{ active: false },
		)
		expect(http.get).toHaveBeenCalledTimes(2)
	})

	it('adds a set from the add row', async () => {
		const wrapper = mount(EstimationScaleSettings, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()

		await buttonNamed(wrapper, 'Add set').trigger('click')
		const input = (label) => wrapper.find(`input[data-label="${label}"]`)
		await input('Scope').setValue('Taken')
		await input('Set').setValue('Dagen')
		expect(buttonNamed(wrapper, 'Add').attributes('disabled')).toBeDefined()
		await input('Values, separated by commas').setValue('1, 2, 3')
		await buttonNamed(wrapper, 'Add').trigger('click')
		await flushPromises()

		expect(http.post).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/estimation-scales',
			{ name: 'Dagen', scope: 'Taken', values: '1, 2, 3' },
		)
		expect(wrapper.find('input[data-label="Scope"]').exists()).toBe(false)
	})

	it('names the whole instance in words', async () => {
		http.get = vi.fn().mockResolvedValue({
			data: {
				scales: [
					{
						id: 'i',
						name: 'Fibonacci',
						scope: 'instance',
						points: [],
						active: true,
					},
				],
			},
		})
		const wrapper = mount(EstimationScaleSettings, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()

		expect(wrapper.find('tbody td').text()).toBe('Whole instance')
	})
})
