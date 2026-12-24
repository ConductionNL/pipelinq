// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The delete-pipeline dialog names the pipeline, warns how many leads and requests
 * sit on it and how many stages are lost, and confirms or cancels through its events.
 *
 * @spec openspec/specs/admin-settings/spec.md#scenario-delete-a-pipeline
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import DeletePipelineDialog from '../../src/dialogs/DeletePipelineDialog.vue'

const ConfirmDialog = {
	name: 'ConfirmDialog',
	props: ['name', 'confirmLabel'],
	emits: ['cancel', 'confirm'],
	render() {
		return h('div', { 'data-name': this.name }, [
			this.$slots.default?.(),
			h('button', { class: 'ok', onClick: () => this.$emit('confirm') }),
			h('button', { class: 'no', onClick: () => this.$emit('cancel') }),
		])
	},
}

/**
 * Mount the dialog over a pipeline.
 *
 * @param {object} props The dialog props.
 * @return {object} The wrapper.
 */
function mountDialog(props) {
	return mount(DeletePipelineDialog, {
		props,
		global: {
			stubs: { ConfirmDialog },
			mocks: {
				t: (app, text, vars = {}) =>
					text.replace(/\{(\w+)\}/g, (w, k) => vars[k] ?? w),
			},
		},
	})
}

describe('DeletePipelineDialog', () => {
	it('asks by title and warns about the items and the stages', () => {
		const w = mountDialog({
			pipeline: { title: 'Old Pipeline', stages: [{}, {}, {}] },
			affectedCount: 4,
		})
		const text = w.findAll('p').map((p) => p.text())
		expect(text).toEqual([
			'Are you sure you want to delete "Old Pipeline"?',
			'4 leads/requests are on this pipeline. They will be removed from the pipeline but not deleted.',
			'This pipeline has 3 stages. All stage configuration will be lost.',
		])
		expect(w.findAll('.delete-warning')).toHaveLength(2)
	})

	it('shows no warning for an empty pipeline without stages', () => {
		const w = mountDialog({ pipeline: { title: 'Empty' }, affectedCount: 0 })
		expect(w.findAll('p').map((p) => p.text())).toEqual([
			'Are you sure you want to delete "Empty"?',
		])
	})

	it('speaks of one lead or request, and of one stage, in the singular', () => {
		const w = mountDialog({
			pipeline: { title: 'One', stages: [{}] },
			affectedCount: 1,
		})
		const text = w.findAll('p').map((p) => p.text())
		expect(text[1]).toBe(
			'1 lead or request is on this pipeline. It will be removed from the pipeline but not deleted.',
		)
		expect(text[2]).toBe(
			'This pipeline has 1 stage. All stage configuration will be lost.',
		)
	})

	it('passes confirm and cancel up', async () => {
		const w = mountDialog({ pipeline: { title: 'X' } })
		await w.find('.ok').trigger('click')
		await w.find('.no').trigger('click')
		expect([w.emitted('confirm')?.length, w.emitted('cancel')?.length]).toEqual([
			1, 1,
		])
	})
})
