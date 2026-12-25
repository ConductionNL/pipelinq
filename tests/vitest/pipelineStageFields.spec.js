// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Pipeline + Stage picker pair the lead and request forms share: the
 * labels (with the required mark when asked), both pickers emitting their own
 * update, the stage picker locked until a pipeline is chosen, and the
 * pipeline error under its picker.
 *
 * @spec openspec/changes/archive/2026-05-31-reverse-2026-05-26-fe-leads-ui/tasks.md#task-49
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcSelect: {
		name: 'NcSelect',
		props: [
			'modelValue',
			'options',
			'ariaLabelCombobox',
			'disabled',
			'placeholder',
		],
		emits: ['update:modelValue'],
		render() {
			return h('span', { 'data-label': this.ariaLabelCombobox })
		},
	},
}))

globalThis.t = (_app, text) => text

const { default: PipelineStageFields } =
	await import('../../src/components/PipelineStageFields.vue')

/**
 * @param {object} props The component props.
 * @return {object} The mounted component.
 */
function mountFields(props = {}) {
	return mount(PipelineStageFields, {
		props: { testidPrefix: 'lead-form', ...props },
		global: { mocks: { t: globalThis.t } },
	})
}

/**
 * @param {object} wrapper The mounted component.
 * @param {string} label The picker's aria label.
 * @return {object} The NcSelect with that label.
 */
function picker(wrapper, label) {
	return wrapper
		.findAllComponents({ name: 'NcSelect' })
		.find((c) => c.props('ariaLabelCombobox') === label)
}

describe('PipelineStageFields', () => {
	it('labels both pickers and marks the pipeline required only when asked', () => {
		const plain = mountFields()
		expect(plain.findAll('label').map((l) => l.text())).toEqual([
			'Pipeline',
			'Stage',
		])
		const required = mountFields({ required: true })
		expect(required.findAll('label').map((l) => l.text())).toEqual([
			'Pipeline *',
			'Stage',
		])
		expect(required.find('[data-testid="lead-form-pipeline"]').exists()).toBe(
			true,
		)
		expect(required.find('[data-testid="lead-form-stage"]').exists()).toBe(true)
	})

	it('emits each picker as its own update', () => {
		const wrapper = mountFields({ pipeline: 'p1' })
		picker(wrapper, 'Pipeline').vm.$emit('update:modelValue', 'p2')
		picker(wrapper, 'Stage').vm.$emit('update:modelValue', 'Won')
		expect(wrapper.emitted('update:pipeline')).toEqual([['p2']])
		expect(wrapper.emitted('update:stage')).toEqual([['Won']])
	})

	it('locks the stage picker until a pipeline is chosen', () => {
		const none = mountFields()
		expect(picker(none, 'Stage').props('disabled')).toBe(true)
		expect(picker(none, 'Stage').props('placeholder')).toBe(
			'Select pipeline first',
		)
		const chosen = mountFields({ pipeline: 'p1', stage: 'New' })
		expect(picker(chosen, 'Stage').props('disabled')).toBe(false)
		expect(picker(chosen, 'Stage').props('modelValue')).toBe('New')
		expect(picker(chosen, 'Pipeline').props('modelValue')).toBe('p1')
	})

	it('shows the pipeline error only when there is one', () => {
		expect(mountFields().find('.field-error').exists()).toBe(false)
		expect(
			mountFields({ error: 'Pipeline is required' })
				.find('.field-error')
				.text(),
		).toBe('Pipeline is required')
	})
})
