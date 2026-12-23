// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Edit and Delete buttons at the end of an admin table row.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
 */

import { mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@nextcloud/vue', () => ({
	NcButton: defineComponent({
		name: 'NcButton',
		props: {
			disabled: { type: Boolean, default: false },
			variant: { type: String, default: '' },
		},
		emits: ['click'],
		setup(props, { slots, emit }) {
			return () =>
				h(
					'button',
					{
						'data-variant': props.variant,
						disabled: props.disabled,
						onClick: () => emit('click'),
					},
					slots.default?.(),
				)
		},
	}),
}))

let RowEditDeleteButtons

beforeAll(async () => {
	globalThis.t = (app, text) => text
	RowEditDeleteButtons = (
		await import('../../src/components/admin/RowEditDeleteButtons.vue')
	).default
})

function mountIt(props = {}) {
	return mount(RowEditDeleteButtons, {
		props,
		global: { mocks: { t: globalThis.t } },
	})
}

describe('RowEditDeleteButtons', () => {
	it('offers Edit then Delete, tertiary by default', () => {
		const buttons = mountIt().findAll('button')
		expect(buttons.map((b) => b.text())).toEqual(['Edit', 'Delete'])
		expect(buttons.map((b) => b.attributes('data-variant'))).toEqual([
			'tertiary',
			'tertiary',
		])
		expect(buttons.every((b) => b.attributes('disabled') === undefined)).toBe(
			true,
		)
	})

	it('emits edit and delete from their own button', async () => {
		const w = mountIt()
		const [edit, del] = w.findAll('button')
		await edit.trigger('click')
		expect(w.emitted('edit')).toHaveLength(1)
		expect(w.emitted('delete')).toBeUndefined()
		await del.trigger('click')
		expect(w.emitted('delete')).toHaveLength(1)
		expect(w.emitted('edit')).toHaveLength(1)
	})

	it('disables both buttons and passes the variant on', () => {
		const buttons = mountIt({ disabled: true, variant: 'secondary' }).findAll(
			'button',
		)
		expect(buttons.every((b) => b.attributes('disabled') !== undefined)).toBe(
			true,
		)
		expect(buttons.map((b) => b.attributes('data-variant'))).toEqual([
			'secondary',
			'secondary',
		])
	})
})
