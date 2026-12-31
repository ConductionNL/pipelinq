// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Scorecriteria section of the admin page (board PqAdmin, Leadbeheer;
 * score-criteria-admin): it shows the stored set, names a problem before it
 * saves, sends numbers to PUT /api/settings/lead-score and says what saving
 * did, or why the server refused.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const http = vi.hoisted(() => ({ put: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: { put: http.put } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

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
					h('p', props.description),
					slots.default?.(),
				])
		},
	}),
}))

vi.mock('@nextcloud/vue', () => ({
	NcButton: defineComponent({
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
	}),
	NcCheckboxRadioSwitch: defineComponent({
		name: 'NcCheckboxRadioSwitch',
		inheritAttrs: false,
		props: { modelValue: { type: Boolean, default: false } },
		emits: ['update:modelValue'],
		setup(props, { emit, attrs }) {
			return () =>
				h('input', {
					type: 'checkbox',
					'data-testid': attrs['data-testid'],
					checked: props.modelValue,
					onChange: (e) => emit('update:modelValue', e.target.checked),
				})
		},
	}),
	NcNoteCard: defineComponent({
		name: 'NcNoteCard',
		props: { type: { type: String, default: '' } },
		setup(props, { slots }) {
			return () =>
				h('div', { class: `note note--${props.type}` }, slots.default?.())
		},
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		props: {
			modelValue: { type: String, default: '' },
			label: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit, attrs }) {
			return () =>
				h('input', {
					'aria-label': props.label,
					'data-testid': attrs['data-testid'],
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				})
		},
	}),
}))

let ScoreCriteriaSettings

beforeAll(async () => {
	globalThis.t = (app, text, vars) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) =>
			vars && key in vars ? String(vars[key]) : whole,
		)
	ScoreCriteriaSettings = (
		await import('../../src/views/settings/ScoreCriteriaSettings.vue')
	).default
})

beforeEach(() => {
	http.put.mockReset()
})

function mountWith(config = {}) {
	return mount(ScoreCriteriaSettings, {
		props: { config },
		global: { mocks: { t: globalThis.t } },
	})
}

describe('ScoreCriteriaSettings', () => {
	it('shows the board defaults: six of seven on, 25000 and 60', () => {
		const w = mountWith()
		expect(w.find('[data-testid="score-criteria-count"]').text()).toBe(
			'6 of 7 on',
		)
		expect(
			w.find('[data-testid="score-criteria-on-longDescription"]').element
				.checked,
		).toBe(false)
		expect(
			w.find('[data-testid="score-criteria-threshold"]').element.value,
		).toBe('25000')
		expect(
			w.find('[data-testid="score-criteria-qualified"]').element.value,
		).toBe('60')
		expect(w.findAll('tbody tr')).toHaveLength(7)
	})

	it('shows the stored set', () => {
		const w = mountWith({
			lead_score_criteria: JSON.stringify({
				criteria: [{ id: 'value', enabled: false, points: 7 }],
				valueThreshold: 1000,
				qualifiedFrom: 40,
			}),
		})
		expect(
			w.find('[data-testid="score-criteria-on-value"]').element.checked,
		).toBe(false)
		expect(
			w.find('[data-testid="score-criteria-points-value"]').element.value,
		).toBe('7')
		expect(w.find('[data-testid="score-criteria-count"]').text()).toBe(
			'5 of 7 on',
		)
	})

	it('names a problem and does not save', async () => {
		const w = mountWith()
		await w.find('[data-testid="score-criteria-points-value"]').setValue('31')
		expect(w.text()).toContain(
			'The criteria that are on add more than 100 points together.',
		)
		expect(w.find('[data-testid="score-criteria-save"]').element.disabled).toBe(
			true,
		)
	})

	it('saves numbers and says the open leads are recalculated', async () => {
		http.put.mockResolvedValue({
			data: {
				criteria: [],
				valueThreshold: 25000,
				qualifiedFrom: 60,
				recalculation: 'queued',
			},
		})
		const w = mountWith()
		await w
			.find('[data-testid="score-criteria-on-longDescription"]')
			.setValue(true)
		await w
			.find('[data-testid="score-criteria-points-largeValue"]')
			.setValue('15')
		await w.find('[data-testid="score-criteria-save"]').trigger('click')
		await flushPromises()

		const [url, body] = http.put.mock.calls[0]
		expect(url).toBe('/apps/pipelinq/api/settings/lead-score')
		expect(body.criteria.find((c) => c.id === 'longDescription')).toEqual({
			id: 'longDescription',
			enabled: true,
			points: 5,
		})
		expect(body.criteria.find((c) => c.id === 'largeValue').points).toBe(15)
		expect(body.valueThreshold).toBe(25000)
		expect(w.text()).toContain('The open leads are being recalculated.')
		expect(w.emitted('saved')).toHaveLength(1)
	})

	it('shows the reason the server refused', async () => {
		http.put.mockRejectedValue({
			response: {
				data: {
					error: 'Counting the description length needs a newer OpenRegister. Turn this criterion off or update OpenRegister.',
				},
			},
		})
		const w = mountWith()
		await w.find('[data-testid="score-criteria-save"]').trigger('click')
		await flushPromises()
		expect(w.find('.note--error').text()).toContain('needs a newer OpenRegister')
	})
})

describe('the admin page places it', () => {
	it('mounts Scorecriteria on Algemeen, after Leadbeheer', () => {
		const tab = readFileSync(
			resolve(__dirname, '../../src/views/settings/tabs/GeneralTab.vue'),
			'utf8',
		)
		const lead = tab.indexOf('sections.leadManagement')
		const score = tab.indexOf('<ScoreCriteriaSettings')
		expect(lead).toBeGreaterThan(-1)
		expect(score).toBeGreaterThan(lead)
	})
})
